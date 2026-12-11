<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Psr\Log\LoggerInterface;
use VexPay\Payment\Core\Webhook;

/**
 * POST /vexpay/webhook: VEX Pay's signed payment.* events.
 *
 * The answer (ignored 200, 401, applied) is the shared core's decision; the store's lookup finds
 * the order from the reference and the website's secret. An applied event is re-decided under the
 * order's row lock by PaymentUpdater, so a concurrent sweep can't apply it twice.
 */
class WebhookHandler
{
    /**
     * @param Reference $reference
     * @param Config $config
     * @param OrderLocatorInterface $locator
     * @param AttemptState $state
     * @param PaymentUpdater $updater
     * @param ClientFactory $clients
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Reference $reference,
        private readonly Config $config,
        private readonly OrderLocatorInterface $locator,
        private readonly AttemptState $state,
        private readonly PaymentUpdater $updater,
        private readonly ClientFactory $clients,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Re-read the payment once and tell what the buyer should see.
     *
     * @param string $rawBody
     * @param string|null $signature the VexPay-Signature header
     * @param int|null $now unix time (tests)
     * @return array{http: int, body: array<string, mixed>}
     */
    public function handle(string $rawBody, ?string $signature, ?int $now = null): array
    {
        $orderId = null;
        $lookup = function (string $ref) use ($rawBody, &$orderId): ?array {
            $parsed = $this->reference->parse($ref);
            $order = $parsed === null ? null : $this->locator->find($parsed['websiteId'], $parsed['incrementId']);
            if ($order === null || $order->getPayment() === null
                || $order->getPayment()->getMethod() !== Config::METHOD_CODE) {
                return null;
            }
            $attempt = $this->state->read($order->getPayment());
            if (!$this->sameSession($rawBody, $attempt['sessionId'] ?? null)) {
                // Another store's order with the same number on this VEX Pay account (a staging copy,
                // a reinstall): not ours, answered like an unknown reference.
                return null;
            }
            $orderId = (int) $order->getEntityId();
            $found = [
                'secret' => $this->config->getWebhookSecret($parsed['websiteId']),
                'stored' => $this->state->stored(
                    $attempt,
                    $order->getState() === \Magento\Sales\Model\Order::STATE_CANCELED
                ),
            ];
            $closed = $this->sessionClosedIfFailed($rawBody, $parsed['websiteId'], $attempt['sessionId'] ?? null);
            if ($closed !== null) {
                $found['sessionClosed'] = $closed;
            }

            return $found;
        };

        $result = $this->decide($rawBody, $signature, $lookup, [Reference::PREFIX], $now ?? time());
        if ($result['outcome'] !== 'applied' || $orderId === null) {
            return ['http' => $result['http'], 'body' => $result['body']];
        }

        $data = $this->data($rawBody);
        try {
            $this->locator->withLock($orderId, fn ($order) => $this->updater->apply(
                $order,
                $result['observation'],
                $this->details($data)
            ));
        } catch (\Throwable $e) {
            $this->logger->error('VEX Pay webhook could not be applied: ' . $e->getMessage());

            // VEX Pay retries a delivery that isn't answered 2xx.
            return ['http' => 500, 'body' => ['error' => 'Could not apply the event']];
        }

        return ['http' => $result['http'], 'body' => $result['body']];
    }

    /**
     * The shared core's webhook decision with the module's prefixes.
     *
     * The contract fixtures run through this same entry point with their own lookup.
     *
     * @param string $rawBody
     * @param string|null $signature
     * @param callable $lookup reference → attempt array, or null when the reference is not ours
     * @param string[] $prefixes
     * @param int $now
     * @return array<string, mixed>
     */
    public function decide(
        string $rawBody,
        ?string $signature,
        callable $lookup,
        array $prefixes,
        int $now
    ): array {
        return Webhook::decide($rawBody, $signature, $lookup, ['prefixes' => array_values($prefixes), 'now' => $now]);
    }

    /**
     * Payment id, method and the amount received (for an underpaid comment) from a webhook body.
     *
     * @param array $data
     * @return array<string, mixed>
     */
    public function details(array $data): array
    {
        $details = [];
        foreach (['paymentId', 'method'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $details[$key] = $data[$key];
            }
        }
        if (isset($data['usdAmount']) && is_numeric($data['usdAmount'])) {
            $details['amountReceived'] = 'USD ' . number_format((float) $data['usdAmount'], 2, '.', '');
        } elseif (isset($data['vesAmount']) && is_numeric($data['vesAmount'])) {
            $details['amountReceived'] = 'Bs ' . number_format((float) $data['vesAmount'], 2, '.', '');
        }

        return $details;
    }

    /**
     * A failed or canceled payment only cancels the order once its checkout session can take no
     * other payment, so for those statuses the session is read; null when it doesn't matter or
     * can't be read (the sweep decides later).
     *
     * @param string $rawBody
     * @param int $websiteId
     * @param string|null $sessionId
     * @return bool|null
     */
    private function sessionClosedIfFailed(string $rawBody, int $websiteId, ?string $sessionId): ?bool
    {
        $status = $this->data($rawBody)['status'] ?? null;
        if (!in_array($status, ['FAILED', 'CANCELED'], true) || $sessionId === null || $sessionId === '') {
            return null;
        }
        try {
            $session = $this->clients->forWebsite($websiteId)->checkout->sessions->retrieve($sessionId);
            $sessionStatus = is_string($session->status) ? $session->status : $session->status->value;

            return in_array($sessionStatus, ['expired', 'canceled'], true);
        } catch (\Throwable $e) {
            $this->logger->warning(
                'VEX Pay: checkout session lookup failed; the sweep will decide: ' . $e->getMessage()
            );

            return null;
        }
    }

    /**
     * Whether the event belongs to the checkout session stored on the order (true when either is unknown).
     *
     * @param string $rawBody
     * @param mixed $storedSessionId
     * @return bool
     */
    private function sameSession(string $rawBody, $storedSessionId): bool
    {
        $session = $this->data($rawBody)['checkoutSession'] ?? null;
        $id = is_array($session) ? ($session['id'] ?? null) : null;

        return !is_string($id) || !is_string($storedSessionId) || $storedSessionId === '' || $id === $storedSessionId;
    }

    /**
     * The data object of a webhook body.
     *
     * @param string $rawBody
     * @return array<string, mixed>
     */
    private function data(string $rawBody): array
    {
        $parsed = json_decode($rawBody, true);

        return is_array($parsed) && is_array($parsed['data'] ?? null) ? $parsed['data'] : [];
    }
}
