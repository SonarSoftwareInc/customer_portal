<?php

/*
 * Helpers shared by the tests in tests/Feature/Auth. Each test file requires
 * this file itself, so that a single file can still be run on its own.
 */

use App\Http\Requests\LookupEmailRequest;
use Symfony\Component\Mime\Email;
use Tests\Support\SonarApi;

if (! class_exists(AuthLookupEmailRequestWithoutDns::class)) {
    /**
     * LookupEmailRequest without the DNS lookup of its email rule, which needs
     * a network the test run does not have (and must not depend on).
     */
    class AuthLookupEmailRequestWithoutDns extends LookupEmailRequest
    {
        public function rules(): array
        {
            return ['email' => 'required|email:rfc'];
        }
    }
}

if (! function_exists('authPortalSettings')) {
    /**
     * Configure the portal the way an installed one is: a settings row, copied into config().
     */
    function authPortalSettings(array $attributes = []): void
    {
        systemSetting(array_merge([
            'isp_name' => 'Example ISP',
            'url' => 'https://portal.isp.example',
            'mail_from_address' => 'portal@isp.example',
            'mail_from_name' => 'Example ISP Support',
        ], $attributes));

        refreshApplicationConfig();
    }

    /**
     * Let POST /register through without the DNS check on the email address.
     */
    function authSkipEmailDnsCheck(): void
    {
        app()->bind(LookupEmailRequest::class, AuthLookupEmailRequestWithoutDns::class);
    }

    /**
     * What Sonar answers to POST /customer_portal/email_lookup for a known contact.
     */
    function authEmailLookupResult(array $overrides = []): array
    {
        return array_merge([
            'account_id' => SonarApi::ACCOUNT_ID,
            'contact_id' => SonarApi::CONTACT_ID,
            'email_address' => 'ada@example.com',
            'username' => SonarApi::USERNAME,
        ], $overrides);
    }

    /**
     * The path of the contact the fake Sonar API knows.
     */
    function authContactPath(): string
    {
        return '/accounts/'.SonarApi::ACCOUNT_ID.'/contacts/'.SonarApi::CONTACT_ID;
    }

    /**
     * Change what Sonar says about the contact the fake Sonar API knows.
     */
    function authContactInSonar(array $overrides): void
    {
        sonar()->respondWith('GET', authContactPath(), array_merge([
            'id' => SonarApi::CONTACT_ID,
            'name' => 'Ada Example',
            'role' => 'Account holder',
            'email_address' => 'ada@example.com',
            'username' => SonarApi::USERNAME,
            'phone_numbers' => [],
        ], $overrides));
    }

    /**
     * The error messages the last response flashed to the session.
     *
     * @return list<string>
     */
    function authFlashedErrors(): array
    {
        return session('errors')?->all() ?? [];
    }

    /**
     * Every email the portal has sent in this test.
     *
     * @return list<Email>
     */
    function authSentEmails(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()
            ->map(fn ($sent) => $sent->getOriginalMessage())
            ->all();
    }
}

if (! function_exists('authBillingUrl')) {
    /**
     * Where a customer lands after logging in: the billing page.
     */
    function authBillingUrl(): string
    {
        return action([App\Http\Controllers\BillingController::class, 'index']);
    }
}
