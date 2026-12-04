<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user || !$request->hasSession()) {
            return $next($request);
        }

        $currentVersion = max(1, (int) ($user->session_version ?? 1));
        $sessionVersion = $request->session()->get('auth_session_version');

        if (!$user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Your account has been deactivated. Please contact the Hospital Administrator.']);
        }

        if ($sessionVersion === null) {
            $request->session()->put('auth_session_version', $currentVersion);
            return $next($request);
        }

        if ((int) $sessionVersion !== $currentVersion) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('error', 'You were signed out because all other sessions were logged out or your password was updated.');
        }

        return $next($request);
    }
}
