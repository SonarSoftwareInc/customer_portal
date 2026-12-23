<?php

namespace App\Http\Middleware;

use App\Services\CustomerSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use Symfony\Component\HttpFoundation\Response;

class PortalAuth
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $session = new CustomerSession($request->session());

        if (! $session->isOpen()) {
            return $this->refuse($request, utrans('errors.notAuthenticated', [], $request), 401);
        }

        try {
            if (! $session->isCurrent()) {
                $session->end();

                return $this->refuse($request, utrans('errors.notAuthenticated', [], $request), 401);
            }
        } catch (ApiException $e) {
            // The session is left alone so that a short Sonar outage does not log every customer out.
            report($e);

            // The customer was sent here with a warning not to pay again. "Try again later" must not replace it.
            if ($request->session()->has('outcome_unknown') && ! $request->expectsJson()) {
                Session::reflash();

                return redirect('/');
            }

            return $this->refuse($request, utrans('errors.unexpectedError', [], $request), 503);
        }

        return $next($request);
    }

    /**
     * Send the customer to the login page. A script would follow that redirect and take the page for the answer to its
     * request, so it gets an error status instead.
     */
    private function refuse(Request $request, string $message, int $status): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['error' => $message], $status);
        }

        return redirect('/')->withErrors($message);
    }
}
