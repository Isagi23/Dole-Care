<?php

namespace App\Providers;

use App\Models\DuplicateFlag;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Request-scoped cache of navigation counters so badges stay in sync.
     *
     * @var array{navDuplicateTotal: int, navDuplicatePending: int, navPendingUsersCount: int}|null
     */
    private ?array $navStats = null;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        View::composer(
            ['layouts.partials.topbar', 'layouts.partials.sidebar'],
            fn ($view) => $view->with($this->navStats()),
        );
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = mb_strtolower(trim((string) $request->input('email')));

            return Limit::perMinute(5)
                ->by($email.'|'.$request->ip())
                ->response(function (Request $request, array $headers) {
                    $retryAfter = (int) ($headers['Retry-After'] ?? 60);
                    $message = "Too many login attempts. Please try again in {$retryAfter} seconds.";

                    return redirect()->route('login')
                        ->withErrors(['email' => $message])
                        ->with('error', $message)
                        ->withInput($request->only('email'));
                });
        });

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perHour(5)
                ->by((string) $request->ip())
                ->response(function (Request $request, array $headers) {
                    $retryAfter = (int) ($headers['Retry-After'] ?? 60);
                    $message = "Too many registration requests from this network. Please try again in {$retryAfter} seconds.";

                    return redirect()->route('register')
                        ->withErrors(['email' => $message])
                        ->with('error', $message)
                        ->withInput($request->except(['password', 'password_confirmation']));
                });
        });

        RateLimiter::for('password-reset-request', function (Request $request): Limit {
            $email = mb_strtolower(trim((string) $request->input('email')));

            return Limit::perMinutes(15, 3)
                ->by($email.'|'.$request->ip())
                ->response(function (Request $request, array $headers) {
                    $retryAfter = (int) ($headers['Retry-After'] ?? 60);
                    $message = "Too many password reset requests. Please try again in {$retryAfter} seconds.";

                    return redirect()->route('password.request')
                        ->withErrors(['email' => $message])
                        ->with('error', $message)
                        ->withInput($request->only('email'));
                });
        });

        RateLimiter::for('password-reset-submit', function (Request $request): Limit {
            $email = mb_strtolower(trim((string) $request->input('email')));

            return Limit::perMinutes(15, 5)
                ->by($email.'|'.$request->ip())
                ->response(function (Request $request, array $headers) {
                    $retryAfter = (int) ($headers['Retry-After'] ?? 60);
                    $message = "Too many password reset attempts. Please try again in {$retryAfter} seconds.";

                    return back()
                        ->withErrors(['email' => $message])
                        ->with('error', $message)
                        ->withInput($request->only('email'));
                });
        });
    }

    /**
     * Resolve navigation counters once per request.
     *
     * @return array{navDuplicateTotal: int, navDuplicatePending: int, navPendingUsersCount: int}
     */
    private function navStats(): array
    {
        if ($this->navStats === null) {
            $row = DuplicateFlag::activeRecords()
                ->selectRaw("COUNT(*) as total_count, SUM(status = 'pending') as pending_count")
                ->first();

            $pendingUsers = 0;
            if (Schema::hasColumn('users', 'approval_status')) {
                $pendingUsers = User::where('approval_status', User::APPROVAL_PENDING)->count();
            }

            $this->navStats = [
                'navDuplicateTotal' => (int) ($row->total_count ?? 0),
                'navDuplicatePending' => (int) ($row->pending_count ?? 0),
                'navPendingUsersCount' => $pendingUsers,
            ];
        }

        return $this->navStats;
    }
}
