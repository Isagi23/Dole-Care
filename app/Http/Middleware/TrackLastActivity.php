<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackLastActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();

            // Immediately revoke active sessions when an account is deactivated or not approved
            if (! $user->is_active || ! $user->isApproved()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                $message = $user->isPendingApproval()
                    ? 'Your account is pending administrator approval.'
                    : 'Your account has been deactivated. Contact an administrator.';

                return redirect()->route('login')
                    ->with('error', $message);
            }

            $timeout = (int) config('app.auto_logout_minutes', 15);
            $lastActivity = $user->last_activity_at;

            if ($lastActivity && $lastActivity->diffInMinutes(now()) >= $timeout) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')
                    ->with('warning', 'You have been logged out due to inactivity.');
            }

            // Throttle last_activity_at writes to once per minute to avoid write contention under concurrent staff load
            if (! $lastActivity || $lastActivity->diffInSeconds(now()) >= 60) {
                $user->update(['last_activity_at' => now()]);
            }
        }

        return $next($request);
    }
}
