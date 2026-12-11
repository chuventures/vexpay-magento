<?php
/**
 * VEX Pay payment module for Magento 2.
 */
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Framework\App\DeploymentConfig;

/**
 * Idempotency-Key values for the calls that create something in VEX Pay.
 *
 * Order numbers are not unique across stores: a reinstalled Magento, or a staging copy on the same VEX Pay
 * key, starts again at 000000001. A key made only from the reference would make VEX Pay answer with another
 * store's session (or 409 `idempotency_key_reused`). So each key also carries an HMAC of this install's
 * `crypt/key` (app/etc/env.php) and, for sessions, of the amount: a retry of the same attempt gets the same
 * answer, nobody else does.
 */
class IdempotencyKeys
{
    /**
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(private readonly DeploymentConfig $deploymentConfig)
    {
    }

    /**
     * Key for the checkout session of one order.
     *
     * @param string $reference
     * @param string $currency
     * @param float $amount
     * @return string
     */
    public function session(string $reference, string $currency, float $amount): string
    {
        return 'magento-session-' . $reference . '-'
            . $this->mac(strtoupper($currency) . '|' . number_format($amount, 2, '.', ''));
    }

    /**
     * Key for the webhook endpoint of one website's address.
     *
     * @param string $url
     * @param int $websiteId
     * @return string
     */
    public function webhook(string $url, int $websiteId): string
    {
        return 'magento-webhook-' . $this->mac($url . '|' . $websiteId);
    }

    /**
     * Key for the refund of one VEX Pay payment (payment ids are unique across stores).
     *
     * @param string $paymentId
     * @return string
     */
    public function refund(string $paymentId): string
    {
        return 'magento-refund-' . $paymentId;
    }

    /**
     * Short HMAC of the value with this install's secret.
     *
     * @param string $value
     * @return string
     */
    private function mac(string $value): string
    {
        $secret = (string) $this->deploymentConfig->get('crypt/key');

        return substr(hash_hmac('sha256', $value, $secret), 0, 16);
    }
}
