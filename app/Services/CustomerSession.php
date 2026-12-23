<?php

namespace App\Services;

use App\CredentialChange;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;

/**
 * The session of a logged in customer, which lasts only as long as the login it was opened with.
 */
class CustomerSession
{
    private const LAST_CHANGE = 'credential_change_id';

    public function __construct(private readonly Session $session)
    {
    }

    /**
     * @param int $lastChange CredentialChange::latestId() from before Sonar checked the password. Read any later, it
     *                        could include a change that made that password obsolete.
     */
    public function start(object $user, int $lastChange): void
    {
        $this->session->regenerate(true);
        $this->session->put('authenticated', true);
        $this->session->put('user', $user);
        $this->session->put(self::LAST_CHANGE, $lastChange);
    }

    public function isOpen(): bool
    {
        return $this->session->get('authenticated') === true;
    }

    /**
     * Whether the contact still has the login this session was opened with.
     *
     * @throws ApiException when Sonar cannot say, which includes a contact that no longer exists: the framework
     *                      reports every failed request the same way.
     */
    public function isCurrent(): bool
    {
        $user = $this->session->get('user');
        $lastChange = $this->session->get(self::LAST_CHANGE);

        if (! is_object($user) || ! is_int($lastChange)) {
            return false;
        }

        if (CredentialChange::happenedSince($lastChange, $user->contact_id)) {
            return false;
        }

        $contact = (new ContactService())->fetch($user->account_id, $user->contact_id);

        if (($contact->username ?? null) === null || $contact->username !== ($user->username ?? null)) {
            return false;
        }

        $emailAddress = $contact->email_address ?? null;

        if ($emailAddress === ($user->email_address ?? null)) {
            return true;
        }

        if ($emailAddress === null || $this->normalize($emailAddress) !== Cache::get($this->expectedEmailKey())) {
            return false;
        }

        $this->updateEmailAddress($emailAddress);

        return true;
    }

    /**
     * Announce that this browser is changing the contact's email address.
     *
     * Kept outside the session, because requests of one browser can overlap: one that started before the change does
     * not see what the session says now, and overwrites it when it finishes later.
     */
    public function expectEmailAddress(?string $emailAddress): void
    {
        Cache::put(
            $this->expectedEmailKey(),
            $this->normalize((string) $emailAddress),
            now()->addMinutes((int) config('session.lifetime'))
        );
    }

    public function updateEmailAddress(?string $emailAddress): void
    {
        $this->expectEmailAddress($emailAddress);

        $user = clone $this->session->get('user');
        $user->email_address = $emailAddress;
        $this->session->put('user', $user);
    }

    public function end(): void
    {
        $this->session->invalidate();
        // RedirectIfAuthenticated goes on to show a form in this same request.
        $this->session->regenerateToken();
    }

    private function expectedEmailKey(): string
    {
        return 'customer_session_email.'.hash('sha256', $this->session->getId());
    }

    /** Sonar may store an address differently from how it was typed. */
    private function normalize(string $emailAddress): string
    {
        return strtolower(trim($emailAddress));
    }
}
