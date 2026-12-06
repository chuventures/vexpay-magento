<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Framework\FlagManager;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use VexPay\Generated\Models\CheckoutSessionResponseDto;
use VexPay\Generated\Models\PaymentReceiptDto;
use VexPay\VexPayClient;

/**
 * The sweep behind the webhooks (cron vexpay_reconcile, every 10 minutes) and the one re-read
 * the return page does: reads the order's checkout session (and payment) from VEX Pay and applies
 * it exactly like a webhook would.
 */
class Reconciler
{
    public const QUIET_SECONDS = 600;

    public const BATCH = 50;

    public const LAST_RUN_FLAG = 'vexpay_reconcile_last_run';

    /**
     * @param OrderLocatorInterface $locator
     * @param AttemptState $state
     * @param PaymentUpdater $updater
     * @param ClientFactory $clients
     * @param FlagManager $flags
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderLocatorInterface $locator,
        private readonly AttemptState $state,
        private readonly PaymentUpdater $updater,
        private readonly ClientFactory $clients,
        private readonly FlagManager $flags,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * One sweep: pending VEX Pay orders quiet for 10 minutes, at most 50, oldest first.
     *
     * @param int|null $now unix time (tests)
     * @return array{checked: int, updated: int}
     */
    public function run(?int $now = null): array
    {
        $now ??= time();
        $this->flags->saveFlag(self::LAST_RUN_FLAG, $now);
        $orders = $this->locator->findStale((new \DateTimeImmutable('@' . $now))->modify('-' . self::QUIET_SECONDS . ' seconds'), self::BATCH);
        $updated = 0;
        foreach ($orders as $order) {
            if ($this->sync($order)) {
                $updated++;
            }
            try {
                $this->locator->touch((int) $order->getEntityId());
            } catch (\Throwable $e) {
                $this->logger->warning('VEX Pay: could not mark order checked: ' . $e->getMessage());
            }
        }

        return ['checked' => count($orders), 'updated' => $updated];
    }

    /**
     * Reads one order's session from VEX Pay and applies it under the row lock. True when it moved.
     *
     * @param Order $order
     * @return bool
     */
    public function sync(Order $order): bool
    {
        $attempt = $this->state->read($order->getPayment());
        $sessionId = $attempt['sessionId'] ?? null;
        if (!is_string($sessionId) || $sessionId === '') {
            return false;
        }
        try {
            $client = $this->clients->forWebsite((int) $order->getStore()->getWebsiteId());
            $session = $client->checkout->sessions->retrieve($sessionId);
            [$observation, $details] = $this->observe($client, $session);
            if ($observation === null) {
                return false;
            }
            $decision = $this->locator->withLock(
                (int) $order->getEntityId(),
                fn (Order $locked) => $this->updater->apply($locked, $observation, $details)
            );

            return ($decision['apply'] ?? false) === true;
        } catch (\Throwable $e) {
            $this->logger->error(sprintf('VEX Pay: re-check of order %s failed: %s', $order->getIncrementId(), $e->getMessage()));

            return false;
        }
    }

    /**
     * Session (and payment) → the contract's observation; null when there is nothing to apply.
     *
     * @param VexPayClient $client
     * @param CheckoutSessionResponseDto $session
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>}
     */
    public function observe(VexPayClient $client, CheckoutSessionResponseDto $session): array
    {
        $status = self::value($session->status);
        if ($status === 'paid' && $session->paymentId) {
            $payment = $client->payments->retrieve($session->paymentId);
            $details = self::details($payment);
            if (self::value($payment->status) === 'REVERSED') {
                return [['status' => 'REVERSED'], $details];
            }
            $observation = ['status' => 'COMPLETED'];
            // An underpaid USDT payment is COMPLETED with failureCode UNDERPAID.
            if ($payment->failureCode === 'UNDERPAID') {
                $observation['underpaid'] = true;
            }

            return [$observation, $details];
        }
        if ($status === 'expired' || $status === 'canceled') {
            return [['status' => 'EXPIRED', 'sessionClosed' => true], $session->paymentId ? ['paymentId' => $session->paymentId] : []];
        }
        if ($status === 'processing' && $session->paymentId) {
            $payment = $client->payments->retrieve($session->paymentId);

            return [['status' => 'PENDING'], self::details($payment)];
        }

        return [null, []];
    }

    /**
     * @param PaymentReceiptDto $payment
     * @return array<string, mixed>
     */
    private static function details(PaymentReceiptDto $payment): array
    {
        return [
            'paymentId' => $payment->paymentId,
            'method' => self::value($payment->method),
            'amountReceived' => 'USD ' . number_format($payment->usdAmount, 2, '.', ''),
        ];
    }

    /**
     * @param \BackedEnum|string $value
     * @return string
     */
    private static function value(\BackedEnum|string $value): string
    {
        return is_string($value) ? $value : (string) $value->value;
    }
}
