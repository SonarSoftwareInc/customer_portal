<?php

namespace Tests\Feature\Payments\Support;

use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\Stripe;

/**
 * An in-process stand-in for stripe-php's HTTP client, so code that calls the
 * Stripe SDK can be tested without any request leaving the process.
 *
 * Every endpoint answers with Stripe's "resource missing" error until a test
 * calls respondWith().
 */
final class FakeStripeClient implements ClientInterface
{
    /** @var list<array{method: string, path: string, headers: list<string>, params: array}> */
    public array $requests = [];

    /** @var array<string, array{status: int, body: array}> */
    private array $responses = [];

    /** Make stripe-php send its requests here until uninstall(). */
    public static function install(): self
    {
        $client = new self();
        ApiRequestor::setHttpClient($client);

        return $client;
    }

    /** Give stripe-php its own HTTP client back and forget the API key the portal set. */
    public static function uninstall(): void
    {
        ApiRequestor::setHttpClient(null);
        Stripe::setApiKey(null);
    }

    /** Make an endpoint (a path such as /v1/customers) answer with $body. */
    public function respondWith(string $method, string $path, array $body, int $status = 200): self
    {
        $this->responses[strtolower($method).' '.$path] = ['status' => $status, 'body' => $body];

        return $this;
    }

    /**
     * The requests sent to one endpoint.
     *
     * @return list<array{method: string, path: string, headers: list<string>, params: array}>
     */
    public function requestsTo(string $method, string $path): array
    {
        return array_values(array_filter(
            $this->requests,
            fn (array $request) => $request['method'] === strtolower($method) && $request['path'] === $path
        ));
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = ['method' => strtolower($method), 'path' => $path, 'headers' => $headers, 'params' => $params];

        $response = $this->responses[strtolower($method).' '.$path] ?? [
            'status' => 404,
            'body' => ['error' => [
                'type' => 'invalid_request_error',
                'code' => 'resource_missing',
                'message' => "The fake Stripe client has no response for $method $path.",
            ]],
        ];

        return [json_encode($response['body']), $response['status'], []];
    }
}
