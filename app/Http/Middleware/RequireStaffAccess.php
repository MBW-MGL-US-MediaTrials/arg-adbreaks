<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class RequireStaffAccess
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, ?string $nonProductionEnvironment = null): Response
    {
        if (! app()->isProduction()) {
            abort_if($nonProductionEnvironment !== null && ! app()->environment($nonProductionEnvironment), 404);

            return $next($request);
        }

        $username = $request->getUser();
        $password = $request->getPassword();
        $headers = ['Cache-Control' => 'private, no-store'];
        $challenge = $headers + ['WWW-Authenticate' => 'Basic realm="Live production"'];

        abort_if(blank($username) || blank($password), 401, 'Staff credentials are required.', $challenge);

        $key = 'production-staff-access:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Too many sign-in attempts.', $headers + [
            'Retry-After' => (string) RateLimiter::availableIn($key),
        ]);

        if ($username !== config('dev.admin.username') || ! Auth::validate([
            'username' => $username,
            'password' => $password,
        ])) {
            RateLimiter::hit($key);

            abort(401, 'Staff credentials are invalid.', $challenge);
        }

        RateLimiter::clear($key);

        $response = $next($request);
        $response->headers->set('Cache-Control', $headers['Cache-Control']);

        return $response;
    }
}
