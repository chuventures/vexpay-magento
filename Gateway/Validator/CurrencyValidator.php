<?php
declare(strict_types=1);

namespace VexPay\Payment\Gateway\Validator;

use Magento\Payment\Gateway\Validator\AbstractValidator;
use Magento\Payment\Gateway\Validator\ResultInterfaceFactory;
use Magento\Store\Model\StoreManagerInterface;
use VexPay\Payment\Model\Config;

/**
 * Offers VEX Pay only for the currencies the merchant chose (USD, VES).
 */
class CurrencyValidator extends AbstractValidator
{
    /**
     * @param ResultInterfaceFactory $resultFactory
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        ResultInterfaceFactory $resultFactory,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
        parent::__construct($resultFactory);
    }

    /**
     * @inheritDoc
     */
    public function validate(array $validationSubject)
    {
        $websiteId = (int) $this->storeManager->getStore($validationSubject['storeId'] ?? null)->getWebsiteId();
        $ok = $this->config->isCurrencyAllowed((string) ($validationSubject['currency'] ?? ''), $websiteId);

        return $this->createResult($ok, $ok ? [] : [__('Unsupported currency')]);
    }
}
