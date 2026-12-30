<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use App\Api\ExternalAgent\Contracts\ExternalAgentObjectDataProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentPromptMcpProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentResultWriteProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentIntentRouteProvider;
use App\Api\ExternalAgent\Contracts\ExternalAgentSeoAnalysisProvider;
use App\Api\ExternalAgent\Middleware\AuthenticateExternalAgent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * External Agent MCP endpoint (HTTP + JSON-RPC 2.0): connection.ping, prompt.get, project.object_info,
 * project.object_item, article.single, prompt.step_input, article.result_write, project.item_skip, and the
 * read-only SEO Analysis tools seo.site_list, seo.data_read, seo.context_prepare, seo.dataset_export, seo.dataset_read
 * and seo.intent_route (R-1: Semantic Router -> implicit skill -> context, no model).
 * Business logic lives in the addon providers bound to the ExternalAgent*Provider contracts.
 *
 * Tool names are canonical (dotted) by default. Native runtimes that reject dots opt in to dot-free aliases with
 * `X-SEO-OPS-Tool-Names: native`; see ExternalAgentToolNaming. Dispatch always uses the canonical name.
 */
final class ExternalAgentMcpController
{
    public const PROTOCOL_VERSION = '2025-03-26';

    public const SERVER_NAME = 'seo-ops-external-agent-mcp';

    public const SERVER_VERSION = '1.0.0';

    /** Tool being executed in this request; used only for boundary failure logs. */
    private string $activeTool = '';

    private ?int $activeConnectionId = null;

    private ?string $requestDataLanguage = null;

    /** V0.4: retrieval ledger key (X-Native-Ledger); delivered refs are recorded for the Plan V2 coverage ledger. */
    private ?string $requestLedgerKey = null;

    public function info(Request $request): JsonResponse
    {
        $context = $this->resolveContext($request);
        if (! $context instanceof ExternalAgentContext) {
            return $this->unauthorized();
        }

        return response()->json([
            'ok' => true,
            'protocolVersion' => self::PROTOCOL_VERSION,
            'serverInfo' => [
                'name' => self::SERVER_NAME,
                'version' => self::SERVER_VERSION,
            ],
            'connection' => $this->connectionSummary($context),
            'toolNameStyle' => ExternalAgentToolNaming::styleFromRequest($request),
            'tools' => ExternalAgentToolNaming::presentTools($this->listedTools($context, $request), ExternalAgentToolNaming::styleFromRequest($request)),
        ])->header('Cache-Control', 'no-store');
    }

    public function handle(Request $request): Response
    {
        $headerLanguage = trim((string) $request->header('X-SEO-OPS-Data-Language', ''));
        $this->requestDataLanguage = $headerLanguage !== '' ? strtolower($headerLanguage) : null;
        $this->requestLedgerKey = ExternalAgentReadLedger::validKey($request->header('X-Native-Ledger'));
        $context = $this->resolveContext($request);
        if (! $context instanceof ExternalAgentContext) {
            return $this->unauthorized();
        }

        $payload = $request->json()->all();
        if ($payload === [] && is_array($request->all())) {
            $payload = $request->all();
        }

        $id = $payload['id'] ?? null;
        $method = isset($payload['method']) && is_string($payload['method']) ? trim($payload['method']) : '';
        $params = isset($payload['params']) && is_array($payload['params']) ? $payload['params'] : [];

        if ($method === '') {
            return $this->rpcError($id, -32600, 'Invalid Request: method is required.', 400);
        }

        // Tool-name style is presentation only (see ExternalAgentToolNaming); dispatch always uses canonical names.
        $toolNameStyle = ExternalAgentToolNaming::styleFromRequest($request);

        return match ($method) {
            'initialize' => $this->rpcResult($id, [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => [
                    'tools' => ['listChanged' => false],
                ],
                'serverInfo' => [
                    'name' => self::SERVER_NAME,
                    'version' => self::SERVER_VERSION,
                ],
                'connection' => $this->connectionSummary($context),
                'toolNameStyle' => $toolNameStyle,
            ]),
            'notifications/initialized' => response('', 202)->header('Cache-Control', 'no-store'),
            'ping' => $this->rpcResult($id, new \stdClass),
            'tools/list' => $this->rpcResult($id, [
                'tools' => ExternalAgentToolNaming::presentTools($this->listedTools($context, $request), $toolNameStyle),
            ]),
            'tools/call' => $this->callTool($id, $context, $params),
            default => $this->rpcError($id, -32601, "Method not found: {$method}", 404),
        };
    }

    /**
     * The Desktop starts its AI runtimes with native tool names; those sessions are offered the SEO Analysis tools
     * only. Their security layer stops a turn on any other tool, so new Manager scopes must not lengthen their list.
     *
     * @return list<array<string, mixed>>
     */
    private function listedTools(ExternalAgentContext $context, Request $request): array
    {
        $tools = $this->toolDefinitions($context);
        if (! $context->isDesktopManager()
            || ExternalAgentToolNaming::styleFromRequest($request) !== ExternalAgentToolNaming::STYLE_NATIVE) {
            return $tools;
        }

        return array_values(array_filter(
            $tools,
            static fn (array $tool): bool => $tool['name'] === 'connection.ping' || in_array($tool['name'], self::SEO_ANALYSIS_TOOLS, true),
        ));
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function callTool(mixed $id, ExternalAgentContext $context, array $params): JsonResponse
    {
        $requestedName = isset($params['name']) && is_string($params['name']) ? trim($params['name']) : '';
        // Native aliases (seo_site_list) resolve to canonical names (seo.site_list) before any scope check.
        $toolName = ExternalAgentToolNaming::canonical($requestedName);
        $arguments = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : [];
        $this->activeTool = $toolName;
        $this->activeConnectionId = $context->connectionId();

        if ($toolName === 'connection.ping') {
            return $this->callConnectionPing($id, $context, $arguments);
        }

        if ($toolName === 'prompt.get') {
            return $this->callPromptGet($id, $context, $arguments);
        }

        if ($toolName === 'project.object_info') {
            return $this->callObjectInfo($id, $context, $arguments);
        }

        if ($toolName === 'project.object_item') {
            return $this->callObjectItem($id, $context, $arguments);
        }

        if ($toolName === 'article.single') {
            return $this->callSingleArticle($id, $context, $arguments);
        }

        if ($toolName === 'prompt.step_input') {
            return $this->callStepInput($id, $context, $arguments);
        }

        if ($toolName === 'article.result_write') {
            return $this->callArticleResultWrite($id, $context, $arguments);
        }

        if ($toolName === 'project.item_skip') {
            return $this->callProjectItemSkip($id, $context, $arguments);
        }

        if (in_array($toolName, self::SEO_ANALYSIS_TOOLS, true)) {
            return $this->callSeoAnalysis($id, $context, $toolName, $arguments);
        }

        return $this->rpcError($id, -32602, "Unknown or unavailable tool: {$requestedName}", 404);
    }

    /** @var list<string> */
    private const SEO_ANALYSIS_TOOLS = ['seo.site_list', 'seo.data_read', 'seo.context_prepare', 'seo.dataset_export', 'seo.dataset_read', 'seo.intent_route'];

    /**
     * Read-only SEO Analysis tools (scope seo:analysis:read); business logic lives in the bound addon provider.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function callSeoAnalysis(mixed $id, ExternalAgentContext $context, string $toolName, array $arguments): JsonResponse
    {
        if (! $context->hasScope(ExternalAgentScopeCatalog::SCOPE_SEO_ANALYSIS_READ)) {
            return $this->denyScope($id, $context, ExternalAgentScopeCatalog::SCOPE_SEO_ANALYSIS_READ);
        }
        if (! app()->bound(ExternalAgentSeoAnalysisProvider::class)
            || ($toolName === 'seo.intent_route' && ! app()->bound(ExternalAgentIntentRouteProvider::class))) {
            return $this->rpcError($id, -32002, 'SEO Analysis MCP provider is not available.', 503);
        }

        if ($this->requestDataLanguage !== null && ! array_key_exists('data_language', $arguments)
            && in_array($toolName, ['seo.intent_route', 'seo.data_read', 'seo.context_prepare', 'seo.dataset_export'], true)) {
            $arguments['data_language'] = $this->requestDataLanguage;
        }
        // Server-set only: an agent-supplied ledger_key is replaced, so an agent cannot write another conversation's ledger.
        unset($arguments['ledger_key']);
        if ($this->requestLedgerKey !== null && in_array($toolName, ['seo.data_read', 'seo.context_prepare', 'seo.dataset_read'], true)) {
            $arguments['ledger_key'] = $this->requestLedgerKey;
        }
        $provider = app(ExternalAgentSeoAnalysisProvider::class);
        try {
            $result = match ($toolName) {
                'seo.intent_route' => app(ExternalAgentIntentRouteProvider::class)->routeIntent($context, $arguments),
                'seo.site_list' => $provider->listSites($context),
                'seo.data_read' => $provider->readData($context, $arguments),
                'seo.context_prepare' => $provider->prepareContext($context, $arguments),
                'seo.dataset_export' => $provider->exportDataset($context, $arguments),
                'seo.dataset_read' => $provider->readDataset($context, $arguments),
            };
        } catch (\InvalidArgumentException $e) {
            return $this->rpcError($id, -32602, $e->getMessage(), 422, ['error_code' => 'validation_failed']);
        } catch (Throwable $e) {
            return $this->mapDomainReadException($id, $e);
        }

        return $this->rpcToolSuccess($id, $result + ['mutated' => false]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callConnectionPing(mixed $id, ExternalAgentContext $context, array $arguments): JsonResponse
    {
        $requiredScope = isset($arguments['required_scope']) && is_string($arguments['required_scope'])
            ? strtolower(trim($arguments['required_scope']))
            : '';

        if ($requiredScope !== '') {
            if (! ExternalAgentScopeCatalog::isAllowed($requiredScope) || ! $context->hasScope($requiredScope)) {
                return $this->rpcError(
                    $id,
                    -32003,
                    "Permission denied: connection lacks scope '{$requiredScope}'.",
                    403,
                    [
                        'required_scope' => $requiredScope,
                        'granted_scopes' => $context->scopes(),
                    ],
                );
            }
        }

        $result = [
            'ok' => true,
            'connection' => $this->connectionSummary($context),
            'checked_scope' => $requiredScope !== '' ? $requiredScope : null,
            'mutated' => false,
        ];

        return $this->rpcToolSuccess($id, $result);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callPromptGet(mixed $id, ExternalAgentContext $context, array $arguments): JsonResponse
    {
        if (! $context->hasScope(ExternalAgentScopeCatalog::SCOPE_PROMPT_READ)) {
            return $this->rpcError(
                $id,
                -32003,
                "Permission denied: connection lacks scope '".ExternalAgentScopeCatalog::SCOPE_PROMPT_READ."'.",
                403,
                [
                    'required_scope' => ExternalAgentScopeCatalog::SCOPE_PROMPT_READ,
                    'granted_scopes' => $context->scopes(),
                ],
            );
        }

        if (! app()->bound(ExternalAgentPromptMcpProvider::class)) {
            return $this->rpcError($id, -32002, 'Prompt MCP provider is not available.', 503);
        }

        $contentType = isset($arguments['content_type']) && is_string($arguments['content_type'])
            ? trim($arguments['content_type'])
            : null;
        if ($contentType === '') {
            $contentType = null;
        }

        try {
            $bundle = app(ExternalAgentPromptMcpProvider::class)->getPromptBundle($context, $contentType);
        } catch (Throwable $e) {
            return $this->infrastructureFailure($id, $e) ?? $this->rpcError($id, -32002, $e->getMessage(), 422);
        }

        return $this->rpcToolSuccess($id, $bundle);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callObjectInfo(mixed $id, ExternalAgentContext $context, array $arguments): JsonResponse
    {
        if (! $context->hasScope(ExternalAgentScopeCatalog::SCOPE_PROJECT_READ)) {
            return $this->denyProjectReadScope($id, $context);
        }

        if (! app()->bound(ExternalAgentObjectDataProvider::class)) {
            return $this->rpcError($id, -32002, 'Object Data MCP provider is not available.', 503);
        }

        $objectType = isset($arguments['object_type']) && is_string($arguments['object_type']) ? trim($arguments['object_type']) : '';
        $objectId = isset($arguments['object_id']) ? trim((string) $arguments['object_id']) : '';

        if ($objectType === '' || $objectId === '') {
            return $this->rpcError($id, -32602, 'object_type and object_id are required.', 422);
        }

        try {
            $result = app(ExternalAgentObjectDataProvider::class)->getObjectInfo($context, $objectType, $objectId);
        } catch (\InvalidArgumentException $e) {
            return $this->rpcError($id, -32602, $e->getMessage(), 422);
        } catch (Throwable $e) {
            return $this->mapDomainReadException($id, $e);
        }

        return $this->rpcToolSuccess($id, $result);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callObjectItem(mixed $id, ExternalAgentContext $context, array $arguments): JsonResponse
    {
        if (! $context->hasScope(ExternalAgentScopeCatalog::SCOPE_PROJECT_READ)) {
            return $this->denyProjectReadScope($id, $context);
        }

        if (! app()->bound(ExternalAgentObjectDataProvider::class)) {
            return $this->rpcError($id, -32002, 'Object Data MCP provider is not available.', 503);
        }

        $objectType = isset($arguments['object_type']) && is_string($arguments['object_type']) ? trim($arguments['object_type']) : '';
        $objectId = isset($arguments['object_id']) ? trim((string) $arguments['object_id']) : '';
        $indexRaw = $arguments['index'] ?? null;

        if ($objectType === '' || $objectId === '' || ! is_int($indexRaw) && ! (is_string($indexRaw) && ctype_digit($indexRaw))) {
            return $this->rpcError($id, -32602, 'object_type, object_id, and non-negative integer index are required.', 422);
        }

        $index = (int) $indexRaw;
        $options = [];
        if (isset($arguments['seek']) && $arguments['seek'] !== '') {
            $options['seek'] = (string) $arguments['seek'];
        }
        if (array_key_exists('regenerate_existing', $arguments)) {
            $options['regenerate_existing'] = $arguments['regenerate_existing'] === true;
        }
        if (isset($arguments['max_scan']) && is_numeric($arguments['max_scan'])) {
            $options['max_scan'] = (int) $arguments['max_scan'];
        }

        try {
            $result = $options === []
                ? app(ExternalAgentObjectDataProvider::class)->getObjectItem($context, $objectType, $objectId, $index)
                : app(ExternalAgentObjectDataProvider::class)->getObjectItem($context, $objectType, $objectId, $index, $options);
        } catch (\InvalidArgumentException $e) {
            return $this->rpcError($id, -32602, $e->getMessage(), 422);
        } catch (Throwable $e) {
            return $this->mapDomainReadException($id, $e);
        }

        return $this->rpcToolSuccess($id, $result);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callStepInput(mixed $id, ExternalAgentContext $context, array $arguments): JsonResponse
    {
        foreach ([ExternalAgentScopeCatalog::SCOPE_PROJECT_READ, ExternalAgentScopeCatalog::SCOPE_PROMPT_READ] as $scope) {
            if (! $context->hasScope($scope)) {
                return $this->denyScope($id, $context, $scope);
            }
        }
        if (! app()->bound(ExternalAgentObjectDataProvider::class)) {
            return $this->rpcError($id, -32002, 'Object Data MCP provider is not available.', 503);
        }

        try {
            $result = app(ExternalAgentObjectDataProvider::class)->getStepInput($context, $arguments);
        } catch (\InvalidArgumentException $e) {
            return $this->rpcError($id, -32602, $e->getMessage(), 422, ['error_code' => 'validation_failed']);
        } catch (Throwable $e) {
            return $this->mapDomainReadException($id, $e);
        }

        return $this->rpcToolSuccess($id, $result);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callSingleArticle(mixed $id, ExternalAgentContext $context, array $arguments): JsonResponse
    {
        if (! $context->hasScope(ExternalAgentScopeCatalog::SCOPE_PROJECT_READ)) {
            return $this->denyProjectReadScope($id, $context);
        }

        if (! app()->bound(ExternalAgentObjectDataProvider::class)) {
            return $this->rpcError($id, -32002, 'Object Data MCP provider is not available.', 503);
        }

        $articleIdRaw = $arguments['article_id'] ?? null;
        if (! is_int($articleIdRaw) && ! (is_string($articleIdRaw) && ctype_digit($articleIdRaw))) {
            return $this->rpcError($id, -32602, 'Positive integer article_id is required.', 422);
        }

        $articleId = (int) $articleIdRaw;
        if ($articleId <= 0) {
            return $this->rpcError($id, -32602, 'Positive integer article_id is required.', 422);
        }

        try {
            $result = app(ExternalAgentObjectDataProvider::class)->getSingleArticle($context, $articleId);
        } catch (\InvalidArgumentException $e) {
            return $this->rpcError($id, -32602, $e->getMessage(), 422);
        } catch (Throwable $e) {
            return $this->mapDomainReadException($id, $e);
        }

        return $this->rpcToolSuccess($id, $result);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callArticleResultWrite(mixed $id, ExternalAgentContext $context, array $arguments): JsonResponse
    {
        if (! $context->hasScope(ExternalAgentScopeCatalog::SCOPE_ARTICLE_RESULT_WRITE)) {
            return $this->denyScope($id, $context, ExternalAgentScopeCatalog::SCOPE_ARTICLE_RESULT_WRITE);
        }

        if (! app()->bound(ExternalAgentResultWriteProvider::class)) {
            return $this->rpcError($id, -32002, 'Result Write MCP provider is not available.', 503);
        }

        try {
            $result = app(ExternalAgentResultWriteProvider::class)->writeResult($context, $arguments);
        } catch (\InvalidArgumentException $e) {
            return $this->rpcError($id, -32602, $e->getMessage(), 422, ['error_code' => 'validation_failed']);
        } catch (Throwable $e) {
            return $this->mapDomainException($id, $e);
        }

        return $this->rpcToolSuccess($id, $result);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callProjectItemSkip(mixed $id, ExternalAgentContext $context, array $arguments): JsonResponse
    {
        if (! $context->hasScope(ExternalAgentScopeCatalog::SCOPE_ARTICLE_RESULT_WRITE)) {
            return $this->denyScope($id, $context, ExternalAgentScopeCatalog::SCOPE_ARTICLE_RESULT_WRITE);
        }

        if (! app()->bound(ExternalAgentResultWriteProvider::class)) {
            return $this->rpcError($id, -32002, 'Result Write MCP provider is not available.', 503);
        }

        try {
            $result = app(ExternalAgentResultWriteProvider::class)->skipItem($context, $arguments);
        } catch (\InvalidArgumentException $e) {
            return $this->rpcError($id, -32602, $e->getMessage(), 422, ['error_code' => 'validation_failed']);
        } catch (Throwable $e) {
            return $this->mapDomainException($id, $e);
        }

        return $this->rpcToolSuccess($id, $result);
    }

    private function denyProjectReadScope(mixed $id, ExternalAgentContext $context): JsonResponse
    {
        return $this->denyScope($id, $context, ExternalAgentScopeCatalog::SCOPE_PROJECT_READ);
    }

    private function denyScope(mixed $id, ExternalAgentContext $context, string $requiredScope): JsonResponse
    {
        return $this->rpcError(
            $id,
            -32003,
            "Permission denied: connection lacks scope '{$requiredScope}'.",
            403,
            [
                'error_code' => 'forbidden',
                'required_scope' => $requiredScope,
                'granted_scopes' => $context->scopes(),
            ],
        );
    }

    private function mapDomainReadException(mixed $id, Throwable $e): JsonResponse
    {
        return $this->mapDomainException($id, $e);
    }

    /** Deadlock / lock wait / serialization / lost connection: safe to retry with the same request_id. */
    private function isTransientStorageError(Throwable $e): bool
    {
        $info = $e instanceof \PDOException ? ($e->errorInfo ?? null) : null;
        if ($e instanceof \Illuminate\Database\QueryException) {
            $prev = $e->getPrevious();
            $info = $prev instanceof \PDOException ? ($prev->errorInfo ?? null) : ($e->errorInfo ?? null);
        }
        $sqlState = is_array($info) ? (string) ($info[0] ?? '') : (string) $e->getCode();
        $driverCode = is_array($info) ? (int) ($info[1] ?? 0) : 0;

        return in_array($sqlState, ['40001', '40P01', 'HYT00'], true)
            || str_starts_with($sqlState, '08')
            || in_array($driverCode, [1205, 1213, 2002, 2006, 2013], true);
    }

    /**
     * Gateway boundary: transport / engine failures never reach the External Agent with their message
     * (it can hold a minted SEO Access URL + token, a file path or SQL). Returns null for business errors,
     * which keep their existing code mapping.
     */
    private function infrastructureFailure(mixed $id, Throwable $e): ?JsonResponse
    {
        $sanitizer = $this->sanitizer();
        if (! $sanitizer->isInfrastructureFailure($e)) {
            return null;
        }
        $sanitizer->logFailure($this->activeTool, $this->activeConnectionId, $e);
        if ($sanitizer->isTransportTimeout($e)) {
            return $this->rpcError($id, -32000, 'Data retrieval timed out inside SEO-OPS. Retry later or use a smaller limit.', 503, ['error_code' => 'temporary_error']);
        }

        return $this->rpcError($id, -32603, 'Request failed inside SEO-OPS. Retry later; if it persists, report it to the SEO-OPS administrator.', 500, ['error_code' => 'internal_error']);
    }

    private function sanitizer(): ExternalAgentResponseSanitizer
    {
        return app(ExternalAgentResponseSanitizer::class);
    }

    private function mapDomainException(mixed $id, Throwable $e): JsonResponse
    {
        $infrastructure = $this->infrastructureFailure($id, $e);
        if ($infrastructure instanceof JsonResponse) {
            return $infrastructure;
        }

        $code = $e->getCode();
        if ($code === 403) {
            return $this->rpcError($id, -32003, $e->getMessage(), 403, ['error_code' => 'forbidden']);
        }
        if ($code === 404) {
            return $this->rpcError($id, -32004, $e->getMessage(), 404, ['error_code' => 'not_found']);
        }
        if ($code === 409) {
            return $this->rpcError($id, -32009, $e->getMessage(), 409, ['error_code' => 'conflict']);
        }
        if ($code === 503) {
            return $this->rpcError($id, -32000, $e->getMessage(), 503, ['error_code' => 'temporary_error']);
        }
        if ($code === 424) {
            return $this->rpcError($id, -32002, $e->getMessage(), 424, ['error_code' => 'configuration_error']);
        }
        if ($e instanceof \Illuminate\Database\QueryException || $e instanceof \PDOException) {
            report($e);

            if ($this->isTransientStorageError($e)) {
                return $this->rpcError($id, -32000, 'Temporary storage error; retry the same submission with the same request_id.', 503, ['error_code' => 'temporary_error']);
            }

            // Schema / constraint / data errors do not heal on retry: say so instead of inviting a retry loop.
            return $this->rpcError(
                $id,
                -32603,
                'Storage error in SEO-OPS (not temporary). Do not retry now; report it to the SEO-OPS administrator. Article content may already be saved — after the fix, resend the same submission with the same request_id to complete it.',
                500,
                ['error_code' => 'storage_error'],
            );
        }

        return $this->rpcError($id, -32002, $e->getMessage(), 422, ['error_code' => 'validation_failed']);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function rpcToolSuccess(mixed $id, array $result): JsonResponse
    {
        $result = $this->sanitizer()->scrub($result);

        return $this->rpcResult($id, [
            'content' => [
                [
                    'type' => 'text',
                    'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ],
            ],
            'structuredContent' => $result,
            'isError' => false,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function toolDefinitions(ExternalAgentContext $context): array
    {
        $tools = [
            [
                'name' => 'connection.ping',
                'description' => 'Verify External Agent MCP authentication, active status, site scope, and permission scopes without modifying any data.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'required_scope' => [
                            'type' => 'string',
                            'description' => 'Optional scope to verify against this connection (e.g. prompt:read, project:read, article:result:write).',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ];

        if ($context->hasScope(ExternalAgentScopeCatalog::SCOPE_PROMPT_READ)
            && app()->bound(ExternalAgentPromptMcpProvider::class)) {
            $tools[] = [
                'name' => 'prompt.get',
                'description' => 'Retrieve the canonical raw prompts (Outline, Vocabulary, Paid Writing), variable rules, business rules, content type length/density rules, and output contracts for article generation.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'content_type' => [
                            'type' => 'string',
                            'description' => 'Optional content type hint (e.g. post, article, product) to highlight matching rules.',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
            ];
        }

        if ($context->hasScope(ExternalAgentScopeCatalog::SCOPE_PROJECT_READ)
            && app()->bound(ExternalAgentObjectDataProvider::class)) {
            $tools[] = [
                'name' => 'project.object_info',
                'description' => 'Get summary metadata and checkpoint status for a Bulk Generate object scope (month or project) without loading all item contexts.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'object_type' => [
                            'type' => 'string',
                            'enum' => ['month', 'project'],
                            'description' => 'Scope type: month (YYYY-MM) or project (project ID).',
                        ],
                        'object_id' => [
                            'type' => 'string',
                            'description' => 'Month string (e.g. 2026-08) or project ID.',
                        ],
                    ],
                    'required' => ['object_type', 'object_id'],
                    'additionalProperties' => false,
                ],
            ];
            $tools[] = [
                'name' => 'project.object_item',
                'description' => 'Read-only. Get full JSON Idea, resolved variables, and site context for a single item at 0-based index within a Bulk Generate object scope. With seek="next_eligible" SEO-OPS scans from index, passes already generated items server-side and returns the first item that needs attention: full generation context only when it is eligible, otherwise a compact status (in_progress, blocked, not_eligible, variables_incomplete) or the end of the scope. Never changes the checkpoint.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'object_type' => [
                            'type' => 'string',
                            'enum' => ['month', 'project'],
                        ],
                        'object_id' => [
                            'type' => 'string',
                        ],
                        'index' => [
                            'type' => 'integer',
                            'minimum' => 0,
                            'description' => '0-based sequential navigation index within the object (with seek: where the scan starts, normally checkpoint next_index).',
                        ],
                        'seek' => [
                            'type' => 'string',
                            'enum' => ['next_eligible'],
                            'description' => 'Scan from index past already generated items and stop at the first item that is not generated. Returns scan {stop_reason, stop_index, pass_from_index, next_seek_index, passed_count, ...}.',
                        ],
                        'regenerate_existing' => [
                            'type' => 'boolean',
                            'description' => 'Only when the user explicitly asked to regenerate existing articles: generated items count as eligible. Never bypasses in_progress or generation block.',
                        ],
                        'max_scan' => [
                            'type' => 'integer',
                            'minimum' => 1,
                            'maximum' => 500,
                            'description' => 'Items to inspect in one seek (default 200, server cap 500). Continue from scan.next_seek_index when stop_reason is scan_limit.',
                        ],
                    ],
                    'required' => ['object_type', 'object_id', 'index'],
                    'additionalProperties' => false,
                ],
            ];
            $tools[] = [
                'name' => 'article.single',
                'description' => 'Get full context, resolved variables, current content, and generation history for a single Article ID (for regenerate or audit, without affecting Bulk checkpoint).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'article_id' => [
                            'type' => 'integer',
                            'minimum' => 1,
                        ],
                    ],
                    'required' => ['article_id'],
                    'additionalProperties' => false,
                ],
            ];
        }

        if ($context->hasScope(ExternalAgentScopeCatalog::SCOPE_PROJECT_READ)
            && $context->hasScope(ExternalAgentScopeCatalog::SCOPE_PROMPT_READ)
            && app()->bound(ExternalAgentObjectDataProvider::class)) {
            $tools[] = [
                'name' => 'prompt.step_input',
                'description' => 'Read-only. Canonical placeholder values and the dry-compiled prompt for one generation step of a Task or Article, prepared with the same builders as the internal SEO-OPS Generator. outline → vocabulary (needs outline) → paid_writing (needs outline + vocabulary; internal vocabulary is merged server-side). Specialized steps, only when the item specialized_features require them: featured_snippet (needs article_body) and post_snippet (needs article_body, plus featured_snippet when that step is required) which returns the compiled FAQ and/or Meta Description prompts, and — when CTA Automation is required — prompts.cta (SEO-OPS CTA plan, plan_decision, cta_plan_sha256 and the compiled CTA prompt).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'step' => ['type' => 'string', 'enum' => ['outline', 'vocabulary', 'paid_writing', 'featured_snippet', 'post_snippet']],
                        'task_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Project Task (preferred for Bulk items, from result_target.task_id).'],
                        'article_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Article ID (Single mode) when no task_id is given.'],
                        'outline' => ['type' => 'string', 'description' => 'Raw Outline markdown from step 1 (required for vocabulary and paid_writing).'],
                        'vocabulary' => ['type' => 'string', 'description' => 'Vocabulary markdown from step 2, or internal_markdown when the AI step was not required (required for paid_writing).'],
                        'article_body' => ['type' => 'string', 'description' => 'Raw Paid Writing markdown from step 3 (required for featured_snippet and post_snippet; SEO-OPS builds the not-yet-saved Article context from it, nothing is written).'],
                        'featured_snippet' => ['type' => 'string', 'description' => 'post_snippet only, when specialized_features.featured_snippet.required: the raw Featured Snippet output (empty string when that step failed or returned nothing).'],
                        'include_compiled_prompt' => ['type' => 'boolean', 'description' => 'Default true. Return the fully compiled prompt text.'],
                        'regenerate_existing' => ['type' => 'boolean', 'description' => 'Bulk (task_id) only, and only when the user explicitly asked to regenerate an already generated item. Items that are in progress, blocked or not eligible are refused (409) before any prompt is compiled.'],
                        'internal_vocabulary_snapshot' => ['type' => 'string', 'description' => 'Opaque vocabulary.internal_vocabulary_snapshot returned by step=vocabulary of the SAME item in this turn. Echo it unchanged to step=paid_writing so the same Internal Vocabulary is reused; a stale/changed input is re-assembled automatically.'],
                    ],
                    'required' => ['step'],
                    'additionalProperties' => false,
                ],
            ];
        }

        if ($context->hasScope(ExternalAgentScopeCatalog::SCOPE_ARTICLE_RESULT_WRITE)
            && app()->bound(ExternalAgentResultWriteProvider::class)) {
            $tools[] = [
                'name' => 'article.result_write',
                'description' => 'Submit generated Outline, Vocabulary, Paid Writing markdown and every required specialized result (Featured Snippet / FAQ / Meta Description / CTA) for a Project Task or Article ID in ONE call, through SEO-OPS validation, normalization, persistence and AI History. Missing / invalid required results are rejected before anything is written; the Task is completed and the Bulk checkpoint advances only after everything persisted.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'request_id' => ['type' => 'string', 'description' => 'Unique idempotency key for this generation submission.'],
                        'result_target' => [
                            'type' => 'object',
                            'properties' => [
                                'task_id' => ['type' => 'integer'],
                                'project_id' => ['type' => 'integer'],
                                'site_id' => ['type' => 'integer'],
                                'article_id' => ['type' => ['integer', 'null']],
                            ],
                        ],
                        'outline' => ['type' => 'string'],
                        'vocabulary' => ['type' => 'string'],
                        'article_body' => ['type' => 'string'],
                        'prompt_bundle_sha256' => ['type' => 'string', 'description' => 'prompt.get versioning.bundle_sha256 used for this generation.'],
                        'prompt_bundle_version' => ['type' => ['object', 'string'], 'description' => 'Optional prompt.get versioning.steps (outline/vocabulary/paid_writing versions).'],
                        'expected_document_version' => ['type' => ['integer', 'null'], 'description' => 'Optimistic lock for updating an existing Article (from article.single / project.object_item).'],
                        'regenerate_existing' => ['type' => 'boolean', 'description' => 'Bulk only: the user explicitly asked to regenerate an already generated item. Never bypasses in_progress, generation block, permissions or document version checks.'],
                        'specialized' => [
                            'type' => ['object', 'null'],
                            'description' => 'Results of the specialized steps the item requires (specialized_features.<feature>.required=true) — exactly those, nothing else. Each: {status: "completed", output} or {status: "failed", error}.',
                            'properties' => [
                                'featured_snippet' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'status' => ['type' => 'string', 'enum' => ['completed', 'failed']],
                                        'output' => ['type' => 'string', 'description' => 'Raw Featured Snippet output (Markdown/HTML). Empty string = executed, empty result.'],
                                        'error' => ['type' => 'string'],
                                    ],
                                    'required' => ['status'],
                                ],
                                'faq' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'status' => ['type' => 'string', 'enum' => ['completed', 'failed']],
                                        'output' => ['type' => ['string', 'object'], 'description' => 'Raw FAQ JSON {"faqs":[{"question","answer"}]} (string or object). {"faqs":[]} = executed, empty result.'],
                                        'error' => ['type' => 'string'],
                                    ],
                                    'required' => ['status'],
                                ],
                                'meta_description' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'status' => ['type' => 'string', 'enum' => ['completed', 'failed']],
                                        'output' => ['type' => 'string', 'description' => 'Raw meta description output (one line).'],
                                        'error' => ['type' => 'string'],
                                    ],
                                    'required' => ['status'],
                                ],
                                'cta' => [
                                    'type' => 'object',
                                    'description' => 'Only when specialized_features.cta.required (CTA Automation enabled). Follow prompt.step_input(step=post_snippet).prompts.cta.plan_decision.',
                                    'properties' => [
                                        'status' => ['type' => 'string', 'enum' => ['completed', 'failed', 'not_applicable']],
                                        'output' => ['type' => ['string', 'object'], 'description' => 'Raw CTA JSON {"ctas":[{"placement_id","section_id","text"}]} (string or object), one entry per planned placement.'],
                                        'plan_sha256' => ['type' => 'string', 'description' => 'prompts.cta.cta_plan_sha256 the output was generated for (required with status completed; a changed plan is rejected with 409 CTA_PLAN_CHANGED).'],
                                        'error' => ['type' => 'string'],
                                    ],
                                    'required' => ['status'],
                                ],
                            ],
                            'additionalProperties' => false,
                        ],
                        'specialized_features_fingerprint' => ['type' => 'string', 'description' => 'specialized_features.fingerprint from project.object_item / article.single; a configuration change in between is rejected (409).'],
                        'internal_vocabulary_snapshot' => ['type' => 'string', 'description' => 'Opaque vocabulary.internal_vocabulary_snapshot from prompt.step_input of this item in this turn (echo unchanged). Optional: without it, or when the outline/input changed, SEO-OPS re-assembles Internal Vocabulary.'],
                        'bulk' => [
                            'type' => 'object',
                            'properties' => [
                                'object_type' => ['type' => 'string', 'enum' => ['month', 'project']],
                                'object_id' => ['type' => 'string'],
                                'index' => ['type' => 'integer', 'minimum' => 0],
                                'items_fingerprint' => ['type' => 'string'],
                                'pass_from_index' => ['type' => 'integer', 'minimum' => 0, 'description' => 'scan.pass_from_index from project.object_item seek: SEO-OPS re-verifies that every item from the checkpoint up to index is still generated before advancing past them (requires items_fingerprint).'],
                            ],
                            'required' => ['object_type', 'object_id', 'index'],
                        ],
                    ],
                    'required' => ['request_id', 'result_target', 'outline', 'vocabulary', 'article_body'],
                    'additionalProperties' => false,
                ],
            ];
            $tools[] = [
                'name' => 'project.item_skip',
                'description' => 'Skip a Bulk item that cannot be processed (or close a scope whose remaining items are already generated) and advance the object checkpoint without creating or modifying any Article. Items in progress in the SEO-OPS Generator are refused unless the user explicitly decided to skip them.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'object_type' => ['type' => 'string', 'enum' => ['month', 'project']],
                        'object_id' => ['type' => 'string'],
                        'index' => ['type' => 'integer', 'minimum' => 0],
                        'task_id' => ['type' => 'integer', 'minimum' => 1],
                        'items_fingerprint' => ['type' => 'string'],
                        'reason' => ['type' => 'string'],
                        'pass_from_index' => ['type' => 'integer', 'minimum' => 0, 'description' => 'scan.pass_from_index from project.object_item seek; the passed range is re-verified (requires items_fingerprint).'],
                        'confirm_user_decision' => ['type' => 'boolean', 'description' => 'true only when the user explicitly decided to skip an item that is in progress; the skip is logged.'],
                    ],
                    'required' => ['object_type', 'object_id', 'index', 'task_id'],
                    'additionalProperties' => false,
                ],
            ];
        }

        if ($context->hasScope(ExternalAgentScopeCatalog::SCOPE_SEO_ANALYSIS_READ)
            && app()->bound(ExternalAgentSeoAnalysisProvider::class)) {
            array_push($tools, ...$this->seoAnalysisToolDefinitions());
            if (app()->bound(ExternalAgentIntentRouteProvider::class)) {
                $tools[] = $this->intentRouteToolDefinition();
            }
        }

        return $tools;
    }

    /** @return array<string, mixed> */
    private function intentRouteToolDefinition(): array
    {
        return [
            'name' => 'seo.intent_route',
            'description' => 'Read-only. SEO-OPS Semantic Router for one site question, the same routing the SEO-OPS Agent uses: returns routing (capability, module, candidates), the implicit skill, the prepared context (evidence or a verified direct response, or a clarification) and provider_policy. No AI model is called and no confirmation-gated action runs. When provider_policy is provider_with_context, answer from context and do not fetch the same data again.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'site_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Website ID. Optional when the connection is scoped to one site.'],
                    'data_language' => ['type' => 'string', 'description' => 'Website data language code from seo.site_list, or all. Defaults to the website primary language. Independent from the reply language.'],
                    'question' => ['type' => 'string', 'description' => 'The user question (current message, max 2000 characters).'],
                    'history' => [
                        'type' => 'array',
                        'description' => 'Optional last turns (max 6) for references such as "nhóm đó"; never treated as evidence.',
                        'items' => [
                            'type' => 'object',
                            'properties' => ['role' => ['type' => 'string', 'enum' => ['user', 'assistant']], 'content' => ['type' => 'string']],
                            'required' => ['role', 'content'],
                        ],
                    ],
                    'include_evidence' => ['type' => 'boolean', 'description' => 'Return the evidence records (default true).'],
                ],
                'required' => ['question'],
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function seoAnalysisToolDefinitions(): array
    {
        $site = ['type' => 'integer', 'minimum' => 1, 'description' => 'Website ID. Optional when the connection is scoped to one site or the account has exactly one site; use seo.site_list otherwise.'];

        return [
            [
                'name' => 'seo.site_list',
                'description' => 'Read-only. Websites this connection may analyse (site_ref, name, domain).',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false],
            ],
            [
                'name' => 'seo.data_read',
                'description' => 'Read-only. One bounded, site-scoped SEO data resource with stable refs and provenance: site profile, articles (inventory, title search, audit ranking low_score/high_score with audited/unaudited counts, relationship_context with keyword/topic/keyword-group/DNA/related-article evidence), article detail, keyword inventory or phrase lookup, keyword landscape, topics/topic detail, internal or external links, content projects. List pages deliver at most 25 records (limit may be up to 100; the effective size is reported) with pagination.retrieved_count/delivered_count/total and an exact continuation: offset/next_offset for articles (including audit rankings), page/next_page for topics, keywords and keyword_inventory. Use seo.dataset_export for large article lists.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'site_id' => $site,
                        'data_language' => ['type' => 'string', 'description' => 'Website data language code from seo.site_list, or all. Defaults to primary language.'],
                        'resource' => ['type' => 'string', 'enum' => ['site', 'articles', 'keyword_inventory', 'keywords', 'topics', 'internal_links', 'external_links', 'content_projects']],
                        'task' => ['type' => 'string', 'enum' => ['low_score', 'high_score', 'relationship_context', 'improve'], 'description' => 'articles only: low_score / high_score = audit ranking of published posts; relationship_context = articles + relationship evidence; improve = improvement candidates.'],
                        'article_ref' => ['type' => 'string', 'description' => 'articles: article:<id> for one article detail.'],
                        'topic_ref' => ['type' => 'string', 'description' => 'topics: topic:<id> for one topic detail.'],
                        'keyword_ref' => ['type' => 'string', 'description' => 'keyword_inventory: keyword:<id>.'],
                        'query' => ['type' => 'string', 'description' => 'Entity text: article title search (articles), keyword phrase (keyword_inventory), topic name (topics).'],
                        'search_mode' => ['type' => 'string', 'enum' => ['exact', 'contains', 'exact_and_contains'], 'description' => 'keyword_inventory phrase matching; default exact.'],
                        'status' => ['type' => 'string', 'description' => 'articles: status filter, e.g. published (matches stored publish/published), draft. Rows return status (canonical) and stored_status (raw).'],
                        'projection' => ['type' => 'string', 'enum' => ['full', 'article_identity'], 'description' => 'articles: article_identity returns only ref, title, slug, status.'],
                        'period' => ['type' => 'string', 'description' => 'content_projects: YYYY-MM.'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Requested page size; lists deliver at most 25 per page (pagination.effective_limit).'],
                        'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'articles lists and low_score/high_score rankings: start position; continue with pagination.next_offset.'],
                        'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'topics, keywords, keyword_inventory lists: page number; continue with pagination.next_page.'],
                    ],
                    'required' => ['resource'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'seo.context_prepare',
                'description' => 'Read-only. Optional shortcut: SEO-OPS Structured RAG understands a natural-language SEO question, plans several data sources and returns bounded evidence with limitations and missing requirements (no AI model is called). You may instead call seo.data_read yourself.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'site_id' => $site,
                        'data_language' => ['type' => 'string', 'description' => 'Website data language code from seo.site_list, or all. Defaults to primary language.'],
                        'question' => ['type' => 'string', 'description' => 'The user question (current message).'],
                        'history' => [
                            'type' => 'array',
                            'description' => 'Optional last turns (max 6) used only to resolve references such as "nhóm đó"; never treated as evidence.',
                            'items' => [
                                'type' => 'object',
                                'properties' => ['role' => ['type' => 'string', 'enum' => ['user', 'assistant']], 'content' => ['type' => 'string']],
                                'required' => ['role', 'content'],
                            ],
                        ],
                        'include_model_input' => ['type' => 'boolean', 'description' => 'Also return the prepared Model Input messages (default false).'],
                    ],
                    'required' => ['question'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'seo.dataset_export',
                'description' => 'Read-only. Export a large article inventory (up to the server row cap) as a private JSONL dataset; returns a manifest (matched_total, exported, omitted, truncated, sha256, expires_at) and a preview. Read rows with seo.dataset_read.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'site_id' => $site,
                        'status' => ['type' => 'string', 'description' => 'Optional stored status filter, e.g. published.'],
                        'limit' => ['type' => 'integer', 'minimum' => 1],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'seo.dataset_read',
                'description' => 'Read-only. Page through rows of a dataset created by seo.dataset_export (same site scope).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'dataset_id' => ['type' => 'string'],
                        'offset' => ['type' => 'integer', 'minimum' => 0],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    ],
                    'required' => ['dataset_id'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionSummary(ExternalAgentContext $context): array
    {
        return [
            'id' => $context->connectionId(),
            'name' => $context->connectionName(),
            'status' => $context->connection->status,
            'scopes' => $context->scopes(),
            'read_only' => $context->isReadOnly(),
            'account_owner_id' => $context->accountOwnerId(),
            'site_id' => $context->connection->isExcludeMode() ? null : $context->scopedSiteId(),
            'audience' => $context->connection->audienceType(),
            'site_mode' => $context->connection->siteMode(),
            'excluded_site_ids' => $context->connection->excludedSiteIdList(),
            'requested_site_id' => $context->requestedSiteId,
        ];
    }

    private function resolveContext(Request $request): ?ExternalAgentContext
    {
        $context = $request->attributes->get(AuthenticateExternalAgent::REQUEST_CONTEXT_KEY);
        if ($context instanceof ExternalAgentContext) {
            return $context;
        }

        return app()->bound(ExternalAgentContext::class)
            ? app(ExternalAgentContext::class)
            : null;
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => 'external_agent_unauthorized',
                'message' => 'External Agent authentication required.',
            ],
        ], 401)->header('Cache-Control', 'no-store');
    }

    private function rpcResult(mixed $id, mixed $result, int $status = 200): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ], $status)->header('Cache-Control', 'no-store');
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function rpcError(mixed $id, int $code, string $message, int $status, ?array $data = null): JsonResponse
    {
        // JSON-RPC over Streamable HTTP: protocol/tool errors travel in the JSON-RPC error object with
        // HTTP 200 (MCP clients surface them as McpError; non-2xx bodies are also replaced by reverse
        // proxies such as nginx `fastcgi_intercept_errors` + `error_page 404`). The semantic status is
        // kept in error.data.http_status. Auth failures before JSON-RPC (middleware) keep 401/403.
        $error = [
            'code' => $code,
            'message' => $this->sanitizer()->scrubError($message),
            'data' => $this->sanitizer()->scrubError(array_merge(['http_status' => $status], $data ?? [])),
        ];

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => $error,
        ], 200)->header('Cache-Control', 'no-store');
    }
}
