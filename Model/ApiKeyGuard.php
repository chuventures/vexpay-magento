<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use VexPay\Exception\VexPayException;

/**
 * Refuses to save a VEX Pay API key that VEX Pay rejects. Runs before Magento encrypts and
 * stores the value; an unchanged (obscured) value is not checked again.
 */
class ApiKeyGuard
{
    public const PATHS = ['payment/vexpay/test_api_key', 'payment/vexpay/live_api_key'];

    /**
     * @param WebhookRegistrar $registrar
     * @param Config $config
     */
    public function __construct(
        private readonly WebhookRegistrar $registrar,
        private readonly Config $config
    ) {
    }

    /**
     * Check a key being saved with VEX Pay; throws when it is refused.
     *
     * @param string|null $path
     * @param mixed $value the value the admin typed
     * @param int|null $websiteId
     * @return void
     * @throws \DomainException with the message the admin sees; the key is then not saved
     */
    public function check(?string $path, $value, ?int $websiteId): void
    {
        if (!in_array($path, self::PATHS, true)) {
            return;
        }
        $key = trim((string) $value);
        if ($key === '' || preg_match('/^\*+$/', $key) === 1) {
            return;
        }
        try {
            $valid = $this->registrar->isValidKey($key, $this->config->getApiBaseUrl($websiteId));
        } catch (VexPayException $e) {
            throw new \DomainException(
                (string) __('VEX Pay could not be reached to check the key. Try again in a few minutes.')
            );
        }
        if (!$valid) {
            throw new \DomainException((string) __('The VEX Pay key is not valid'));
        }
    }
}
