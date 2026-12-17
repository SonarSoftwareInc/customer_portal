<?php

namespace Tests\Feature\Payments\Support;

use PayPal\Core\PayPalConfigManager;
use ReflectionProperty;
use RuntimeException;

/**
 * A fake PayPal REST API on the loopback interface, for tests of code that
 * calls the PayPal SDK.
 *
 * The portal builds its own PayPal ApiContext and the SDK talks to PayPal with
 * curl, so there is nothing to mock inside PHP. The SDK does read its endpoint
 * from a process-wide configuration, though: install() points that at a PHP
 * built-in web server running fake_paypal_router.php, and uninstall() undoes it.
 * No request ever leaves the machine.
 *
 * Out of the box the fake only hands out an OAuth token. Every other endpoint
 * answers 404 until a test calls respondWith().
 */
final class FakePayPal
{
    /** @var resource|null */
    private static $process = null;

    private static ?string $url = null;

    private static ?string $directory = null;

    /** Start the fake if needed, forget what earlier tests did, and make the PayPal SDK use it. */
    public static function install(): self
    {
        self::start();

        file_put_contents(self::$directory.'/requests.jsonl', '');
        file_put_contents(self::$directory.'/responses.json', '{}');

        self::forgetSdkConfiguration();
        PayPalConfigManager::getInstance()->addConfigs(['service.EndPoint' => self::$url]);

        return (new self())->respondWith('POST', '/v1/oauth2/token', [
            'access_token' => 'fake-paypal-access-token',
            'token_type' => 'Bearer',
            'app_id' => 'APP-FAKE',
            'expires_in' => 3600,
        ]);
    }

    /** Make the PayPal SDK forget the fake, so tests that follow get the SDK's own defaults. */
    public static function uninstall(): void
    {
        self::forgetSdkConfiguration();
    }

    /** Make an endpoint (a path such as /v1/payments/payment) answer with $body until the end of the test. */
    public function respondWith(string $method, string $path, array $body, int $status = 200): self
    {
        $file = self::$directory.'/responses.json';
        $responses = json_decode((string) file_get_contents($file), true) ?: [];
        $responses[strtoupper($method).' '.$path] = ['status' => $status, 'body' => $body];
        file_put_contents($file, json_encode($responses), LOCK_EX);

        return $this;
    }

    /** Make an endpoint fail the way PayPal reports errors. */
    public function failWith(string $method, string $path, int $status = 400, string $name = 'VALIDATION_ERROR'): self
    {
        return $this->respondWith($method, $path, ['name' => $name, 'message' => 'Error forced by a test.'], $status);
    }

    /**
     * Every request the PayPal SDK has sent in this test, oldest first.
     *
     * @return list<array{method: string, path: string, authorization: ?string, body: mixed}>
     */
    public function requests(): array
    {
        $lines = file(self::$directory.'/requests.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        return array_map(fn (string $line) => json_decode($line, true), $lines);
    }

    /**
     * The requests sent to one endpoint in this test.
     *
     * @return list<array{method: string, path: string, authorization: ?string, body: mixed}>
     */
    public function requestsTo(string $method, string $path): array
    {
        return array_values(array_filter(
            $this->requests(),
            fn (array $request) => $request['method'] === strtoupper($method) && $request['path'] === $path
        ));
    }

    /** The SDK keeps its configuration in a singleton with no way to remove a key, so drop the singleton. */
    private static function forgetSdkConfiguration(): void
    {
        (new ReflectionProperty(PayPalConfigManager::class, 'instance'))->setValue(null, null);
    }

    private static function start(): void
    {
        if (self::$process !== null) {
            return;
        }

        // Ask the kernel for a free loopback port, so runs in other checkouts cannot collide.
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($probe, false);
        fclose($probe);

        self::$url = 'http://'.$address;
        self::$directory = sys_get_temp_dir().'/payments-fake-paypal-'.getmypid();
        @mkdir(self::$directory, 0700, true);

        self::$process = proc_open(
            [PHP_BINARY, '-S', $address, __DIR__.'/fake_paypal_router.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            __DIR__,
            ['PATH' => (string) getenv('PATH'), 'PAYMENTS_FAKE_PAYPAL_DIR' => self::$directory]
        );

        $directory = self::$directory;
        register_shutdown_function(static function () use ($directory): void {
            if (is_resource(self::$process)) {
                proc_terminate(self::$process);
            }
            @unlink($directory.'/requests.jsonl');
            @unlink($directory.'/responses.json');
            @rmdir($directory);
        });

        // Wait for the server to accept connections.
        for ($attempt = 0; $attempt < 250; $attempt++) {
            $connection = @stream_socket_client('tcp://'.$address, $errorCode, $errorMessage, 0.2);
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(20_000);
        }

        throw new RuntimeException('The fake PayPal API did not start at '.self::$url.'.');
    }
}
