<?php
declare(strict_types=1);

namespace VexPay\Payment\Model\System\Message;

use Magento\Framework\FlagManager;
use Magento\Framework\Notification\MessageInterface;
use Magento\Store\Model\StoreManagerInterface;
use VexPay\Payment\Model\Config;
use VexPay\Payment\Model\Reconciler;

/**
 * Admin warning when VEX Pay is on and its re-check job hasn't run for an hour: without Magento
 * cron, an order whose webhook was lost would stay in Pending payment.
 */
class CronLate implements MessageInterface
{
    public const LATE_AFTER_SECONDS = 3600;

    /**
     * @param FlagManager $flags
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly FlagManager $flags,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getIdentity()
    {
        return 'vexpay_cron_late';
    }

    /**
     * @inheritDoc
     */
    public function isDisplayed()
    {
        return $this->isLate($this->flags->getFlagData(Reconciler::LAST_RUN_FLAG), time()) && $this->anyWebsiteActive();
    }

    /**
     * Whether the last run is missing or over an hour old.
     *
     * @param mixed $lastRun unix time of the last run, or null when it never ran
     * @param int $now
     * @return bool
     */
    public function isLate($lastRun, int $now): bool
    {
        return !is_numeric($lastRun) || $now - (int) $lastRun > self::LATE_AFTER_SECONDS;
    }

    /**
     * @inheritDoc
     */
    public function getText()
    {
        // phpcs:disable Generic.Files.LineLength.TooLong -- translatable phrases stay on one line
        return (string) __(
            'VEX Pay: the payment re-check has not run for over an hour. Make sure Magento cron (bin/magento cron:run) runs every minute, or orders whose payment update was lost stay in Pending payment.'
        );
        // phpcs:enable Generic.Files.LineLength.TooLong
    }

    /**
     * @inheritDoc
     */
    public function getSeverity()
    {
        return self::SEVERITY_MAJOR;
    }

    /**
     * Whether VEX Pay is on for any website.
     *
     * @return bool
     */
    private function anyWebsiteActive(): bool
    {
        foreach ($this->storeManager->getWebsites() as $website) {
            if ($this->config->isActive((int) $website->getId())) {
                return true;
            }
        }

        return false;
    }
}
