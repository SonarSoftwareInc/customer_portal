<?php

namespace Tests\Support;

use GuzzleHttp\Client;
use RuntimeException;

/**
 * The fake Sonar API (e2e/stub/server.mjs), for tests of code that calls Sonar.
 *
 * The portal reaches Sonar through sonarsoftwareinc/customer_portal_framework,
 * which builds its own HTTP client, so there is nothing to mock inside PHP.
 * Instead SONAR_URL (see phpunit.xml) points at this fake, which is started before
 * the first Feature test and stopped when the test run ends.
 *
 * Out of the box it answers with the data in e2e/stub/fixtures.mjs for account
 * ACCOUNT_ID. A test changes what one endpoint returns with respondWith() or
 * failWith(); every change is undone before the next test.
 */
class SonarApi
{
    /** The account, contact and login the fake API knows. See e2e/stub/fixtures.mjs. */
    public const ACCOUNT_ID = 1001;

    public const CONTACT_ID = 2001;

    public const USERNAME = 'e2e.customer';

    public const PASSWORD = 'correct-horse-battery';

    private static ?self $instance = null;

    /** @var resource|null */
    private static $process = null;

    private Client $http;

    private function __construct(private readonly string $url)
    {
        $this->http = new Client(['base_uri' => $url, 'http_errors' => false, 'timeout' => 5]);
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self(rtrim((string) getenv('SONAR_URL'), '/'));
            self::$instance->start();
        }

        return self::$instance;
    }

    /** Undo every respondWith() and failWith(), and forget recorded requests. Runs before every Feature test. */
    public function reset(): void
    {
        $this->http->post('/__stub/reset');
    }

    /** Make an endpoint return $data until the end of the test. A list is served as a single page. */
    public function respondWith(string $method, string $path, mixed $data): self
    {
        $this->http->post('/__stub/override', ['json' => ['method' => $method, 'path' => $path, 'body' => $data]]);

        return $this;
    }

    /** Make an endpoint fail with a Sonar-style error until the end of the test. */
    public function failWith(string $method, string $path, int $status = 500, string $message = 'Error forced by a test.'): self
    {
        $this->http->post('/__stub/override', [
            'json' => ['method' => $method, 'path' => $path, 'status' => $status, 'body' => $message],
        ]);

        return $this;
    }

    /** Let an endpoint receive requests while the portal gets a proxy's page instead of Sonar's answer. */
    public function loseAnswersFrom(string $method, string $path, int $status = 504): self
    {
        $this->http->post('/__stub/override', ['json' => ['method' => $method, 'path' => $path, 'status' => $status, 'lost' => true]]);

        return $this;
    }

    /**
     * Every request the portal has sent to Sonar in this test, oldest first.
     *
     * @return list<array{method: string, path: string, query: array<string, string>, body: mixed}>
     */
    public function requests(): array
    {
        return json_decode((string) $this->http->get('/__stub/requests')->getBody(), true);
    }

    /**
     * The requests sent to one endpoint in this test.
     *
     * @return list<array{method: string, path: string, query: array<string, string>, body: mixed}>
     */
    public function requestsTo(string $method, string $path): array
    {
        return array_values(array_filter(
            $this->requests(),
            fn (array $request) => $request['method'] === strtoupper($method) && $request['path'] === $path
        ));
    }

    /**
     * requests() without the contact lookups, which every page of a logged in customer starts with to check that
     * their session is still good.
     *
     * @return list<array{method: string, path: string, query: array<string, string>, body: mixed}>
     */
    public function requestsBeyondContact(): array
    {
        return array_values(array_filter(
            $this->requests(),
            fn (array $request) => $request['method'] !== 'GET' || ! preg_match('#^/accounts/\d+/contacts/\d+$#', $request['path'])
        ));
    }

    private function isRunning(): bool
    {
        try {
            return $this->http->get('/__stub/health', ['timeout' => 1])->getStatusCode() === 200;
        } catch (\Throwable) {
            return false;
        }
    }

    private function start(): void
    {
        if ($this->isRunning()) {
            return;
        }

        $root = dirname(__DIR__, 2);
        $log = $root.'/.phpunit.cache/fake-sonar-api.log';
        @mkdir(dirname($log), 0777, true);

        self::$process = proc_open(
            ['node', $root.'/e2e/stub/server.mjs'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']],
            $pipes,
            $root,
            [
                'PATH' => (string) getenv('PATH'),
                'E2E_STUB_PORT' => (string) parse_url($this->url, PHP_URL_PORT),
                'API_USERNAME' => (string) getenv('API_USERNAME'),
                'API_PASSWORD' => (string) getenv('API_PASSWORD'),
            ]
        );

        register_shutdown_function(static function (): void {
            if (is_resource(self::$process)) {
                proc_terminate(self::$process);
            }
        });

        for ($attempt = 0; $attempt < 100; $attempt++) {
            if ($this->isRunning()) {
                return;
            }
            usleep(50_000);
        }

        throw new RuntimeException(
            "The fake Sonar API did not start at {$this->url}. It needs Node 20 or newer on the PATH; see $log."
        );
    }
}
