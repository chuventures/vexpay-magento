<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Sales\Model\Order;

/**
 * Creates (once) the VEX Pay checkout session for a pending order and returns where to send the
 * buyer. A repeat (double click, browser back) gets the same session.
 */
class CheckoutSessionStarter
{
    /**
     * @param ClientFactory $clients
     * @param Reference $reference
     * @param AttemptState $state
     * @param OrderActionsInterface $actions
     * @param IdempotencyKeys $keys
     */
    public function __construct(
        private readonly ClientFactory $clients,
        private readonly Reference $reference,
        private readonly AttemptState $state,
        private readonly OrderActionsInterface $actions,
        private readonly IdempotencyKeys $keys
    ) {
    }

    /**
     * Create (or reuse) the checkout session of the order and return its URL.
     *
     * @param Order $order
     * @param string $returnUrl where VEX Pay sends the buyer back (success and cancel)
     * @return string the hosted checkout URL
     * @throws \DomainException when the order can't be paid (not ours, not pending, bad currency)
     */
    public function start(Order $order, string $returnUrl): string
    {
        $payment = $order->getPayment();
        if ($payment === null || $payment->getMethod() !== Config::METHOD_CODE) {
            throw new \DomainException('This order is not paid with VEX Pay.');
        }
        if ($order->getState() !== Order::STATE_PENDING_PAYMENT) {
            throw new \DomainException('This order is not waiting for a payment.');
        }
        $attempt = $this->state->read($payment);
        if (is_string($attempt['sessionUrl']) && $attempt['sessionUrl'] !== '' && $attempt['closed'] !== true) {
            return $attempt['sessionUrl'];
        }

        $websiteId = (int) $order->getStore()->getWebsiteId();
        $reference = $attempt['reference'] ?: $this->reference->build($websiteId, (string) $order->getIncrementId());
        $currency = strtoupper((string) $order->getOrderCurrencyCode());
        $amount = round((float) $order->getGrandTotal(), 2);
        $params = [
            'reference' => $reference,
            'description' => (string) __('Order #%1', $order->getIncrementId()),
            'successUrl' => $returnUrl,
            'cancelUrl' => $returnUrl . (str_contains($returnUrl, '?') ? '&' : '?') . 'canceled=1',
            'metadata' => ['magentoOrder' => (string) $order->getIncrementId()],
        ];
        if ($currency === 'USD') {
            $params['amountUsd'] = $amount;
        } elseif ($currency === 'VES') {
            $params['amountVes'] = $amount;
        } else {
            throw new \DomainException(sprintf('VEX Pay does not take payments in %s.', $currency));
        }

        // Same key for the same order: two requests racing still get one session.
        $session = $this->clients->forWebsite($websiteId)->checkout->sessions->create(
            $params,
            ['idempotency_key' => $this->keys->session($reference, $currency, $amount)]
        );

        $attempt['reference'] = $reference;
        $attempt['sessionId'] = $session->id;
        $attempt['sessionUrl'] = $session->url;
        $this->state->write($payment, $attempt);
        $this->actions->save($order);

        return $session->url;
    }
}
