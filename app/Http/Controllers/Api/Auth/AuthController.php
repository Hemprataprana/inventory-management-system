<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = User::create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => $data['password'], 
            'phone'    => $data['phone'] ?? null,
            'role'     => 'store',
            'status'   => 'pending',
        ]);
        AuditLogger::record('auth.register', "New store user registered: {$user->email}", $user, 'User', $user->id);
        return response()->json([
            'message' => 'Registration successful. Your account is awaiting admin approval.',
            'user'    => $user->only(['id', 'name', 'email', 'status']),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();
        if (! $user || ! Hash::check($request->password, $user->password)) {
            AuditLogger::record('auth.login_failed', "Failed sign-in attempt for {$request->email}", null, 'User', $user?->id);
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }
        $statusMessage = match ($user->status) {
            'pending'  => 'Your account is awaiting admin approval.',
            'rejected' => 'Your registration was rejected. Reason: ' . ($user->rejection_reason ?? 'not specified'),
            'blocked'  => 'Your account has been blocked. Please contact the admin.',
            default    => null,
        };
        if ($statusMessage) {
            AuditLogger::record('auth.login_denied', "Sign-in refused for {$user->email} ({$user->status})", null, 'User', $user->id);
            return response()->json(['message' => $statusMessage], 403);
        }
        if ($user->isStoreUser() && ! $user->store_id) {
            return response()->json(['message' => 'No store is assigned to your account yet.'], 403);
        }
        if ($user->isStoreUser() && ! $user->store?->is_active) {
            AuditLogger::record('auth.login_denied', "Sign-in refused for {$user->email} (store inactive)", null, 'User', $user->id);
            return response()->json(['message' => 'Your store is currently inactive. Please contact the admin.'], 403);
        }
        $token = auth('api')->login($user);
        AuditLogger::record('auth.login', 'Signed in', $user, 'User', $user->id);
        return $this->tokenResponse($token, $user);
    }

    public function me(): JsonResponse
    {
        $user = auth('api')->user()->load('store:id,name,code');
        return response()->json(['user' => $user]);
    }

    public function logout(): JsonResponse
    {
        AuditLogger::record('auth.logout', 'Signed out', auth('api')->user());
        auth('api')->logout();
        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function refresh(): JsonResponse
    {
        $token = auth('api')->refresh();
        return $this->tokenResponse($token, auth('api')->user());
    }

    protected function tokenResponse(string $token, User $user): JsonResponse
    {
        return response()->json([
            'access_token' => $token,
            'token_type'   => 'bearer',
            'expires_in'   => auth('api')->factory()->getTTL() * 60,
            'user'         => [
                'id'       => $user->id,
                'name'     => $user->name,
                'email'    => $user->email,
                'role'     => $user->role,
                'store_id' => $user->store_id,
            ],
        ]);
    }
}