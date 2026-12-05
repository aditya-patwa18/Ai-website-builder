<?php

namespace App\Http\Controllers;

use App\Http\Middleware\JwtAuthMiddleware;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $name = trim((string) $request->input('name', ''));
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');

        if ($name === '' || $email === '' || $password === '') {
            return response()->json(['error' => 'Name, email, and password are required'], 400);
        }

        if (User::where('email', $email)->exists()) {
            return response()->json(['error' => 'An account with this email already exists'], 400);
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);

        $token = JwtAuthMiddleware::createToken([
            'userId' => (string) $user->id,
            'email' => $user->email,
        ]);

        return response()->json([
            'user' => [
                '_id' => (string) $user->id,
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ], 201)->cookie(
            'token',
            $token,
            60 * 24 * 30,
            '/',
            null,
            app()->environment('production'),
            true,
            false,
            'lax'
        );
    }

    public function login(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');

        if ($email === '' || $password === '') {
            return response()->json(['error' => 'Email and password are required'], 400);
        }

        $user = User::where('email', $email)->first();
        if (! $user || ! Hash::check($password, $user->password)) {
            return response()->json(['error' => 'Invalid email or password'], 401);
        }

        $token = JwtAuthMiddleware::createToken([
            'userId' => (string) $user->id,
            'email' => $user->email,
        ]);

        return response()->json([
            'user' => [
                '_id' => (string) $user->id,
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ], 201)->cookie(
            'token',
            $token,
            60 * 24 * 30,
            '/',
            null,
            app()->environment('production'),
            true,
            false,
            'lax'
        );
    }

    public function logout(): JsonResponse
    {
        return response()->json(['success' => true])->cookie(
            'token',
            '',
            -1,
            '/',
            null,
            app()->environment('production'),
            true,
            false,
            'lax'
        );
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Not authenticated'], 401);
        }

        return response()->json([
            'user' => [
                '_id' => (string) $user->id,
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }
}
