<?php

use App\UsernameLanguage;
use Illuminate\Http\Request;
use Tests\Support\SonarApi;

describe('get_user', function () {
    it('is null for a visitor who is not logged in', function () {
        expect(get_user())->toBeNull();
    });

    it('is the customer stored in the session at login', function () {
        session(customerSession(['contact_name' => 'Grace Example']));

        expect(get_user())
            ->username->toBe(SonarApi::USERNAME)
            ->account_id->toBe(SonarApi::ACCOUNT_ID)
            ->contact_name->toBe('Grace Example');
    });

    it('is the customer after a real login', function () {
        $this->post('/', ['username' => SonarApi::USERNAME, 'password' => SonarApi::PASSWORD, 'language' => 'en']);

        expect(get_user()->username)->toBe(SonarApi::USERNAME);
    });
});

describe('getAvailableLanguages', function () {
    it('lists exactly the translated languages, keyed by their code', function () {
        expect(array_keys(getAvailableLanguages()))->toBe(['en', 'es', 'fr']);
    });

    it('names the languages in English by default', function () {
        expect(getAvailableLanguages())->toBe([
            'en' => trans('languages.en', [], 'en'),
            'es' => trans('languages.es', [], 'en'),
            'fr' => trans('languages.fr', [], 'en'),
        ]);
    });

    it('names the languages in the language asked for', function (string $language) {
        expect(getAvailableLanguages($language))->toBe([
            'en' => trans('languages.en', [], $language),
            'es' => trans('languages.es', [], $language),
            'fr' => trans('languages.fr', [], $language),
        ]);
    })->with(['es', 'fr']);

    it('has a name for every language', function () {
        expect(getAvailableLanguages())->each->not->toStartWith('languages.');
    });
});

describe('utrans', function () {
    it('translates to the portal locale for a visitor with no preference', function () {
        expect(utrans('errors.invalidSettingsKey'))->toBe(trans('errors.invalidSettingsKey', [], 'en'));
    });

    it('translates to the language in the cookie of the request', function () {
        $request = Request::create('/', 'GET', [], ['language' => 'es']);

        expect(utrans('errors.tokenMismatch', [], $request))
            ->toBe(trans('errors.tokenMismatch', [], 'es'))
            ->not->toBe(trans('errors.tokenMismatch', [], 'en'));
    });

    it('translates to the language stored for the logged in customer, whatever the cookie says', function () {
        UsernameLanguage::create(['username' => SonarApi::USERNAME, 'language' => 'fr']);
        session(customerSession());
        $request = Request::create('/', 'GET', [], ['language' => 'es']);

        expect(utrans('errors.tokenMismatch', [], $request))->toBe(trans('errors.tokenMismatch', [], 'fr'));
    });

    it('fills in the placeholders', function () {
        expect(utrans('actions.loginMessage', ['ispName' => 'Example Fiber']))
            ->toBe(trans('actions.loginMessage', ['ispName' => 'Example Fiber'], 'en'))
            ->toContain('Example Fiber');
    });

    it('returns the key when there is no such translation', function () {
        expect(utrans('errors.thereIsNoSuchKey'))->toBe('errors.thereIsNoSuchKey');
    });
});
