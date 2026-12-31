<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Api\ExternalAgent\Contracts\ExternalAgentManagerActionEffects;
use App\Api\ExternalAgent\Contracts\ExternalAgentManagerActor;
use App\Api\ExternalAgent\Contracts\ExternalAgentManagerWorkflowProvider;
use App\Api\ExternalAgent\DesktopManagerAccess;
use App\Api\ExternalAgent\ExternalAgentContext;
use App\Api\ExternalAgent\ExternalAgentManagerController;
use App\Api\ExternalAgent\ExternalAgentResourceScope;
use App\Api\ExternalAgent\Middleware\AuthenticateExternalAgent;
use App\Models\ExternalAgentConnection;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Prohibitions of an Agent Run at the one door of every Manager workflow (AG-02 P5). The real controller, the real
 * Manager check and the real website scope; only the product provider is a double that counts how often it is reached.
 */
final class ExternalAgentRunConstraintsTest extends TestCase
{
    /** @var list<string> */
    public array $reached = [];

    private ExternalAgentConnection $connection;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropAllTables();
        Schema::create('users', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->string('role');
            $t->string('status')->default('active');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('sites', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('domain');
            $t->string('status')->nullable();
            $t->boolean('ssl')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });
        $this->owner = User::query()->forceCreate(['name' => 'O', 'email' => 'o@example.test', 'password' => 'x', 'role' => User::ROLE_OWNER, 'status' => 'active']);
        $this->connection = (new ExternalAgentConnection)->forceFill([
            'id' => 1, 'name' => 'Desk', 'user_id' => $this->owner->id, 'account_owner_id' => $this->owner->id,
            'audience' => ExternalAgentConnection::AUDIENCE_DESKTOP_MANAGER, 'site_mode' => ExternalAgentConnection::SITE_MODE_EXCLUDE, 'scopes' => [],
        ]);
        $test = $this;
        $this->app->instance(ExternalAgentManagerWorkflowProvider::class, new class($test) implements ExternalAgentManagerWorkflowProvider
        {
            public function __construct(private readonly ExternalAgentRunConstraintsTest $test) {}

            public function workflows(): array
            {
                return ['planning'];
            }

            public function handle(string $workflow, string $action, string $method, array $input, ExternalAgentManagerActor $actor): array
            {
                $this->test->reached[] = $action;

                return ['status' => 200, 'body' => ['done' => $action]];
            }
        });
        $this->app->instance(ExternalAgentManagerActionEffects::class, new class implements ExternalAgentManagerActionEffects
        {
            public function effects(string $workflow, string $action): ?array
            {
                return ['plan-simulate' => [], 'session-handoff' => ['creates_task', 'changes_owner'], 'ideas-add' => ['creates_draft']][$action] ?? null;
            }

            public function constraints(): array
            {
                return ['simulate_only' => ['creates_draft', 'creates_task', 'changes_owner'], 'no_assign' => ['creates_task', 'changes_owner']];
            }
        });
    }

    public function test_without_the_header_nothing_changes_even_for_an_action_nobody_declared(): void
    {
        foreach (['session-handoff', 'not-declared', 'ideas-add'] as $action) {
            self::assertSame(200, $this->call_($action)->getStatusCode());
        }
        self::assertSame(['session-handoff', 'not-declared', 'ideas-add'], $this->reached);
    }

    public function test_a_prohibition_stops_the_action_before_it_reaches_the_product(): void
    {
        $res = $this->call_('session-handoff', 'no_assign');
        self::assertSame(409, $res->getStatusCode());
        self::assertSame('run_constraint', $res->getData(true)['error']['code']);
        self::assertSame(409, $this->call_('ideas-add', 'simulate_only,no_assign')->getStatusCode());
        self::assertSame([], $this->reached);

        self::assertSame(200, $this->call_('ideas-add', 'no_assign')->getStatusCode(), 'a draft assigns nobody');
        self::assertSame(200, $this->call_('plan-simulate', 'simulate_only, no_assign')->getStatusCode());
        self::assertSame(['ideas-add', 'plan-simulate'], $this->reached);
    }

    public function test_an_undeclared_action_an_unknown_prohibition_and_a_bad_run_id_are_refused(): void
    {
        self::assertSame(409, $this->call_('not-declared', 'no_assign')->getStatusCode());
        $unknown = $this->call_('plan-simulate', 'no_assign,no_everything');
        self::assertSame(422, $unknown->getStatusCode());
        self::assertSame('run_constraint_invalid', $unknown->getData(true)['error']['code']);
        self::assertSame(422, $this->call_('plan-simulate', '', 'drop table')->getStatusCode());
        self::assertSame([], $this->reached);
    }

    public function test_a_product_without_an_effects_table_refuses_every_action_of_a_run_with_prohibitions(): void
    {
        unset($this->app[ExternalAgentManagerActionEffects::class]);
        self::assertSame(409, $this->call_('plan-simulate', 'simulate_only')->getStatusCode());
        self::assertSame(200, $this->call_('plan-simulate')->getStatusCode());
    }

    public function test_leaving_the_header_out_is_not_stopped_so_the_header_is_no_permission_layer(): void
    {
        // Documents the known limit (AG-02 05-P5): the check trusts the client to send its prohibitions.
        self::assertSame(200, $this->call_('session-handoff', '', 'run_abcdef1234')->getStatusCode());
        self::assertSame(['session-handoff'], $this->reached);
    }

    private function call_(string $action, string $constraints = '', string $run = ''): JsonResponse
    {
        $request = Request::create('/api/v1/external-agent/manager/workflows/planning/'.$action, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
        if ($constraints !== '') {
            $request->headers->set('X-Agent-Constraints', $constraints);
        }
        if ($run !== '') {
            $request->headers->set('X-Agent-Run', $run);
        }
        $request->attributes->set(AuthenticateExternalAgent::REQUEST_CONTEXT_KEY, new ExternalAgentContext($this->connection));

        return (new ExternalAgentManagerController(app(DesktopManagerAccess::class), app(ExternalAgentResourceScope::class)))->workflow($request, 'planning', $action);
    }
}
