<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $email = trim((string) $credentials['email']);
        $existingUser = User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();

        if (! $existingUser) {
            $message = 'No account found with this email address. This user is not registered in the system.';

            return redirect()->route('login')
                ->withErrors(['email' => $message])
                ->with('error', $message)
                ->withInput($request->only('email'));
        }

        if ($existingUser->isPendingApproval()) {
            $message = 'Your account registration is pending administrator approval. Please wait until an administrator approves your request.';

            return redirect()->route('login')
                ->withErrors(['email' => $message])
                ->with('error', $message)
                ->withInput($request->only('email'));
        }

        if ($existingUser->isRejected()) {
            $reason = $existingUser->rejection_reason ? " Reason: {$existingUser->rejection_reason}" : '';
            $message = 'Your account registration request was declined by an administrator.'.$reason;

            return redirect()->route('login')
                ->withErrors(['email' => $message])
                ->with('error', $message)
                ->withInput($request->only('email'));
        }

        if (! $existingUser->is_active) {
            $message = 'Your account has been deactivated. Contact an administrator.';

            return redirect()->route('login')
                ->withErrors(['email' => $message])
                ->with('error', $message)
                ->withInput($request->only('email'));
        }

        if (Auth::attempt(['email' => $existingUser->email, 'password' => $credentials['password']], $request->boolean('remember'))) {
            $user = Auth::user();

            $request->session()->regenerate();
            $user->update(['last_activity_at' => now()]);

            AuditLog::log([
                'action' => 'login',
                'description' => "User {$user->name} logged in",
            ]);

            if ($user->must_reset_password) {
                return redirect()->route('password.change');
            }

            return redirect()->intended(route('dashboard'));
        }

        $message = 'Wrong email or password. The password you entered is incorrect.';

        return redirect()->route('login')
            ->withErrors(['password' => $message])
            ->with('error', $message)
            ->withInput($request->only('email'));
    }

    public function logout(Request $request): RedirectResponse
    {
        AuditLog::log([
            'action' => 'logout',
            'description' => 'User '.Auth::user()?->name.' logged out',
        ]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
