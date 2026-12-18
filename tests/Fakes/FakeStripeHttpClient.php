<?php

namespace Tests\Fakes;

use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/**
 * Answers the Stripe API calls made when granting and revoking subscriptions,
 * without leaving the process, and records every request.
 */
class FakeStripeHttpClient implements ClientInterface
{
    /**
     * The requests received, in order.
     *
     * @var list<array{method: string, path: string, params: array<string, mixed>}>
     */
    public array $requests = [];

    /**
     * Use this client for every Stripe request of the test.
     */
    public static function install(): self
    {
        config(['cashier.secret' => 'sk_test_fake']);

        $client = new self;
        ApiRequestor::setHttpClient($client);

        return $client;
    }

    /**
     * Restore Stripe's real HTTP client.
     */
    public static function uninstall(): void
    {
        ApiRequestor::setHttpClient(null);
    }

    /**
     * {@inheritdoc}
     *
     * @return array{0: string, 1: int, 2: array<string, string>}
     */
    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = ['method' => $method, 'path' => $path, 'params' => $params];

        $body = match (true) {
            $method === 'get' && str_starts_with($path, '/v1/customers/') => [
                'id' => basename($path),
                'object' => 'customer',
            ],
            $method === 'post' && $path === '/v1/customers' => [
                'id' => 'cus_fake',
                'object' => 'customer',
            ],
            $method === 'post' && $path === '/v1/subscriptions' => $this->subscription('sub_fake', 'active', $params),
            $method === 'delete' && str_starts_with($path, '/v1/subscriptions/') => $this->subscription(basename($path), 'canceled'),
            default => null,
        };

        if ($body === null) {
            return [json_encode(['error' => ['message' => "Unexpected Stripe call: {$method} {$path}", 'type' => 'invalid_request_error']]), 400, []];
        }

        return [json_encode($body), 200, []];
    }

    /**
     * Get the requests sent to the given method and path.
     *
     * @return list<array{method: string, path: string, params: array<string, mixed>}>
     */
    public function requestsTo(string $method, string $path): array
    {
        return array_values(array_filter(
            $this->requests,
            fn (array $request): bool => $request['method'] === $method && $request['path'] === $path,
        ));
    }

    /**
     * Build a subscription object with one item for the configured price.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function subscription(string $id, string $status, array $params = []): array
    {
        $price = $params['items'][0]['price'] ?? config('billing.subscription.price_id');

        return [
            'id' => $id,
            'object' => 'subscription',
            'status' => $status,
            'cancel_at' => $params['cancel_at'] ?? null,
            'items' => [
                'object' => 'list',
                'data' => [[
                    'id' => 'si_fake',
                    'object' => 'subscription_item',
                    'quantity' => 1,
                    'price' => ['id' => $price, 'object' => 'price', 'product' => 'prod_fake', 'recurring' => ['interval' => 'month']],
                ]],
            ],
        ];
    }
}
