<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The module's settings for one website (Magento's scope for a VEX Pay key and its webhook).
 * Keys and the webhook secret are stored encrypted and only decrypted here, never logged.
 */
class Config
{
    public const METHOD_CODE = 'vexpay';

    public const PATH_PREFIX = 'payment/vexpay/';

    public const DEFAULT_API_BASE_URL = 'https://api.vexpay.app';

    /** Currencies the hosted checkout takes an amount in. */
    public const SUPPORTED_CURRENCIES = ['USD', 'VES'];

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    /**
     * Raw value of payment/vexpay/<field> for a website.
     *
     * @param string $field
     * @param int|null $websiteId
     * @return mixed
     */
    public function getValue(string $field, ?int $websiteId)
    {
        return $this->scopeConfig->getValue(self::PATH_PREFIX . $field, ScopeInterface::SCOPE_WEBSITES, $websiteId);
    }

    /**
     * Whether VEX Pay is on for the website.
     *
     * @param int|null $websiteId
     * @return bool
     */
    public function isActive(?int $websiteId): bool
    {
        return (string) $this->getValue('active', $websiteId) === '1';
    }

    /**
     * "live" or "test".
     *
     * @param int|null $websiteId
     * @return string
     */
    public function getMode(?int $websiteId): string
    {
        return (string) $this->getValue('mode', $websiteId) === 'live' ? 'live' : 'test';
    }

    /**
     * The API key of the website's current mode, decrypted, or null when none is set.
     *
     * @param int|null $websiteId
     * @return string|null
     */
    public function getApiKey(?int $websiteId): ?string
    {
        return $this->decrypted($this->getMode($websiteId) . '_api_key', $websiteId);
    }

    /**
     * Whether the website has a key for its current mode.
     *
     * @param int|null $websiteId
     * @return bool
     */
    public function hasApiKey(?int $websiteId): bool
    {
        return $this->getApiKey($websiteId) !== null;
    }

    /**
     * The VEX Pay API base URL.
     *
     * @param int|null $websiteId
     * @return string
     */
    public function getApiBaseUrl(?int $websiteId): string
    {
        $url = trim((string) $this->getValue('api_base_url', $websiteId));

        return $url !== '' ? rtrim($url, '/') : self::DEFAULT_API_BASE_URL;
    }

    /**
     * Currencies the merchant offers VEX Pay for, limited to the ones VEX Pay takes.
     *
     * @param int|null $websiteId
     * @return string[]
     */
    public function getCurrencies(?int $websiteId): array
    {
        $raw = (string) $this->getValue('currencies', $websiteId);
        $chosen = array_filter(array_map('trim', explode(',', strtoupper($raw))));

        return array_values(array_intersect(self::SUPPORTED_CURRENCIES, $chosen));
    }

    /**
     * Is currency allowed.
     *
     * @param string $currency
     * @param int|null $websiteId
     * @return bool
     */
    public function isCurrencyAllowed(string $currency, ?int $websiteId): bool
    {
        return in_array(strtoupper($currency), $this->getCurrencies($websiteId), true);
    }

    /**
     * The checkout offers VEX Pay only when it is on, has a key, and the order fits the settings.
     *
     * @param int|null $websiteId
     * @param string $currency
     * @param float $total
     * @return bool
     */
    public function isAvailableFor(?int $websiteId, string $currency, float $total): bool
    {
        if (!$this->isActive($websiteId) || !$this->hasApiKey($websiteId)
            || !$this->isCurrencyAllowed($currency, $websiteId)) {
            return false;
        }
        $min = $this->getValue('min_order_total', $websiteId);
        $max = $this->getValue('max_order_total', $websiteId);
        if (is_numeric($min) && $total < (float) $min) {
            return false;
        }

        return !(is_numeric($max) && (float) $max > 0 && $total > (float) $max);
    }

    /**
     * The webhook signing secret of the website, decrypted.
     *
     * @param int|null $websiteId
     * @return string|null
     */
    public function getWebhookSecret(?int $websiteId): ?string
    {
        return $this->decrypted('webhook_secret', $websiteId);
    }

    /**
     * The registered webhook endpoint id of the website.
     *
     * @param int|null $websiteId
     * @return string|null
     */
    public function getWebhookEndpointId(?int $websiteId): ?string
    {
        $id = trim((string) $this->getValue('webhook_endpoint_id', $websiteId));

        return $id !== '' ? $id : null;
    }

    /**
     * A stored encrypted setting, decrypted, or null when empty.
     *
     * @param string $field
     * @param int|null $websiteId
     * @return string|null
     */
    private function decrypted(string $field, ?int $websiteId): ?string
    {
        $stored = (string) $this->getValue($field, $websiteId);
        if ($stored === '') {
            return null;
        }
        $plain = trim((string) $this->encryptor->decrypt($stored));

        return $plain !== '' ? $plain : null;
    }
}
