<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use VexPay\Payment\Core\Contract;

/**
 * Applies one VEX Pay observation (webhook, sweep or return page) to a Magento order.
 *
 * The decision is the shared core's; this class only maps it onto Magento: invoice when paid,
 * cancel when failed or expired, Payment review when underpaid, an offline credit memo when VEX Pay
 * reversed the payment. Callers hold the order's row lock.
 */
class PaymentUpdater
{
    private const METHOD_LABELS = [
        'C2P' => 'Pago Móvil C2P',
        'PAGO_MOVIL' => 'Pago Móvil',
        'DEBITO_INMEDIATO' => 'débito inmediato',
        'VPOS' => 'tarjeta',
        'USDT' => 'USDT',
        'COP' => 'pesos colombianos',
    ];

    /**
     * @param AttemptState $state
     * @param OrderActionsInterface $actions
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly AttemptState $state,
        private readonly OrderActionsInterface $actions,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Apply one observation of the payment to the order, under the contract.
     *
     * @param Order $order
     * @param array $observation the contract's observation (status, underpaid, …)
     * @param array $details paymentId, method, amountReceived (all optional)
     * @return array<string, mixed> the contract decision that was applied
     */
    public function apply(Order $order, array $observation, array $details = []): array
    {
        $payment = $order->getPayment();
        $attempt = $this->state->read($payment);
        $stored = $this->state->stored($attempt, $order->getState() === Order::STATE_CANCELED);
        $decision = Contract::decideUpdate($stored, $observation);
        if ($decision['apply'] !== true) {
            return $decision;
        }

        foreach (['paymentId', 'method'] as $key) {
            if (isset($details[$key]) && is_string($details[$key]) && $details[$key] !== '') {
                $attempt[$key] = $details[$key];
            }
        }

        $reportOk = true;
        if ($decision['report'] !== null) {
            try {
                $this->report($order, (string) $decision['report'], $attempt);
            } catch (\Throwable $e) {
                // Left unreported: the next webhook delivery or sweep tries again.
                $reportOk = false;
                $this->logger->error(sprintf(
                    'VEX Pay: could not update order %s (%s): %s',
                    $order->getIncrementId(),
                    $decision['report'],
                    $e->getMessage()
                ));
            }
        }

        if ($decision['followUp'] === 'underpaid' && $stored['followUp'] !== 'underpaid') {
            // phpcs:disable Generic.Files.LineLength.TooLong -- translatable phrases stay on one line
            $this->actions->review($order, (string) __(
                'VEX Pay: the buyer paid less than the order total (received: %1). Check the payment in VEX Pay before shipping.',
                $details['amountReceived'] ?? __('unknown')
            ));
            // phpcs:enable Generic.Files.LineLength.TooLong
        } elseif ($decision['followUp'] === 'paid_after_cancel' && $stored['followUp'] !== 'paid_after_cancel') {
            // phpcs:disable Generic.Files.LineLength.TooLong -- translatable phrases stay on one line
            $this->actions->comment($order, (string) __(
                'VEX Pay: a payment completed after this order was canceled. Decide by hand whether to fulfil it or return the money.'
            ));
            // phpcs:enable Generic.Files.LineLength.TooLong
        }

        $changed = $decision['status'] !== $stored['status'] || ($decision['report'] !== null && $reportOk);
        $next = Contract::nextState($stored, $decision, $reportOk);
        $this->state->write($payment, array_merge($attempt, $next, ['canceled' => $attempt['canceled'] === true]));

        if ($changed) {
            $this->actions->comment($order, $this->statusComment((string) $decision['status'], $attempt));
        }
        $this->actions->save($order);

        return $decision;
    }

    /**
     * Report a contract decision to the Magento order.
     *
     * @param Order $order
     * @param string $report
     * @param array $attempt
     * @return void
     */
    private function report(Order $order, string $report, array $attempt): void
    {
        switch ($report) {
            case 'paid':
                $this->actions->invoice($order, $attempt['paymentId'] ?? null);
                break;
            case 'failed':
                $this->actions->cancel($order);
                break;
            case 'refunded':
                $this->actions->refundOffline($order);
                break;
            default:
                // "pending": the order already waits in Pending payment.
                break;
        }
    }

    /**
     * Order comment: status, VEX Pay payment id and method. Never a bank or processor name.
     *
     * @param string $status
     * @param array $attempt
     * @return string
     */
    private function statusComment(string $status, array $attempt): string
    {
        $labels = [
            'PENDING' => __('payment in process'),
            'COMPLETED' => __('payment completed'),
            'UNDERPAID' => __('payment completed for less than the total'),
            'FAILED' => __('payment failed'),
            'CANCELED' => __('payment canceled or expired'),
            'REVERSED' => __('payment reversed'),
        ];
        $method = (string) ($attempt['method'] ?? '');

        return (string) __(
            'VEX Pay: %1. Payment ID: %2. Method: %3.',
            $labels[$status] ?? $status,
            $attempt['paymentId'] ?? '-',
            self::METHOD_LABELS[$method] ?? ($method !== '' ? $method : '-')
        );
    }
}
