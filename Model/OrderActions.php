<?php
declare(strict_types=1);

namespace VexPay\Payment\Model;

use Magento\Framework\DB\TransactionFactory;
use Magento\Sales\Api\CreditmemoManagementInterface;
use Magento\Sales\Api\Data\TransactionInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\CreditmemoFactory;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Service\InvoiceService;
use Psr\Log\LoggerInterface;

/**
 * Magento side effects of VEX Pay updates, through Magento's own services (no SQL).
 */
class OrderActions implements OrderActionsInterface
{
    /** Set on a credit memo the module creates itself, so no "refund by hand" note is added. */
    public const EXTERNAL_REVERSAL_FLAG = 'vexpay_external_reversal';

    /**
     * @param InvoiceService $invoiceService
     * @param TransactionFactory $transactionFactory
     * @param OrderRepositoryInterface $orderRepository
     * @param CreditmemoFactory $creditmemoFactory
     * @param CreditmemoManagementInterface $creditmemoManagement
     * @param OrderSender $orderSender
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly InvoiceService $invoiceService,
        private readonly TransactionFactory $transactionFactory,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly CreditmemoFactory $creditmemoFactory,
        private readonly CreditmemoManagementInterface $creditmemoManagement,
        private readonly OrderSender $orderSender,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function invoice(Order $order, ?string $paymentId): void
    {
        if (!$order->canInvoice()) {
            return;
        }
        $invoice = $this->invoiceService->prepareInvoice($order);
        // VEX Pay already took the money: register it as captured, with the payment id as the
        // transaction so an online credit memo can refer to it.
        $invoice->setRequestedCaptureCase(Invoice::CAPTURE_OFFLINE);
        if ($paymentId !== null && $paymentId !== '') {
            $invoice->setTransactionId($paymentId);
            $order->getPayment()->setTransactionId($paymentId)->setLastTransId($paymentId);
        }
        // register() with an offline capture also marks the invoice paid.
        $invoice->register();
        $order->setState(Order::STATE_PROCESSING)
            ->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_PROCESSING));
        $save = $this->transactionFactory->create()->addObject($invoice)->addObject($order);
        if ($paymentId !== null && $paymentId !== '') {
            // A capture transaction for the payment: without one, Magento replaces any refund error with
            // "If the invoice was created offline, try creating an offline credit memo".
            $capture = $order->getPayment()->addTransaction(TransactionInterface::TYPE_CAPTURE, $invoice, true);
            if ($capture !== null) {
                $save->addObject($capture);
            }
        }
        $save->save();

        try {
            // The confirmation e-mail waits for the payment (see InitializeCommand).
            if (!$order->getEmailSent()) {
                $order->setCanSendNewEmailFlag(true);
                $this->orderSender->send($order);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('VEX Pay: order e-mail not sent: ' . $e->getMessage());
        }
    }

    /**
     * @inheritDoc
     */
    public function cancel(Order $order): void
    {
        if ($order->canCancel()) {
            // Order::cancel() dispatches order_cancel_after, which returns the stock.
            $order->cancel();
        }
    }

    /**
     * @inheritDoc
     */
    public function review(Order $order, string $comment): void
    {
        $order->setState(Order::STATE_PAYMENT_REVIEW)
            ->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_PAYMENT_REVIEW));
        $order->addCommentToStatusHistory($comment);
    }

    /**
     * @inheritDoc
     */
    public function refundOffline(Order $order): void
    {
        if (!$order->canCreditmemo()) {
            return;
        }
        $creditmemo = $this->creditmemoFactory->createByOrder($order);
        $creditmemo->setData(self::EXTERNAL_REVERSAL_FLAG, true);
        $creditmemo->addComment((string) __('Reversed in VEX Pay, outside Magento.'));
        $this->creditmemoManagement->refund($creditmemo, true);
    }

    /**
     * @inheritDoc
     */
    public function comment(Order $order, string $comment): void
    {
        $order->addCommentToStatusHistory($comment);
    }

    /**
     * @inheritDoc
     */
    public function save(Order $order): void
    {
        $this->orderRepository->save($order);
    }
}
