<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class JwtAuthMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie('token');

        if (! $token && $request->bearerToken()) {
            $token = $request->bearerToken();
        }

        if (! $token) {
            return response()->json([
                'error' => 'Access denied. No session token provided.',
            ], 401);
        }

        $payload = self::verifyToken($token);
        if (! $payload || empty($payload['userId'])) {
            return response()->json([
                'error' => 'Session expired or invalid. Please sign in again.',
            ], 401);
        }

        $user = User::find($payload['userId']);
        if (! $user) {
            return response()->json([
                'error' => 'User not found.',
            ], 401);
        }

        $request->setUserResolver(fn () => $user);
        $request->attributes->set('auth_payload', $payload);

        return $next($request);
    }

    public static function createToken(array $payload, int $ttlSeconds = 2592000): string
    {
        $header = self::base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload['iat'] = time();
        $payload['exp'] = time() + $ttlSeconds;
        $body = self::base64UrlEncode(json_encode($payload));

        $secret = (string) config('ai.jwt_secret', 'fallback_secret');
        $signature = self::base64UrlEncode(hash_hmac('sha256', "{$header}.{$body}", $secret, true));

        return "{$header}.{$body}.{$signature}";
    }

    public static function verifyToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$header, $body, $signature] = $parts;
        $secret = (string) config('ai.jwt_secret', 'fallback_secret');
        $expected = self::base64UrlEncode(hash_hmac('sha256', "{$header}.{$body}", $secret, true));

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $payload = json_decode(self::base64UrlDecode($body), true);
        if (! is_array($payload)) {
            return null;
        }

        if (isset($payload['exp']) && time() > (int) $payload['exp']) {
            return null;
        }

        return $payload;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(strtr($data, '-_', '+/')) ?: '';
    }
}
