<?php

namespace App\Http\Middleware;

use App\Enums\RoleEnum;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureAccountNotDisabled
{
    /**
     * Rejects requests from disabled or unapproved corporate accounts, so tokens
     * issued before status changes stop working immediately.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::guard('users')->user();

        if ($user && $user->is_disabled) {
            return response()->json([
                'status' => false,
                'message' => 'Your account has been disabled. Please contact ExamsNepal support.',
            ], 403);
        }

        if ($user && $user->role?->name === RoleEnum::CORPORATE->value && ! $user->is_approved) {
            return response()->json([
                'status' => false,
                'message' => 'Your account is pending admin approval. Please wait until an administrator approves your account.',
            ], 403);
        }

        return $next($request);
    }
}
