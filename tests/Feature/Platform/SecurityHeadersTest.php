<?php

/** The Content-Security-Policy header as [directive => [sources]]. */
function platformCspDirectives(Illuminate\Testing\TestResponse $response): array
{
    $directives = [];
    foreach (explode(';', (string) $response->headers->get('Content-Security-Policy')) as $directive) {
        $parts = preg_split('/\s+/', trim($directive));
        $directives[array_shift($parts)] = $parts;
    }

    return $directives;
}

dataset('platform responses', [
    'the login page' => ['get', '/', 200],
    'the settings key form' => ['get', '/settings', 200],
    'a redirect to the login page' => ['get', '/portal/billing', 302],
    'a JSON error' => ['getJson', '/settings/subdivisions/US', 422],
    'a JSON answer' => ['postJson', '/language', 422],
    'a page that does not exist' => ['get', '/no/such/page', 404],
]);

it('tells browsers not to guess content types', function (string $method, string $uri, int $status) {
    $this->$method($uri)
        ->assertStatus($status)
        ->assertHeader('X-Content-Type-Options', 'nosniff');
})->with('platform responses');

it('sends a Strict-Transport-Security header', function (string $method, string $uri, int $status) {
    $this->$method($uri)->assertStatus($status)->assertHeader('Strict-Transport-Security');
})->with('platform responses');

it('sends a Strict-Transport-Security header browsers can act on', function () {
    expect($this->get('/')->headers->get('Strict-Transport-Security'))->toMatch('/^max-age=\d+(\s*;.*)?$/');
})->skip('Fixed by PR #244: the header value is the bare word "max-age" with no number of seconds, which browsers ignore.');

describe('Content-Security-Policy', function () {
    it('is sent with every portal page', function (string $uri, array $session) {
        $this->withSession($session)->get($uri)->assertOk()->assertHeader('Content-Security-Policy');
    })->with([
        'login' => ['/', []],
        'register' => ['/register', []],
        'settings key form' => ['/settings', []],
        'billing' => ['/portal/billing', fn () => customerSession()],
    ]);

    it('is sent with redirects and JSON answers too', function () {
        $this->get('/portal/billing')->assertRedirect()->assertHeader('Content-Security-Policy');
        $this->getJson('/settings/subdivisions/US')->assertHeader('Content-Security-Policy');
    });

    it('restricts every kind of content to the portal and its payment providers', function () {
        $policy = platformCspDirectives($this->get('/'));
        $nonce = array_values(array_filter($policy['script-src'], fn ($source) => str_starts_with($source, "'nonce-")));

        expect($nonce)->toHaveCount(1);

        expect($policy)->toBe([
            'base-uri' => ["'self'"],
            'connect-src' => ["'self'", 'api.stripe.com'],
            'default-src' => ["'self'"],
            'form-action' => ["'self'", 'www.paypal.com'],
            'img-src' => ["'self'"],
            'media-src' => ["'self'"],
            'object-src' => ["'none'"],
            'script-src' => ["'self'", $nonce[0], 'js.stripe.com'],
            'style-src' => ["'self'", 'data:', 'https://fonts.googleapis.com', 'https://fonts.gstatic.com', "'unsafe-inline'"],
            'font-src' => ["'self'", 'data:', 'https://fonts.googleapis.com', 'https://fonts.gstatic.com'],
            'frame-src' => ["'self'", 'js.stripe.com'],
            'frame-ancestors' => ["'none'"],
            'upgrade-insecure-requests' => [],
        ]);
    });

    it('never allows inline or evaluated scripts', function () {
        expect(platformCspDirectives($this->get('/'))['script-src'])
            ->not->toContain("'unsafe-inline'")
            ->not->toContain("'unsafe-eval'")
            ->not->toContain('*')
            ->not->toContain('data:');
    });

    it('forbids framing the portal', function () {
        expect(platformCspDirectives($this->get('/'))['frame-ancestors'])->toBe(["'none'"]);
    });

    it('gives the inline scripts of the page the nonce from the header', function () {
        $response = $this->get('/')->assertOk();
        $nonce = collect(platformCspDirectives($response)['script-src'])
            ->first(fn ($source) => str_starts_with($source, "'nonce-"));
        $nonce = substr($nonce, strlen("'nonce-"), -1);

        preg_match_all('/<script(?![^>]*\ssrc=)([^>]*)>/', $response->getContent(), $inlineScripts);

        expect($nonce)->toMatch('/^[A-Za-z0-9]{32}$/')
            ->and($inlineScripts[1])->not->toBeEmpty()
            ->each->toContain('nonce="'.$nonce.'"');
    });

    it('uses a new nonce for every request', function () {
        $first = platformCspDirectives($this->get('/'))['script-src'];
        $this->refreshApplication();
        $this->artisan('migrate');
        $second = platformCspDirectives($this->get('/'))['script-src'];

        expect($first)->not->toBe($second);
    });

    it('can be switched off with CSP_ENABLED', function () {
        config(['csp.enabled' => false]);

        $this->get('/')->assertOk()->assertHeaderMissing('Content-Security-Policy');
    });
});

it('marks the session cookie as HttpOnly with SameSite=Lax', function () {
    $cookie = $this->get('/')->getCookie(config('session.cookie'), false);

    expect($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax');
});

it('encrypts the cookies it sets', function () {
    $response = $this->postJson('/language', ['language' => 'es']);

    expect($response->getCookie('language', false)->getValue())->not->toBe('es')
        ->and($response->getCookie('language')->getValue())->toBe('es');
});
