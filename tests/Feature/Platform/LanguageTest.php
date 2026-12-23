<?php

use App\Services\LanguageService;
use App\UsernameLanguage;
use Tests\Support\SonarApi;

describe('POST /language', function () {
    it('remembers the language of a guest in a cookie only', function () {
        $this->postJson('/language', ['language' => 'es'])
            ->assertOk()
            ->assertExactJson(['success' => true])
            ->assertCookie('language', 'es')
            ->assertCookieNotExpired('language');

        expect(UsernameLanguage::count())->toBe(0);
    });

    it('also stores the language against the username of a logged in customer', function () {
        $this->withSession(customerSession())
            ->postJson('/language', ['language' => 'fr'])
            ->assertOk()
            ->assertCookie('language', 'fr');

        expect(UsernameLanguage::sole())
            ->username->toBe(SonarApi::USERNAME)
            ->language->toBe('fr');
    });

    it('updates the stored language instead of adding a second one', function () {
        UsernameLanguage::create(['username' => SonarApi::USERNAME, 'language' => 'fr']);
        UsernameLanguage::create(['username' => 'someone.else', 'language' => 'fr']);

        $this->withSession(customerSession())->postJson('/language', ['language' => 'es'])->assertOk();

        expect(UsernameLanguage::count())->toBe(2)
            ->and(UsernameLanguage::where('username', SonarApi::USERNAME)->sole()->language)->toBe('es')
            ->and(UsernameLanguage::where('username', 'someone.else')->sole()->language)->toBe('fr');
    });

    it('accepts every language that has a translation', function (string $language) {
        $this->postJson('/language', ['language' => $language])->assertOk()->assertCookie('language', $language);
    })->with(['en', 'es', 'fr']);

    it('rejects anything that is not a translated language', function (array $payload) {
        $this->withSession(customerSession())
            ->postJson('/language', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('language')
            ->assertCookieMissing('language');

        expect(UsernameLanguage::count())->toBe(0);
    })->with([
        'nothing' => [[]],
        'an empty value' => [['language' => '']],
        'a language without a translation' => [['language' => 'de']],
        'a language in upper case' => [['language' => 'EN']],
        'a path' => [['language' => '../../etc']],
        'a list' => [['language' => ['en']]],
    ]);

    it('sends a browser form post with an invalid language back with an error', function () {
        $this->from('/')
            ->post('/language', ['language' => 'de'])
            ->assertRedirect('/')
            ->assertSessionHasErrors('language');
    });

    it('only answers POST', function () {
        $this->get('/language')->assertStatus(405);
    });

    it('keeps the choice for a year', function () {
        $cookie = $this->postJson('/language', ['language' => 'es'])->getCookie('language', false);

        expect($cookie->getExpiresTime() - time())->toBeGreaterThan(364 * 86400)->toBeLessThan(367 * 86400);
    });
});

describe('language of a page', function () {
    it('uses the portal locale for a guest without a cookie', function () {
        $this->get('/')
            ->assertOk()
            ->assertViewHas('language', 'en')
            ->assertSee('<input type="hidden" name="language" value="en">', false)
            ->assertSee(trans('root.username', [], 'en'));
    });

    it('uses the configured portal locale when it is not English', function () {
        app()->setLocale('es');

        $this->get('/')->assertOk()->assertViewHas('language', 'es')->assertSee(trans('root.password', [], 'es'));
    });

    it('uses the language cookie of a guest', function () {
        $this->withCookie('language', 'fr')
            ->get('/')
            ->assertOk()
            ->assertViewHas('language', 'fr')
            ->assertSee('<input type="hidden" name="language" value="fr">', false)
            ->assertSee(trans('actions.login', [], 'fr'));
    });

    it('ignores a language cookie the portal did not issue', function () {
        $this->withUnencryptedCookie('language', 'fr')
            ->get('/')
            ->assertOk()
            ->assertViewHas('language', 'en');
    });

    it('ignores a language cookie the portal has no translation for', function (string $cookie) {
        $this->withCookie('language', $cookie)
            ->get('/')
            ->assertOk()
            ->assertViewHas('language', 'en')
            ->assertSee(trans('root.username', [], 'en'));
    })->with([
        'a language without a translation' => 'de',
        'a language in upper case' => 'EN',
        'a path to a translation' => '../lang/es',
    ]);

    it('shows a page after the language was changed in the new language', function () {
        $cookie = $this->postJson('/language', ['language' => 'es'])->getCookie('language');

        $this->withCookie('language', $cookie->getValue())
            ->get('/')
            ->assertViewHas('language', 'es');
    });

    it('prefers the language stored for the customer over the cookie', function () {
        UsernameLanguage::create(['username' => SonarApi::USERNAME, 'language' => 'es']);

        $this->withSession(customerSession())
            ->withCookie('language', 'fr')
            ->get('/portal/billing')
            ->assertOk()
            ->assertViewHas('language', 'es');
    });

    it('uses the cookie for a customer who never stored a language', function () {
        UsernameLanguage::create(['username' => 'someone.else', 'language' => 'es']);

        $this->withSession(customerSession())
            ->withCookie('language', 'fr')
            ->get('/portal/billing')
            ->assertOk()
            ->assertViewHas('language', 'fr');
    });

    it('ignores a stored language that has no translation any more', function () {
        UsernameLanguage::create(['username' => SonarApi::USERNAME, 'language' => 'de']);

        $this->withSession(customerSession())
            ->get('/portal/billing')
            ->assertOk()
            ->assertViewHas('language', 'en');
    });
});

describe('LanguageService', function () {
    it('is shared for the whole request', function () {
        expect(app(LanguageService::class))->toBe(app(LanguageService::class));
    });

    it('answers with the portal locale when there is no request and no customer', function () {
        app()->setLocale('fr');

        expect(app(LanguageService::class)->getUserLanguage())->toBe('fr');
    });

    it('answers with the stored language of the logged in customer', function () {
        UsernameLanguage::create(['username' => SonarApi::USERNAME, 'language' => 'es']);
        session(customerSession());

        expect(app(LanguageService::class)->getUserLanguage())->toBe('es');
    });
});

describe('the language a page declares', function () {
    it('is the language of the customer', function () {
        $this->withSession(customerSession())
            ->withCookie('language', 'fr')
            ->get('/portal/billing')
            ->assertOk()
            ->assertSee('<html lang="fr">', false);
    });

    it('is the portal language on the settings page', function () {
        app()->setLocale('es');

        $this->get('/settings')->assertOk()->assertSee('<html lang="es">', false);
    });
});
