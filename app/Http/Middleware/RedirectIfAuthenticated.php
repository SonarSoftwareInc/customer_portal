<?php

namespace App\Http\Middleware;

use App\Services\CustomerSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfAuthenticated
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, ?string $guard = null): Response
    {
        $session = new CustomerSession($request->session());

        if ($session->isOpen()) {
            try {
                if ($session->isCurrent()) {
                    // PortalAuth may have sent the customer here with an error that no page has shown yet.
                    Session::reflash();

                    return redirect('/portal/billing');
                }

                $session->end();
            } catch (ApiException $e) {
                // PortalAuth sends the customer here in this case; redirecting them back would never end.
                report($e);
            }
        }

        return $next($request);
    }
}
