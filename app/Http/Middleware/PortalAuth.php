<?php

namespace App\Http\Middleware;

use App\ContactCredentialVersion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PortalAuth
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get('authenticated') !== true) {
            return $this->sendToLogin($request);
        }

        if ($this->passwordChangedSinceLogin($request)) {
            return $this->endSession($request);
        }

        return $next($request);
    }

    /**
     * Whether the contact's password was changed or reset after this session logged in.
     */
    private function passwordChangedSinceLogin(Request $request): bool
    {
        $contactId = (int) ($request->session()->get('user')->contact_id ?? 0);

        return (int) $request->session()->get(ContactCredentialVersion::SESSION_KEY, 0)
            !== ContactCredentialVersion::current($contactId);
    }

    /**
     * Log this session out and send it to the login page.
     */
    private function endSession(Request $request): Response
    {
        // Without this the guest middleware on the login page would still see a logged in session and send it back.
        $request->session()->invalidate();

        return $this->sendToLogin($request);
    }

    private function sendToLogin(Request $request): Response
    {
        return redirect('/')->withErrors(utrans('errors.notAuthenticated', [], $request));
    }
}
