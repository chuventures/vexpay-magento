<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Sales\Model\Order;

/**
 * The Magento side effects of a VEX Pay update, kept apart so the decision logic is testable.
 */
interface OrderActionsInterface
{
    /**
     * Paid: invoice the whole order with the VEX Pay payment id as its transaction; order to Processing.
     *
     * @param Order $order
     * @param string|null $paymentId
     * @return void
     */
    public function invoice(Order $order, ?string $paymentId): void;

    /**
     * Failed or expired: cancel the order and release its stock.
     *
     * @param Order $order
     * @return void
     */
    public function cancel(Order $order): void;

    /**
     * Needs a person: order to Payment review with a comment.
     *
     * @param Order $order
     * @param string $comment
     * @return void
     */
    public function review(Order $order, string $comment): void;

    /**
     * Reversed in VEX Pay (not from Magento): an offline credit memo for what is still refundable.
     *
     * @param Order $order
     * @return void
     */
    public function refundOffline(Order $order): void;

    /**
     * Add a comment to the order history.
     *
     * @param Order $order
     * @param string $comment
     * @return void
     */
    public function comment(Order $order, string $comment): void;

    /**
     * Save the order.
     *
     * @param Order $order
     * @return void
     */
    public function save(Order $order): void;
}
