<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use VexPay\Exception\AuthenticationException;
use VexPay\Exception\VexPayException;

/**
 * Checks a VEX Pay key and registers the website's webhook endpoint with VEX Pay when an admin
 * saves the settings. The signing secret is stored encrypted, per website.
 */
class WebhookRegistrar
{
    public const PATH = 'vexpay/webhook';

    public const EVENTS = [
        'payment.pending',
        'payment.completed',
        'payment.failed',
        'payment.canceled',
        'payment.reversed',
    ];

    public const RESULT_CREATED = 'created';

    public const RESULT_UPDATED = 'updated';

    public const RESULT_SKIPPED_LOCAL = 'skipped_local';

    /**
     * @param ClientFactory $clients
     * @param Config $config
     * @param WriterInterface $writer
     * @param EncryptorInterface $encryptor
     * @param IdempotencyKeys $keys
     */
    public function __construct(
        private readonly ClientFactory $clients,
        private readonly Config $config,
        private readonly WriterInterface $writer,
        private readonly EncryptorInterface $encryptor,
        private readonly IdempotencyKeys $keys
    ) {
    }

    /**
     * True when VEX Pay accepts the key. Network trouble is an error, not an invalid key.
     *
     * @param string $apiKey
     * @param string $baseUrl
     * @return bool
     * @throws VexPayException when VEX Pay can't be reached
     */
    public function isValidKey(string $apiKey, string $baseUrl = Config::DEFAULT_API_BASE_URL): bool
    {
        try {
            $this->clients->create($apiKey, $baseUrl)->webhookEndpoints->list();

            return true;
        } catch (AuthenticationException) {
            return false;
        }
    }

    /**
     * Creates or updates the endpoint for https://<store>/vexpay/webhook with the website's key.
     *
     * @param int $websiteId
     * @param string $storeBaseUrl the website's secure base URL
     * @return string one of the RESULT_* constants
     * @throws VexPayException
     */
    public function register(int $websiteId, string $storeBaseUrl): string
    {
        if ($this->isLocal($storeBaseUrl)) {
            return self::RESULT_SKIPPED_LOCAL;
        }
        $url = rtrim($storeBaseUrl, '/') . '/' . self::PATH;
        $client = $this->clients->forWebsite($websiteId);

        $existing = null;
        foreach ($client->webhookEndpoints->list() as $endpoint) {
            if ($endpoint->url === $url) {
                $existing = $endpoint;
                break;
            }
        }

        if ($existing === null) {
            $created = $client->webhookEndpoints->create(
                ['url' => $url, 'events' => self::EVENTS],
                ['idempotency_key' => $this->keys->webhook($url, $websiteId)]
            );
            $this->store($websiteId, $created->id, (string) $created->secret);

            return self::RESULT_CREATED;
        }

        $client->webhookEndpoints->update($existing->id, ['events' => self::EVENTS, 'isActive' => true]);
        $haveSecret = $this->config->getWebhookEndpointId($websiteId) === $existing->id
            && $this->config->getWebhookSecret($websiteId) !== null;
        if (!$haveSecret) {
            // The secret is only shown on create or rotate; the old one keeps signing for 24 h.
            $rotated = $client->webhookEndpoints->rotateSecret($existing->id);
            $this->store($websiteId, $existing->id, $rotated->secret);
        }

        return self::RESULT_UPDATED;
    }

    /**
     * Localhost and private addresses can't receive VEX Pay webhooks.
     *
     * @param string $baseUrl
     * @return bool
     */
    public function isLocal(string $baseUrl): bool
    {
        // The URL's host (as parse_url would give it), without parse_url (discouraged by Magento's standard).
        $host = preg_match('~^[a-z][a-z0-9+.-]*://(?:[^@/?#]*@)?(\[[^\]]*\]|[^:/?#]*)~i', trim($baseUrl), $m) === 1
            ? strtolower($m[1]) : '';
        $host = trim($host, '[]');
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local') || str_ends_with($host, '.test')) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $public = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);

            return $public === false;
        }

        return false;
    }

    /**
     * Store the endpoint id and its encrypted secret for the website.
     *
     * @param int $websiteId
     * @param string $endpointId
     * @param string $secret
     * @return void
     */
    private function store(int $websiteId, string $endpointId, string $secret): void
    {
        $this->writer->save(
            Config::PATH_PREFIX . 'webhook_endpoint_id',
            $endpointId,
            ScopeInterface::SCOPE_WEBSITES,
            $websiteId
        );
        $this->writer->save(
            Config::PATH_PREFIX . 'webhook_secret',
            $this->encryptor->encrypt($secret),
            ScopeInterface::SCOPE_WEBSITES,
            $websiteId
        );
    }
}
