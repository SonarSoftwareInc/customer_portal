<?php

namespace App\Http\Middleware;

use App\Services\CustomerSession;
use Closure;
use Illuminate\Http\Request;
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
            return redirect('/')->withErrors(utrans('errors.notAuthenticated', [], $request));
        }

        try {
            if (! $session->isCurrent()) {
                $session->end();

                return redirect('/')->withErrors(utrans('errors.notAuthenticated', [], $request));
            }
        } catch (ApiException $e) {
            // The session is left alone so that a short Sonar outage does not log every customer out.
            report($e);

            return redirect('/')->withErrors(utrans('errors.unexpectedError', [], $request));
        }

        return $next($request);
    }
}
