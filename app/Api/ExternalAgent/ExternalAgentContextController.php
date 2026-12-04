<?php

declare(strict_types=1);

namespace App\Api\ExternalAgent;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public Agent Context endpoints (no credential needed or accepted for reading documentation):
 *   GET {discovery}                     manifest JSON (modules, entry points, scopes, hashes, URLs)
 *   GET {discovery}/files/{path}.md     one whitelisted Markdown file of the guide package
 *   GET {discovery}/package.zip         ZIP snapshot (same bytes as the admin download)
 * Every response carries an ETag (content hash) and honours If-None-Match with 304.
 * The MCP gateway and its authentication are unchanged and separate.
 */
final class ExternalAgentContextController
{
    public function manifest(Request $request, ExternalAgentContextCatalog $catalog): Response
    {
        $etag = '"'.$catalog->contentHash().'"';
        if ($this->notModified($request, $etag)) {
            return $this->notModifiedResponse($etag, $catalog->version());
        }

        $response = new JsonResponse($catalog->manifest(), 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return $this->withVersionHeaders($response, $etag, $catalog->version());
    }

    public function file(Request $request, ExternalAgentContextCatalog $catalog, string $path): Response
    {
        $content = $catalog->file($path);
        if ($content === null) {
            return $this->notFound();
        }

        $etag = '"'.$catalog->fileHash($content).'"';
        if ($this->notModified($request, $etag)) {
            return $this->notModifiedResponse($etag, $catalog->version());
        }

        return $this->withVersionHeaders(
            response($content, 200, ['Content-Type' => 'text/markdown; charset=UTF-8']),
            $etag,
            $catalog->version(),
        );
    }

    public function package(Request $request, ExternalAgentContextCatalog $catalog, ExternalAgentGuidePackage $package): Response
    {
        $etag = '"'.$catalog->contentHash().'"';
        if ($this->notModified($request, $etag)) {
            return $this->notModifiedResponse($etag, $catalog->version());
        }

        return $this->withVersionHeaders(response($package->buildZip(), 200, [
            'Content-Type' => ExternalAgentGuidePackage::CONTENT_TYPE,
            'Content-Disposition' => 'attachment; filename="'.ExternalAgentGuidePackage::FILENAME.'"',
        ]), $etag, $catalog->version());
    }

    private function notModified(Request $request, string $etag): bool
    {
        $header = (string) $request->headers->get('If-None-Match', '');
        if ($header === '') {
            return false;
        }
        foreach (explode(',', $header) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '*' || $candidate === $etag || $candidate === 'W/'.$etag) {
                return true;
            }
        }

        return false;
    }

    private function notModifiedResponse(string $etag, string $version): Response
    {
        return $this->withVersionHeaders(response('', 304), $etag, $version);
    }

    private function withVersionHeaders(Response $response, string $etag, string $version): Response
    {
        $response->headers->set('ETag', $etag);
        $response->headers->set('Cache-Control', 'public, no-cache');
        $response->headers->set('X-Agent-Context-Version', $version);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'error' => ['code' => 'agent_context_not_found', 'message' => 'Unknown Agent Context file. Read the discovery manifest for valid paths.'],
        ], 404)->header('Cache-Control', 'no-store');
    }
}
