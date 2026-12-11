<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Payment\Model\InfoInterface;

/**
 * What the module knows about an order's VEX Pay attempt, kept in the order payment's
 * additional information (key "vexpay"), so no table of its own is needed.
 *
 * Keys: reference, sessionId, sessionUrl, paymentId, method, and the contract's stored attempt
 * (status, reported, closed, canceled, followUp).
 */
class AttemptState
{
    public const KEY = 'vexpay';

    private const DEFAULTS = [
        'reference' => null,
        'sessionId' => null,
        'sessionUrl' => null,
        'paymentId' => null,
        'method' => null,
        'status' => null,
        'reported' => 'none',
        'closed' => false,
        'canceled' => false,
        'followUp' => null,
    ];

    /**
     * The stored attempt of this payment, with defaults.
     *
     * @param InfoInterface $payment
     * @return array<string, mixed>
     */
    public function read(InfoInterface $payment): array
    {
        $info = $payment->getAdditionalInformation(self::KEY);

        return array_merge(self::DEFAULTS, is_array($info) ? array_intersect_key($info, self::DEFAULTS) : []);
    }

    /**
     * Store the attempt on the payment.
     *
     * @param InfoInterface $payment
     * @param array $attempt
     * @return void
     */
    public function write(InfoInterface $payment, array $attempt): void
    {
        $payment->setAdditionalInformation(
            self::KEY,
            array_merge(self::DEFAULTS, array_intersect_key($attempt, self::DEFAULTS))
        );
    }

    /**
     * The contract's stored-attempt shape. An order canceled in Magento counts as canceled.
     *
     * @param array $attempt
     * @param bool $orderCanceled
     * @return array{status: ?string, reported: string, closed: bool, canceled: bool, followUp: ?string}
     */
    public function stored(array $attempt, bool $orderCanceled = false): array
    {
        return [
            'status' => isset($attempt['status']) ? (string) $attempt['status'] : null,
            'reported' => (string) ($attempt['reported'] ?? 'none'),
            'closed' => ($attempt['closed'] ?? false) === true,
            'canceled' => ($attempt['canceled'] ?? false) === true || $orderCanceled,
            'followUp' => isset($attempt['followUp']) ? (string) $attempt['followUp'] : null,
        ];
    }
}
