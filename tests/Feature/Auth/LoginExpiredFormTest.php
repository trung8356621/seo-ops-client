<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Core\Installation\InstallationState;
use App\Core\Installation\InstallationStateManager;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * A stale login form must recover instead of showing "419 Page Expired".
 *
 * Laravel skips CSRF checks in unit tests, so these tests turn the check back on and
 * send requests with an explicit cookie jar and a database session, like a browser.
 */
final class LoginExpiredFormTest extends TestCase
{
    private const EXPIRED = 'Phiên đã hết hạn, vui lòng đăng nhập lại.';

    protected function setUp(): void
    {
        parent::setUp();

        self::assertSame(':memory:', DB::connection()->getDatabaseName());

        $state = new InstallationStateManager(storage_path('framework/testing/installer-auth'));
        $state->setStatusForTesting(InstallationState::INSTALLED);
        $this->app->instance(InstallationStateManager::class, $state);

        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        config(['session.driver' => 'database', 'session.lifetime' => 120, 'session.lottery' => [0, 100]]);

        Schema::dropIfExists('sessions');
        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity');
        });
        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->string('role')->nullable();
            $table->string('status')->nullable();
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });
        DB::table('users')->insert([
            'name' => 'Test',
            'email' => 'login@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'staff',
            'status' => 'active',
        ]);
    }

    public function test_double_submit_lands_on_the_same_page_as_the_first_submit(): void
    {
        $jar = [];
        $token = $this->openForm($jar);

        $first = $this->submit($jar, $token);
        $second = $this->submit($jar, $token);

        self::assertSame(302, $first->getStatusCode());
        self::assertStringNotContainsString('/login', (string) $first->headers->get('Location'));
        self::assertSame(302, $second->getStatusCode());
        self::assertSame($first->headers->get('Location'), $second->headers->get('Location'));
    }

    public function test_form_from_a_parallel_tab_returns_to_a_working_form(): void
    {
        $tabA = [];
        $tabB = [];
        $tokenA = $this->openForm($tabA);
        $this->openForm($tabB);
        $jar = array_merge($tabA, $tabB);

        $this->assertRecovers($jar, $this->submit($jar, $tokenA));
    }

    public function test_form_left_open_past_the_session_lifetime_returns_to_a_working_form(): void
    {
        $jar = [];
        $token = $this->openForm($jar);

        $this->travel(121)->minutes();

        $this->assertRecovers($jar, $this->submit($jar, $token));
    }

    public function test_csrf_still_rejects_a_login_without_a_valid_token(): void
    {
        $jar = [];
        $this->openForm($jar);

        $response = $this->submit($jar, 'wrong-token');

        self::assertSame(route('login'), $response->headers->get('Location'));
        self::assertSame(0, DB::table('sessions')->whereNotNull('user_id')->count());
    }

    public function test_json_and_other_routes_keep_the_419_status(): void
    {
        $jar = [];
        $this->openForm($jar);

        self::assertSame(419, $this->submit($jar, 'wrong-token', ['HTTP_ACCEPT' => 'application/json'])->getStatusCode());
        self::assertSame(419, $this->send('POST', '/logout', $jar, ['_token' => 'wrong-token'])->getStatusCode());
    }

    /** @param array<string, string> $jar */
    private function assertRecovers(array &$jar, Response $response): void
    {
        self::assertSame(302, $response->getStatusCode());
        self::assertSame(route('login'), $response->headers->get('Location'));

        $page = $this->send('GET', '/login', $jar);
        $html = (string) $page->getContent();
        self::assertStringContainsString(self::EXPIRED, $html);
        self::assertStringContainsString('value="login@example.test"', $html);
        self::assertStringNotContainsString('test-password', $html);

        $retry = $this->submit($jar, $this->tokenIn($html));
        self::assertSame(302, $retry->getStatusCode());
        self::assertStringNotContainsString('/login', (string) $retry->headers->get('Location'));
    }

    /** @param array<string, string> $jar */
    private function openForm(array &$jar): string
    {
        return $this->tokenIn((string) $this->send('GET', '/login', $jar)->getContent());
    }

    private function tokenIn(string $html): string
    {
        self::assertSame(1, preg_match('/name="_token" value="([^"]+)"/', $html, $match));

        return $match[1];
    }

    /**
     * @param  array<string, string>  $jar
     * @param  array<string, string>  $server
     */
    private function submit(array &$jar, string $token, array $server = []): Response
    {
        return $this->send('POST', '/login', $jar, [
            '_token' => $token,
            'email' => 'login@example.test',
            'password' => 'test-password',
        ], $server);
    }

    /**
     * @param  array<string, string>  $jar
     * @param  array<string, string>  $data
     * @param  array<string, string>  $server
     */
    private function send(string $method, string $path, array &$jar, array $data = [], array $server = []): Response
    {
        // Each browser request gets a new PHP process: drop the session and guard kept in memory.
        $this->app['session']->forgetDrivers();
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect');

        $origin = 'https://'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
        $response = $this->app->make(Kernel::class)->handle(
            Request::create($origin.$path, $method, $data, $jar, [], $server),
        );
        foreach ($response->headers->getCookies() as $cookie) {
            $jar[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    }
}
