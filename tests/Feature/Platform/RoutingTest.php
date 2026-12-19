<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\Language;
use App\Http\Middleware\PortalAuth;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Session\Middleware\StartSession;
use Spatie\Csp\AddCspHeaders;

/** The portal's own routes: everything registered from routes/web.php. */
function platformPortalRoutes(): Illuminate\Support\Collection
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => str_starts_with($route->getActionName(), 'App\\Http\\Controllers\\'))
        ->values();
}

/** The middleware classes a route runs through, with groups and aliases expanded. */
function platformMiddlewareOf(RoutingRoute $route): array
{
    return array_map(fn ($middleware) => explode(':', $middleware)[0], Route::resolveMiddleware($route->gatherMiddleware()));
}

it('finds the portal routes', function () {
    expect(platformPortalRoutes()->count())->toBeGreaterThan(40);
});

it('runs every request through the trusted proxy and security header middleware', function () {
    $kernel = app(Kernel::class);

    expect($kernel->hasMiddleware(TrustProxies::class))->toBeTrue()
        ->and($kernel->hasMiddleware(AddSecurityHeaders::class))->toBeTrue();
});

it('gives every portal route a session, CSRF protection and the content security policy', function () {
    foreach (platformPortalRoutes() as $route) {
        expect(platformMiddlewareOf($route))
            ->toContain(StartSession::class, VerifyCsrfToken::class, AddCspHeaders::class);
    }
});

it('exempts no URL from CSRF protection', function () {
    expect((fn () => $this->except)->call(app(VerifyCsrfToken::class)))->toBe([]);
});

it('requires a customer login for every route under /portal', function () {
    $portal = platformPortalRoutes()->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'portal'));

    expect($portal->count())->toBeGreaterThan(20);

    foreach ($portal as $route) {
        expect(platformMiddlewareOf($route))->toContain(PortalAuth::class);
    }
});

it('leaves only the login, registration, reset, language, logout and settings routes open', function () {
    $open = platformPortalRoutes()
        ->reject(fn (RoutingRoute $route) => in_array(PortalAuth::class, platformMiddlewareOf($route)))
        ->map(fn (RoutingRoute $route) => implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri())
        ->sort()
        ->values()
        ->all();

    expect($open)->toBe([
        'GET /',
        'GET create/{token}',
        'GET register',
        'GET reset',
        'GET reset/{token}',
        'GET settings',
        'GET settings/subdivisions/{country}',
        'POST /',
        'POST create/{token}',
        'POST language',
        'POST logout',
        'POST register',
        'POST reset',
        'POST reset/{token}',
        'POST settings',
        'POST settings/auth',
    ]);
});

it('sends logged in customers away from the login, registration and reset pages', function () {
    $guestOnly = platformPortalRoutes()
        ->filter(fn (RoutingRoute $route) => in_array(RedirectIfAuthenticated::class, platformMiddlewareOf($route)))
        ->map(fn (RoutingRoute $route) => $route->uri())
        ->unique()
        ->sort()
        ->values()
        ->all();

    expect($guestOnly)->toBe(['/', 'create/{token}', 'register', 'reset', 'reset/{token}']);
});

it('resolves the visitor language on every customer facing route, but not on the settings routes', function () {
    foreach (platformPortalRoutes() as $route) {
        $isSettings = str_starts_with($route->uri(), 'settings');

        expect(in_array(Language::class, platformMiddlewareOf($route)))->toBe(! $isSettings, $route->uri());
    }
});

it('has no API routes', function () {
    $api = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'api'));

    expect($api)->toBeEmpty();
});

describe('api rate limit', function () {
    it('allows sixty requests a minute per client address', function () {
        $request = Request::create('/api/anything', 'GET', [], [], [], ['REMOTE_ADDR' => '198.51.100.7']);

        $limit = RateLimiter::limiter('api')($request);

        expect($limit->maxAttempts)->toBe(60)
            ->and($limit->decaySeconds)->toBe(60)
            ->and($limit->key)->toBe('198.51.100.7');
    });

    it('counts per user instead once a user is resolved', function () {
        $request = Request::create('/api/anything', 'GET', [], [], [], ['REMOTE_ADDR' => '198.51.100.7']);
        $request->setUserResolver(fn () => (object) ['id' => 42]);

        expect(RateLimiter::limiter('api')($request)->key)->toBe(42);
    });
});
