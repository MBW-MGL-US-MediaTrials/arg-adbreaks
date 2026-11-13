<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateInternalUser
{
    public function __construct(private Factory $auth) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $field = str_contains((string) $request->getUser(), '@') ? 'email' : 'username';
        $this->auth->guard()->basic($field);

        return $next($request);
    }
}
