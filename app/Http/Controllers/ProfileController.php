<?php

namespace App\Http\Controllers;

use App\CredentialChange;
use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\PasswordPolicy;
use App\SystemSetting;
use App\Services\ContactService;
use App\Services\CustomerSession;
use App\Traits\Throttles;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\Factory;
use Illuminate\View\View;
use SonarSoftware\CustomerPortalFramework\Controllers\AccountAuthenticationController;
use SonarSoftware\CustomerPortalFramework\Controllers\ContactController;
use SonarSoftware\CustomerPortalFramework\Exceptions\AuthenticationException;
use SonarSoftware\CustomerPortalFramework\Models\PhoneNumber;
use SonarSoftware\CustomerPortalFramework\Models\Contact;

class ProfileController extends Controller
{
    use Throttles;

    private $passwordPolicy;
    private ContactService $contactService;

    public function __construct()
    {
        $this->passwordPolicy = new PasswordPolicy();
        $this->contactService = new ContactService();
    }

    public function show(): Factory|View
    {
        $contact = $this->getContact();
        //Format the phone numbers into something usable by the form
        $phoneNumbers = [
            PhoneNumber::WORK => null,
            PhoneNumber::MOBILE => null,
            PhoneNumber::HOME => null,
            PhoneNumber::FAX => null,
        ];

        foreach ($contact->getPhoneNumbers() as $phoneNumber) {
            if ($phoneNumber != null) {
                $phoneNumbers[$phoneNumber->getType()] = $phoneNumber->getNumber();
            }
        }
        $country = SystemSetting::first()->country ?? config('customer_portal.country');

        return view('pages.profile.show', compact('contact', 'phoneNumbers', 'country'));
    }

    /**
     * Update the profile based on the form submission
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $contact = $this->getContact();
        //Checked before the setters run: the cache can hand back the same Contact instance on the next request
        $emailChanged = strtolower(trim((string) $contact->getEmailAddress()))
            !== strtolower(trim((string) $request->input('email_address')));

        //The email address receives password resets, so changing it needs the current password
        if ($emailChanged && ($error = $this->checkCurrentPassword($request->input('current_password'))) !== null) {
            return redirect()
                ->back()
                ->withInput($request->except('current_password'))
                ->withErrors(['current_password' => $error]);
        }

        $contact->setName($request->input('name'));

        try {
            $contact->setEmailAddress($request->input('email_address'));

            $work = $contact->getPhoneNumber(PhoneNumber::WORK);
            $work->setNumber(preg_replace('/[^0-9]/', '', $request->input('work_phone')));
            $contact->setPhoneNumber($work);

            $mobile = $contact->getPhoneNumber(PhoneNumber::MOBILE);
            $mobile->setNumber(preg_replace('/[^0-9]/', '', $request->input('mobile_phone')));
            $contact->setPhoneNumber($mobile);

            $home = $contact->getPhoneNumber(PhoneNumber::HOME);
            $home->setNumber(preg_replace('/[^0-9]/', '', $request->input('home_phone')));
            $contact->setPhoneNumber($home);

            $fax = $contact->getPhoneNumber(PhoneNumber::FAX);
            $fax->setNumber(preg_replace('/[^0-9]/', '', $request->input('fax')));
            $contact->setPhoneNumber($fax);
        } catch (Exception $e) {
            return redirect()
                ->back()
                ->withInput($request->except('current_password'))
                ->withErrors($e->getMessage());
        }

        $session = new CustomerSession($request->session());
        // Before Sonar has the new address: other requests of this browser may see it there before this one is done.
        $session->expectEmailAddress($contact->getEmailAddress());

        $contactController = new ContactController();
        try {
            $updated = $contactController->updateContact($contact);
        } catch (Exception $e) {
            $session->expectEmailAddress(get_user()->email_address ?? null);
            Log::error($e);
            return redirect()
                ->back()
                ->withInput($request->except('current_password'))
                ->withErrors($this->convertErrorMessage($e->getMessage()));
        }

        $this->clearProfileCache();

        // Sonar may store the address differently from how it was typed.
        $session->updateEmailAddress($updated->email_address ?? $contact->getEmailAddress());

        return redirect()
            ->action([\App\Http\Controllers\ProfileController::class, 'show'])
            ->with('success', utrans('profile.profileUpdated'));
    }

    /**
     * Update the user password
     */
    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        //Validate that the current password is correct before allowing an update
        if (($error = $this->checkCurrentPassword($request->input('current_password'))) !== null) {
            return redirect()->back()->withErrors($error);
        }

        if (!$this->passwordPolicy->isPasswordValid($request->input('new_password'))) {
            return redirect()->back()->withErrors(utrans("errors.passwordIsTooWeak"));
        }

        $contact = $this->getContact();
        $contactController = new ContactController();
        try {
            $contactController->updateContactPassword($contact, $request->input('new_password'));
        } catch (Exception $e) {
            if (CredentialChange::recordUnlessRefused(get_user()->contact_id, $e)) {
                Log::error($e);
                $message = utrans('errors.unexpectedError', [], $request);
                (new CustomerSession($request->session()))->end();

                return redirect()
                    ->action([\App\Http\Controllers\AuthenticationController::class, 'index'])
                    ->withErrors($message);
            }

            return redirect()->back()->withErrors($e->getMessage());
        }

        CredentialChange::recordOrDefer(get_user()->contact_id);

        // Translated first: ending the session forgets which language the customer chose.
        $message = utrans('register.passwordReset', [], $request);
        (new CustomerSession($request->session()))->end();

        return redirect()
            ->action([\App\Http\Controllers\AuthenticationController::class, 'index'])
            ->with('success', $message);
    }

    /**
     * Check the password against the logged in user's Sonar login.
     *
     * Returns null when it is correct, otherwise the error to show. Failed checks are counted per login, the same
     * way failed logins are, and after six of them the password is refused for two minutes without asking Sonar.
     */
    private function checkCurrentPassword(?string $password): ?string
    {
        $throttleKey = hash('sha256', get_user()->username);

        if ($this->getThrottleValue('current_password', $throttleKey) > 5) {
            return utrans('errors.tooManyFailedAuthenticationAttempts');
        }

        if ($password === null || $password === '') {
            return utrans('errors.currentPasswordInvalid');
        }

        $accountAuthenticationController = new AccountAuthenticationController();
        try {
            $accountAuthenticationController->authenticateUser(get_user()->username, $password);
        } catch (AuthenticationException $e) {
            $this->incrementThrottleValue('current_password', $throttleKey);

            return utrans('errors.currentPasswordInvalid');
        } catch (Exception $e) {
            return utrans('errors.currentPasswordInvalid');
        }

        $this->resetThrottleValue('current_password', $throttleKey);

        return null;
    }

    /**
     * Clear the profile cache.
     */
    private function clearProfileCache(): void
    {
        Cache::tags('profile.details')->forget(get_user()->contact_id);
    }

    private function getContact(): Contact
    {
        return $this->contactService->getContact();
    }

    private function convertErrorMessage(string $message)
    {
        //Trying to save a phone number type that doesn't exist in Sonar will result in this message. The caching above
        //in getContact() compounds the problem sending old phone number types after they've been edited.
        if (strpos($message, 'The Phone Number Type is invalid: ') === 0) {
            return utrans("errors.phoneNumberNotValid");
        }

        return utrans("errors.failedToUpdateProfile");
    }
}
