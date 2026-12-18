<?php

use App\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Which forwarded headers the portal believes decides the client address the
 * login and settings throttles count against, and the host used in redirects.
 */

beforeEach(function () {
    Route::get('/__platform/client', fn (Request $request) => response()->json([
        'ip' => $request->ip(),
        'host' => $request->getHost(),
        'secure' => $request->isSecure(),
        'port' => $request->getPort(),
        'url' => url('/somewhere'),
    ]));

    $this->platformForwarded = fn (string $remoteAddress) => $this
        ->withServerVariables(['REMOTE_ADDR' => $remoteAddress])
        ->withHeaders([
            'X-Forwarded-For' => '203.0.113.50',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Port' => '8443',
            'X-Forwarded-Host' => 'forwarded.example',
        ])
        ->getJson('/__platform/client');
});

afterEach(function () {
    // Symfony keeps the trusted proxies in static state.
    Request::setTrustedProxies([], -1);
});

it('reports the connecting address when no forwarded headers are sent', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->getJson('/__platform/client')
        ->assertExactJson([
            'ip' => '198.51.100.7',
            'host' => 'localhost',
            'secure' => false,
            'port' => 80,
            'url' => 'http://localhost/somewhere',
        ]);
});

describe('with TRUSTED_PROXIES_ENABLED off (the default)', function () {
    it('is off unless configured', function () {
        expect(config('trustedproxy.enabled'))->toBeFalse();
    });

    it('believes forwarded headers from any address, including the host', function () {
        ($this->platformForwarded)('198.51.100.7')->assertExactJson([
            'ip' => '203.0.113.50',
            'host' => 'forwarded.example',
            'secure' => true,
            'port' => 8443,
            'url' => 'https://forwarded.example:8443/somewhere',
        ]);
    });

    it('ignores the TRUSTED_PROXIES list', function () {
        config(['trustedproxy.proxies' => '10.0.0.1']);

        ($this->platformForwarded)('198.51.100.7')->assertJsonPath('ip', '203.0.113.50');
    });
});

describe('with TRUSTED_PROXIES_ENABLED on', function () {
    beforeEach(fn () => config(['trustedproxy.enabled' => true]));

    it('ignores every forwarded header when no proxy is listed', function () {
        config(['trustedproxy.proxies' => '']);

        ($this->platformForwarded)('198.51.100.7')->assertExactJson([
            'ip' => '198.51.100.7',
            'host' => 'localhost',
            'secure' => false,
            'port' => 80,
            'url' => 'http://localhost/somewhere',
        ]);
    });

    it('believes a listed proxy about the client, but never about the host', function () {
        config(['trustedproxy.proxies' => '198.51.100.7']);

        ($this->platformForwarded)('198.51.100.7')->assertExactJson([
            'ip' => '203.0.113.50',
            'host' => 'localhost',
            'secure' => true,
            'port' => 8443,
            'url' => 'https://localhost:8443/somewhere',
        ]);
    });

    it('ignores forwarded headers from an address that is not a listed proxy', function () {
        config(['trustedproxy.proxies' => '198.51.100.7']);

        ($this->platformForwarded)('198.51.100.99')
            ->assertJsonPath('ip', '198.51.100.99')
            ->assertJsonPath('secure', false)
            ->assertJsonPath('host', 'localhost');
    });

    it('accepts a comma separated list of addresses and ranges', function (string $remoteAddress, string $expectedIp) {
        config(['trustedproxy.proxies' => '198.51.100.7, 10.0.0.0/8 ,192.0.2.44']);

        ($this->platformForwarded)($remoteAddress)->assertJsonPath('ip', $expectedIp);
    })->with([
        'first address' => ['198.51.100.7', '203.0.113.50'],
        'inside the range' => ['10.20.30.40', '203.0.113.50'],
        'last address' => ['192.0.2.44', '203.0.113.50'],
        'outside the range' => ['11.0.0.1', '11.0.0.1'],
        'not listed' => ['192.0.2.45', '192.0.2.45'],
    ]);

    it('trusts whichever address connects when the list is *, still not for the host', function () {
        config(['trustedproxy.proxies' => '*']);

        ($this->platformForwarded)('198.51.100.99')
            ->assertJsonPath('ip', '203.0.113.50')
            ->assertJsonPath('secure', true)
            ->assertJsonPath('host', 'localhost');
    });
});

describe('config/trustedproxy.php', function () {
    beforeEach(function () {
        $this->platformConfigWithEnv = function (array $env): array {
            $names = ['TRUSTED_PROXIES_ENABLED', 'TRUSTED_PROXIES'];
            $before = [];
            foreach ($names as $name) {
                $before[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
                unset($_ENV[$name], $_SERVER[$name]);
                putenv($name);
                if (array_key_exists($name, $env)) {
                    $_ENV[$name] = $_SERVER[$name] = $env[$name];
                    putenv("$name={$env[$name]}");
                }
            }

            try {
                return require config_path('trustedproxy.php');
            } finally {
                foreach ($before as $name => [$envValue, $serverValue, $processValue]) {
                    unset($_ENV[$name], $_SERVER[$name]);
                    putenv($name);
                    if ($envValue !== null) {
                        $_ENV[$name] = $envValue;
                    }
                    if ($serverValue !== null) {
                        $_SERVER[$name] = $serverValue;
                    }
                    if ($processValue !== false) {
                        putenv("$name=$processValue");
                    }
                }
            }
        };
    });

    it('is off with an empty proxy list when .env sets neither variable', function () {
        expect(($this->platformConfigWithEnv)([]))->toBe(['enabled' => false, 'proxies' => '']);
    });

    it('reads TRUSTED_PROXIES_ENABLED as a boolean', function (string $value, bool $enabled) {
        expect(($this->platformConfigWithEnv)(['TRUSTED_PROXIES_ENABLED' => $value])['enabled'])->toBe($enabled);
    })->with([
        ['true', true],
        ['1', true],
        ['on', true],
        ['yes', true],
        ['false', false],
        ['0', false],
        ['off', false],
        ['', false],
        ['enabled', false],
    ]);

    it('passes TRUSTED_PROXIES through unchanged', function () {
        expect(($this->platformConfigWithEnv)(['TRUSTED_PROXIES' => '10.0.0.1,10.0.0.0/8'])['proxies'])
            ->toBe('10.0.0.1,10.0.0.0/8');
    });
});

describe('TrustHosts', function () {
    it('would trust the host of the application URL and its subdomains', function () {
        config(['app.url' => 'https://portal.example.com']);

        [$pattern] = (new TrustHosts(app()))->hosts();

        expect('portal.example.com')->toMatch("/$pattern/")
            ->and('www.portal.example.com')->toMatch("/$pattern/")
            ->and('example.com')->not->toMatch("/$pattern/")
            ->and('portal.example.com.attacker.test')->not->toMatch("/$pattern/")
            ->and('attacker-portal.example.com')->not->toMatch("/$pattern/");
    });

    it('rejects a request for a host other than the application URL', function () {
        config(['app.url' => 'https://portal.example.com']);

        $this->get('http://attacker.test/')->assertStatus(400);
    })->skip('Known gap: TrustHosts is commented out in App\Http\Kernel, so the portal answers for any Host header.');
});
