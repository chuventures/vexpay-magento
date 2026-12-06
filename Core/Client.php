<?php

// Copied from packages/vexpay/plugin-php-core 1.0.0 by packages/vexpay/commerce-core/scripts/copy-core.mjs. Do not edit here: change the core and copy again.

declare(strict_types=1);

namespace VexPay\Payment\Core;

/**
 * The few VEX Pay API calls a store plugin needs, over cURL with no dependencies, so the plugin
 * never ships a second copy of an HTTP library that the platform or another module already loads.
 * No automatic retries: the plugin's sweep re-reads instead, and POSTs carry an Idempotency-Key.
 */
final class Client
{
    public const DEFAULT_BASE_URL = 'https://api.vexpay.app';

    private const NAME = '/^[a-z0-9][a-z0-9._-]{0,39}$/';

    private const VERSION = '/^[0-9A-Za-z.+-]{1,32}$/';

    private readonly string $clientHeader;

    private readonly string $userAgent;

    /** @var callable(string, string, array<string, string>, ?string): array{status: int, headers: array<string, string>, body: string} */
    private $transport;

    /**
     * @param string $plugin the plugin's name in the VexPay-Client header, e.g. vexpay-prestashop
     * @param string $pluginVersion the plugin's version
     * @param array{name: string, version?: string} $platform the store platform and its version, e.g. ['name' => 'prestashop', 'version' => '9.0.1']
     * @param (callable(string, string, array<string, string>, ?string): array{status: int, headers: array<string, string>, body: string})|null $transport for tests
     */
    public function __construct(
        private readonly string $apiKey,
        string $plugin,
        string $pluginVersion,
        array $platform,
        private readonly string $baseUrl = self::DEFAULT_BASE_URL,
        ?callable $transport = null,
    ) {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('A VEX Pay API key is required.');
        }
        if (preg_match(self::NAME, $plugin) !== 1 || preg_match(self::VERSION, $pluginVersion) !== 1) {
            throw new \InvalidArgumentException('Invalid plugin name or version for the VexPay-Client header.');
        }
        self::assertAppInfo($platform);
        $payload = ['sdk' => $plugin, 'sdkVersion' => $pluginVersion];
        if (preg_match(self::VERSION, PHP_VERSION) === 1) {
            $payload['runtime'] = 'php';
            $payload['runtimeVersion'] = PHP_VERSION;
        }
        $payload['app'] = $platform;
        $this->clientHeader = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->userAgent = $plugin . '/' . $pluginVersion . ' ' . $platform['name'] . (isset($platform['version']) ? '/' . $platform['version'] : '');
        $this->transport = $transport ?? self::curl(...);
    }

    /** @param array<string, mixed> $app */
    public static function assertAppInfo(array $app): void
    {
        $name = $app['name'] ?? null;
        $version = $app['version'] ?? null;
        if (!is_string($name) || preg_match(self::NAME, $name) !== 1 || ($version !== null && (!is_string($version) || preg_match(self::VERSION, $version) !== 1))) {
            throw new \InvalidArgumentException('Invalid platform name or version for the VexPay-Client header.');
        }
    }

    public function clientHeader(): string
    {
        return $this->clientHeader;
    }

    /**
     * @param array<string, mixed> $params amount, currency, reference, successUrl, cancelUrl, …
     *
     * @return array<string, mixed>
     */
    public function createCheckoutSession(array $params, string $idempotencyKey): array
    {
        return $this->request('POST', '/v1/checkout/sessions', $params, $idempotencyKey);
    }

    /** @return array<string, mixed> */
    public function getCheckoutSession(string $id): array
    {
        return $this->request('GET', '/v1/checkout/sessions/' . rawurlencode($id));
    }

    /** @return array<string, mixed> */
    public function getPayment(string $id): array
    {
        return $this->request('GET', '/v1/payments/' . rawurlencode($id));
    }

    /** @return array<string, mixed> */
    public function reversePayment(string $id, string $idempotencyKey): array
    {
        return $this->request('POST', '/v1/payments/' . rawurlencode($id) . '/reverse', [], $idempotencyKey);
    }

    /** @return array<string, mixed> */
    public function refundCopPayment(string $id, string $idempotencyKey): array
    {
        return $this->request('POST', '/v1/cop/payments/' . rawurlencode($id) . '/refund', [], $idempotencyKey);
    }

    /**
     * @param array<string, mixed> $params url, events, description
     *
     * @return array<string, mixed> includes the signing secret once, on create
     */
    public function createWebhookEndpoint(array $params, string $idempotencyKey): array
    {
        return $this->request('POST', '/v1/webhooks', $params, $idempotencyKey);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function updateWebhookEndpoint(string $id, array $params): array
    {
        return $this->request('PATCH', '/v1/webhooks/' . rawurlencode($id), $params);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null): array
    {
        $headers = [
            'x-api-key' => $this->apiKey,
            'VexPay-Client' => $this->clientHeader,
            'User-Agent' => $this->userAgent,
            'Accept' => 'application/json',
        ];
        $payload = null;
        if ($method !== 'GET') {
            $headers['Content-Type'] = 'application/json';
            $payload = json_encode($body === [] || $body === null ? new \stdClass() : $body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $response = ($this->transport)($method, rtrim($this->baseUrl, '/') . $path, $headers, $payload);
        $status = $response['status'];
        $decoded = json_decode($response['body'], true);
        $parsed = json_last_error() === JSON_ERROR_NONE ? $decoded : $response['body'];
        if ($status >= 200 && $status < 300) {
            return is_array($parsed) ? $parsed : [];
        }
        $lower = array_change_key_case($response['headers']);

        throw ApiError::fromResponse($status, $parsed, $lower['x-request-id'] ?? null);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private static function curl(string $method, string $url, array $headers, ?string $body): array
    {
        $out = [];
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$out): int {
                $pair = explode(':', $line, 2);
                if (count($pair) === 2) {
                    $out[strtolower(trim($pair[0]))] = trim($pair[1]);
                }

                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $result = curl_exec($ch);
        if ($result === false) {
            $error = curl_error($ch);

            throw ApiError::connection('Could not reach VEX Pay: ' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        return ['status' => $status, 'headers' => $out, 'body' => (string) $result];
    }
}
