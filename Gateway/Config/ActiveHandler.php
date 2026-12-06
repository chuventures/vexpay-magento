<?php
declare(strict_types=1);

namespace VexPay\Payment\Gateway\Config;

use Magento\Payment\Gateway\Config\ValueHandlerInterface;
use Magento\Store\Model\StoreManagerInterface;
use VexPay\Payment\Model\Config;

/**
 * "active": VEX Pay is offered only when it is switched on and the website has an API key.
 * Currency and min/max totals are checked by the currency validator and Magento's own checks.
 */
class ActiveHandler implements ValueHandlerInterface
{
    /**
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @inheritDoc
     */
    public function handle(array $subject, $storeId = null)
    {
        try {
            $websiteId = (int) $this->storeManager->getStore($storeId)->getWebsiteId();
        } catch (\Exception $e) {
            return false;
        }

        return $this->config->isActive($websiteId) && $this->config->hasApiKey($websiteId);
    }
}
