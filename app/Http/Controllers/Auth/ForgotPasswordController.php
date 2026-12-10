<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Throwable;

class ForgotPasswordController extends Controller
{
    public function showLinkRequestForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = mb_strtolower(trim((string) $request->input('email')));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        // Generic response prevents unauthenticated email enumeration
        $genericMessage = 'If an active account is registered with that email address, a password reset link has been sent. Please check your inbox (link expires in 30 minutes).';

        if (! $user || ! $user->is_active || ! $user->isApproved()) {
            return redirect()->route('password.request')->with('status', $genericMessage);
        }

        try {
            $broker = Password::broker();
            $token = $broker->createToken($user);
            $user->sendPasswordResetNotification($token);

            AuditLog::log([
                'action' => 'password_reset_request',
                'model_type' => User::class,
                'model_id' => $user->id,
                'description' => "Password reset link sent via email to {$user->email}",
            ]);
        } catch (Throwable $e) {
            Log::error('SMTP password reset email failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('password.request')
                ->withInput($request->only('email'))
                ->with('error', 'Unable to send the password reset email right now. Please verify SMTP mail configuration or contact your administrator.');
        }

        return redirect()->route('password.request')->with('status', $genericMessage);
    }
}
