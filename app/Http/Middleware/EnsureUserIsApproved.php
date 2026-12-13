<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class EnsureUserIsApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user || !$user->isApproved()) {
            return response()->json(['message' => 'Your account is not active.'], 403);
        }
        if ($user->isStoreUser() && !$user->store?->is_active) {
            return response()->json(['message' => 'Your account is not active.'], 403);
        }
        $issuedFor = (int) (auth('api')->payload()->get('pwd') ?? 0);
        $current = (int) ($user->password_changed_at?->timestamp ?? 0);
        if ($issuedFor !== $current) {
            return response()->json(['message' => 'Your session is no longer valid. Please sign in again.'], 401);
        }
        return $next($request);
    }
}