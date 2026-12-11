<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Payment\Model\InfoInterface;
use Psr\Log\LoggerInterface;
use VexPay\Exception\VexPayException;
use VexPay\Payment\Core\Contract;

/**
 * Online refunds from a Magento credit memo, decided by the shared core: a whole invoice of a
 * payment VEX Pay can reverse is reversed in VEX Pay; anything else must be refunded offline.
 */
class RefundService
{
    /**
     * @param AttemptState $state
     * @param ClientFactory $clients
     * @param LoggerInterface $logger
     * @param IdempotencyKeys $keys
     */
    public function __construct(
        private readonly AttemptState $state,
        private readonly ClientFactory $clients,
        private readonly LoggerInterface $logger,
        private readonly IdempotencyKeys $keys
    ) {
    }

    /**
     * Whether the credit memo may offer "Refund" (online) for this payment at all.
     *
     * @param InfoInterface $payment
     * @return bool
     */
    public function canRefundOnline(InfoInterface $payment): bool
    {
        $attempt = $this->state->read($payment);

        return $attempt['reported'] === 'paid'
            && is_string($attempt['paymentId']) && $attempt['paymentId'] !== ''
            && in_array($attempt['method'], Contract::REFUNDABLE_METHODS, true);
    }

    /**
     * Reverses the payment in VEX Pay, or throws a message the admin sees.
     *
     * The credit memo is then not saved.
     *
     * @param InfoInterface $payment the order payment
     * @param int $websiteId
     * @param float $amount amount of this credit memo
     * @param float $invoiceTotal total of the invoice being refunded
     * @return array{reported: string} what VEX Pay confirmed
     * @throws \DomainException
     */
    public function refund(InfoInterface $payment, int $websiteId, float $amount, float $invoiceTotal): array
    {
        $attempt = $this->state->read($payment);
        $decision = Contract::decideRefund([
            'reported' => (string) $attempt['reported'],
            'method' => $attempt['method'],
            'amount' => $amount,
            'total' => $invoiceTotal,
        ]);

        switch ($decision['action']) {
            case 'already_in_process':
                throw new \DomainException((string) __('A refund of this payment is already in process in VEX Pay.'));
            case 'reject':
                throw new \DomainException((string) __('VEX Pay has no completed payment to refund for this order.'));
            case 'follow_up':
                // phpcs:disable Generic.Files.LineLength.TooLong -- translatable phrases stay on one line
                throw new \DomainException((string) ($decision['reason'] === 'partial_refund'
                    ? __('VEX Pay can only refund the whole invoice online. Use "Refund Offline" and return the money by hand.')
                    : __('VEX Pay can not refund this payment method online. Use "Refund Offline" and return the money by hand.')));
                // phpcs:enable Generic.Files.LineLength.TooLong
        }

        $paymentId = (string) $attempt['paymentId'];
        $options = ['idempotency_key' => $this->keys->refund($paymentId)];
        try {
            $client = $this->clients->forWebsite($websiteId);
            if ($attempt['method'] === 'COP') {
                $result = $client->cop->payments->refund($paymentId, $options);
            } else {
                $result = $client->payments->reverse($paymentId, $options);
            }
        } catch (VexPayException $e) {
            $this->logger->error('VEX Pay refund refused: ' . $e->getMessage());
            // phpcs:disable Generic.Files.LineLength.TooLong -- translatable phrases stay on one line
            throw new \DomainException((string) __(
                'VEX Pay could not refund this payment, so the credit memo was not saved. Try again later or refund offline.'
            ));
            // phpcs:enable Generic.Files.LineLength.TooLong
        }

        $status = is_string($result->status) ? $result->status : (string) $result->status->value;
        $confirmed = in_array(strtoupper($status), ['REVERSED', 'REFUNDED'], true);
        $after = Contract::afterReversal($confirmed);
        $attempt['reported'] = $after['report'];
        if ($confirmed) {
            $attempt['status'] = 'REVERSED';
        }
        $this->state->write($payment, $attempt);

        return ['reported' => $after['report']];
    }
}
