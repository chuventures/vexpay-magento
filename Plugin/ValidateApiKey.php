<?php
declare(strict_types=1);

namespace VexPay\Payment\Plugin;

use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use VexPay\Payment\Model\ApiKeyGuard;

/**
 * Checks a VEX Pay key with VEX Pay before Magento saves it (encrypted).
 */
class ValidateApiKey
{
    /**
     * @param ApiKeyGuard $guard
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly ApiKeyGuard $guard,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Check a VEX Pay key with VEX Pay before Magento saves it.
     *
     * @param Encrypted $subject
     * @return void
     * @throws LocalizedException
     */
    public function beforeBeforeSave(Encrypted $subject): void
    {
        $path = (string) $subject->getPath();
        if (!in_array($path, ApiKeyGuard::PATHS, true)) {
            return;
        }
        $websiteId = null;
        if ($subject->getScope() === ScopeInterface::SCOPE_WEBSITES) {
            $websiteId = (int) $subject->getScopeId();
        } elseif ($subject->getScope() === ScopeInterface::SCOPE_STORES) {
            $websiteId = (int) $this->storeManager->getStore((int) $subject->getScopeId())->getWebsiteId();
        }
        try {
            $this->guard->check($path, $subject->getValue(), $websiteId);
        } catch (\DomainException $e) {
            throw new LocalizedException(__($e->getMessage()));
        }
    }
}
