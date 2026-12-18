<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Sign out users whose account has been disabled by an administrator.
     *
     * Running on every web request, it also ends the session of a user who is
     * disabled while already signed in.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isDisabled()) {
            return $next($request);
        }

        Auth::guard()->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => __('This account has been disabled.')], 403);
        }

        return redirect()
            ->route('login')
            ->withErrors(['email' => __('This account has been disabled.')]);
    }
}
