<?php

namespace Kabinet\Laravel;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Kabinet\Kabinet;

/**
 * Sign-in for the panel's SPA, as Sanctum's SPA flow does it: Laravel's session guard, a session
 * cookie and CSRF via the `XSRF-TOKEN` cookie. No tokens: the frontend is served from the same site.
 */
final class SessionController
{
    /**
     * Nothing to do: the `web` group's CSRF middleware sets `XSRF-TOKEN` on every response. The SPA
     * calls this before its first write, when it has no cookie yet.
     */
    public function csrfCookie(): Response
    {
        return response()->noContent();
    }

    /** `{ email, password }`. One message for every failure, so it doesn't tell which emails exist. */
    public function login(Request $request): array
    {
        $credentials = $request->validate(['email' => 'required|string', 'password' => 'required|string']);

        // Only failures count: 5 a minute per email and address, 30 per address across emails (spraying), then
        // Laravel's own 429. ASCII: an accent-insensitive collation finds `ádmin@` as `admin@`, so must the counter.
        $throttle = 'login:'.Str::ascii(Str::lower($credentials['email'])).'|'.$request->ip();
        $address = 'login:'.$request->ip();
        foreach ([$throttle => 5, $address => 30] as $key => $attempts) {
            if (RateLimiter::tooManyAttempts($key, $attempts)) {
                throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => RateLimiter::availableIn($key)]);
            }
        }
        // A user the panel doesn't allow gets the same answer as a wrong password: it doesn't tell who is staff.
        $guard = Auth::guard('kabinet');
        if (! $guard->validate($credentials) || ! self::allowed($guard->getLastAttempted())) {
            RateLimiter::hit($throttle);
            RateLimiter::hit($address);
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        $guard->login($guard->getLastAttempted());
        // Only the email's counter: a success of one's own must not reset the address's.
        RateLimiter::clear($throttle);
        // A new session id: one planted in the browser before sign-in is worthless (fixation).
        $request->session()->regenerate();

        return self::user(Auth::guard('kabinet')->user());
    }

    public function me(Request $request): array
    {
        return self::user($request->user());
    }

    /** Ends the session on the server too: its old cookie no longer signs anyone in. */
    public function logout(Request $request): Response
    {
        Auth::guard('kabinet')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    private static function allowed(Authenticatable $user): bool
    {
        return app(Kabinet::class)->allows($user);
    }

    /** @return array{id: string, name: string, email: string} the key a string, as every key in the protocol */
    private static function user(Authenticatable $user): array
    {
        return ['id' => (string) $user->getAuthIdentifier(), 'name' => $user->name, 'email' => $user->email];
    }
}
