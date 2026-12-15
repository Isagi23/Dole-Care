<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class ResetPasswordController extends Controller
{
    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', PasswordRule::min(8)->mixedCase()->numbers()->symbols(), 'confirmed'],
        ]);

        $email = mb_strtolower(trim((string) $request->input('email')));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user || ! $user->is_active || ! $user->isApproved()) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'This password reset link is invalid or has expired.']);
        }

        $status = Password::broker()->reset(
            [
                'email' => $user->email,
                'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $request->input('token'),
            ],
            function (User $resetUser, string $password): void {
                $resetUser->forceFill([
                    'password' => $password,
                    'must_reset_password' => false,
                    'remember_token' => Str::random(60),
                ])->save();

                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $resetUser->id)->delete();
                }

                AuditLog::log([
                    'action' => 'password_reset',
                    'model_type' => User::class,
                    'model_id' => $resetUser->id,
                    'description' => "User {$resetUser->name} completed password reset via email link",
                ]);
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')
                ->with('status', 'Your password has been reset successfully. You may now sign in with your new password.');
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => __($status)]);
    }

    public function showOfflineForm(Request $request): View
    {
        return view('auth.offline-reset', [
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function resetWithRecoveryCode(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'recovery_code' => ['required', 'string', 'min:8', 'max:20'],
            'password' => ['required', 'string', PasswordRule::min(8)->mixedCase()->numbers()->symbols(), 'confirmed'],
        ]);

        $email = mb_strtolower(trim((string) $request->input('email')));
        $normalizedCode = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('recovery_code')));

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        $isValid = $user !== null
            && $user->is_active
            && $user->isApproved()
            && ! empty($user->recovery_code_hash)
            && $user->recovery_code_expires_at !== null
            && $user->recovery_code_expires_at->isFuture()
            && Hash::check($normalizedCode, $user->recovery_code_hash);

        if (! $isValid) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['recovery_code' => 'Invalid or expired recovery code. Please ask your Administrator for a new one-time code.']);
        }

        $user->forceFill([
            'password' => $request->input('password'),
            'must_reset_password' => false,
            'recovery_code_hash' => null,
            'recovery_code_expires_at' => null,
            'remember_token' => Str::random(60),
        ])->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        AuditLog::log([
            'action' => 'offline_password_reset',
            'model_type' => User::class,
            'model_id' => $user->id,
            'description' => "User {$user->name} completed offline password reset via Admin recovery code",
        ]);

        return redirect()->route('login')
            ->with('status', 'Your password has been updated using your offline recovery code. You may now sign in.');
    }
}
