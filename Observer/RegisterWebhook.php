<?php
declare(strict_types=1);

namespace VexPay\Payment\Observer;

use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use VexPay\Payment\Model\Config;
use VexPay\Payment\Model\WebhookRegistrar;

/**
 * After the payment settings are saved: register (or update) each affected website's webhook
 * endpoint with VEX Pay, using that website's key.
 */
class RegisterWebhook implements ObserverInterface
{
    /**
     * @param WebhookRegistrar $registrar
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param ReinitableConfigInterface $appConfig
     * @param ManagerInterface $messages
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly WebhookRegistrar $registrar,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly ReinitableConfigInterface $appConfig,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute(Observer $observer)
    {
        $changed = (array) $observer->getEvent()->getData('changed_paths');
        $ours = array_filter($changed, static fn ($p) => str_starts_with((string) $p, Config::PATH_PREFIX));
        if ($changed !== [] && $ours === []) {
            return;
        }
        $website = (string) $observer->getEvent()->getData('website');
        $websites = $website !== ''
            ? [$this->storeManager->getWebsite($website)]
            : $this->storeManager->getWebsites();

        foreach ($websites as $site) {
            $websiteId = (int) $site->getId();
            if (!$this->config->isActive($websiteId) || !$this->config->hasApiKey($websiteId)) {
                continue;
            }
            $store = $site->getDefaultStore();
            if ($store === null) {
                continue;
            }
            $baseUrl = (string) $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, true);
            try {
                $result = $this->registrar->register($websiteId, $baseUrl);
                if ($result === WebhookRegistrar::RESULT_SKIPPED_LOCAL) {
                    // phpcs:disable Generic.Files.LineLength.TooLong -- translatable phrases stay on one line
                    $this->messages->addNoticeMessage((string) __(
                        'VEX Pay: %1 is a local address, so VEX Pay can not send it payment updates. The webhook will be registered when you save the settings on a public address.',
                        $baseUrl
                    ));
                    // phpcs:enable Generic.Files.LineLength.TooLong
                }
            } catch (\Throwable $e) {
                $this->logger->error('VEX Pay webhook registration failed: ' . $e->getMessage());
                // phpcs:disable Generic.Files.LineLength.TooLong -- translatable phrases stay on one line
                $this->messages->addErrorMessage((string) __(
                    'VEX Pay: the payment-updates webhook could not be registered for %1. Save the settings again in a few minutes.',
                    $site->getName()
                ));
                // phpcs:enable Generic.Files.LineLength.TooLong
            }
        }
        $this->appConfig->reinit();
    }
}
