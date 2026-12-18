<?php

declare(strict_types=1);

namespace OptimAI\Http\Controllers;

use OptimAI\Domain\Auth\AuthService;
use OptimAI\Http\Csrf;
use OptimAI\Http\HttpException;
use OptimAI\Http\JsonResponse;
use OptimAI\Http\Request;

/**
 * Session-based authentication endpoints.
 */
final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
    ) {
    }

    public function register(Request $request): JsonResponse
    {
        $input = $request->json();

        return JsonResponse::ok(
            $this->auth->register(self::str($input, 'email'), self::str($input, 'password'), self::str($input, 'name')),
            201,
        );
    }

    public function login(Request $request): JsonResponse
    {
        $input = $request->json();
        $user = $this->auth->attempt(self::str($input, 'email'), self::str($input, 'password'));

        if ($user === null) {
            throw new HttpException(401, 'INVALID_CREDENTIALS', 'Invalid email or password.');
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $this->csrf->rotate();

        return JsonResponse::ok(['user' => $user, 'csrf_token' => $this->csrf->token()]);
    }

    public function logout(): JsonResponse
    {
        $_SESSION = [];

        if ((bool) ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'],
            ]);
        }

        session_destroy();

        return JsonResponse::ok(null, 204);
    }

    /** @param array<string, mixed> $input */
    private static function str(array $input, string $key): string
    {
        $value = $input[$key] ?? '';

        return is_string($value) ? $value : '';
    }
}
