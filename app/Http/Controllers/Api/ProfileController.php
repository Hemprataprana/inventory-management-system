<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);
        $user = $request->user();
        $user->update($data);
        return response()->json([
            'message' => 'Profile updated.',
            'user'    => $user->load('store:id,name,code'),
        ]);
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password'         => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }
        $user->update([
            'password'            => $data['password'],   
            'password_changed_at' => now(),               
        ]);
  $token = auth('api')->login($user);
        return response()->json([
            'message'      => 'Password changed. Other devices have been signed out.',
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

    /** The user's own last 10 events, including failed sign-ins on their account */
    public function activity(Request $request): JsonResponse
    {
        $id = $request->user()->id;
        $logs = AuditLog::where(function ($q) use ($id) {
                $q->where('user_id', $id)
                  ->orWhere(function ($w) use ($id) {
                      $w->whereIn('action', ['auth.login_failed', 'auth.login_denied'])
                        ->where('subject_id', (string) $id);
                  });
            })
            ->latest('id')
            ->limit(10)
            ->get(['id', 'created_at', 'action', 'description', 'ip_address']);
        return response()->json(['data' => $logs]);
    }
}