<?php
declare(strict_types=1);

namespace VexPay\Payment\Gateway\Config;

use Magento\Payment\Gateway\Config\ValueHandlerInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use VexPay\Payment\Model\RefundService;

/**
 * can_refund: the credit memo offers "Refund" (online) only for payments VEX Pay can reverse;
 * every other VEX Pay payment gets "Refund Offline" only.
 */
class CanRefundHandler implements ValueHandlerInterface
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
    public function handle(array $subject, $storeId = null)
    {
        return $this->refunds->canRefundOnline(SubjectReader::readPayment($subject)->getPayment());
    }
}
