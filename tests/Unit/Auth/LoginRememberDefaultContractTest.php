<?php

declare(strict_types=1);

namespace Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;

final class LoginRememberDefaultContractTest extends TestCase
{
    public function test_login_remember_checkbox_defaults_checked_without_localstorage(): void
    {
        $root = dirname(__DIR__, 3);
        $blade = (string) file_get_contents($root.'/resources/views/auth/login.blade.php');

        self::assertStringContainsString("name=\"remember\"", $blade);
        self::assertStringContainsString("@checked(old('remember', true))", $blade);
        self::assertStringNotContainsString('localStorage', $blade);

        $request = (string) file_get_contents($root.'/app/Http/Requests/Auth/LoginRequest.php');
        self::assertStringContainsString("\$this->boolean('remember')", $request);
        self::assertStringContainsString('Auth::attempt', $request);
    }
}
