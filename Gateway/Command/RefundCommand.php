<?php
declare(strict_types=1);

namespace VexPay\Payment\Gateway\Command;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use VexPay\Payment\Model\RefundService;

/**
 * "Refund" (online) on a credit memo: reverse the payment in VEX Pay, or refuse with a message so
 * the credit memo is not saved.
 */
class RefundCommand implements CommandInterface
{
    /**
     * @param RefundService $refunds
     */
    public function __construct(private readonly RefundService $refunds)
    {
    }

    /**
     * @inheritDoc
     */
    public function execute(array $commandSubject)
    {
        $payment = SubjectReader::readPayment($commandSubject)->getPayment();
        $amount = (float) SubjectReader::readAmount($commandSubject);
        $order = $payment->getOrder();
        $creditmemo = $payment->getCreditmemo();
        $invoice = $creditmemo ? $creditmemo->getInvoice() : null;
        $invoiceTotal = (float) ($invoice ? $invoice->getBaseGrandTotal() : $order->getBaseGrandTotal());

        try {
            $websiteId = (int) $order->getStore()->getWebsiteId();
            $result = $this->refunds->refund($payment, $websiteId, $amount, $invoiceTotal);
        } catch (\DomainException $e) {
            throw new LocalizedException(__($e->getMessage()));
        }
        $payment->setTransactionId($payment->getLastTransId() . '-refund');
        $payment->setIsTransactionClosed(true);
        if ($result['reported'] !== 'refunded') {
            $order->addCommentToStatusHistory((string) __(
                'VEX Pay: the refund was requested and is still in process. VEX Pay will confirm it.'
            ));
        }

        return null;
    }
}
