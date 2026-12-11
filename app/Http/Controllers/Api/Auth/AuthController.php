<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        // role and status are set here on the server, never taken from the request
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],   // hashed by the model cast
            'phone' => $data['phone'] ?? null,
            'role' => 'store',
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Registration successful. Your account is awaiting admin approval.',
            'user' => $user->only(['id', 'name', 'email', 'status']),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Invalid email or password.'], 401);
        }

        $statusMessage = match ($user->status) {
            'pending' => 'Your account is awaiting admin approval.',
            'rejected' => 'Your registration was rejected. Reason: ' . ($user->rejection_reason ?? 'not specified'),
            'blocked' => 'Your account has been blocked. Please contact the admin.',
            default => null,
        };

        if ($statusMessage) {
            return response()->json(['message' => $statusMessage], 403);
        }

        if ($user->isStoreUser() && !$user->store_id) {
            return response()->json(['message' => 'No store is assigned to your account yet.'], 403);
            if ($user->isStoreUser() && !$user->store?->is_active) {
                return response()->json(['message' => 'Your store is currently inactive. Please contact the admin.'], 403);
            }
        }


        // the token is only issued after every check has passed
        $token = auth('api')->login($user);

        return $this->tokenResponse($token, $user);
    }

    public function me(): JsonResponse
    {
        $user = auth('api')->user()->load('store:id,name,code');

        return response()->json(['user' => $user]);
    }

    public function logout(): JsonResponse
    {
        auth('api')->logout();   // adds the token to the blacklist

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
            'token_type' => 'bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'store_id' => $user->store_id,
            ],
        ]);
    }
}