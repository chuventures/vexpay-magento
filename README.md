# VEX Pay for Magento

VEX Pay payment method for Magento Open Source and Adobe Commerce 2.4.7, 2.4.8 and 2.4.9 (PHP 8.2 to 8.5).

[VEX Pay](https://vexpay.app) lets businesses in Venezuela get paid in bolívares and USDT. With this module the buyer pays on VEX Pay's hosted checkout, and the Magento order follows the payment: it is invoiced when the payment is confirmed, canceled when it fails or expires, or sent to payment review when VEX Pay needs a manual check. Credit memos reverse payments that VEX Pay can refund.

> Beta. Try it with a VEX Pay test API key before taking live payments.

## Requirements

- Magento Open Source or Adobe Commerce 2.4.7 to 2.4.9, PHP 8.2 to 8.5
- A VEX Pay account and an API key (create one at https://vexpay.app)

## Install

```bash
composer require vexpay/module-payment
bin/magento module:enable VexPay_Payment
bin/magento setup:upgrade
bin/magento cache:flush
```

Then open **Stores > Configuration > Sales > Payment Methods > VEX Pay**, choose the website, paste your API key and save.

Full guide: https://docs.vexpay.app/magento

## Support

Questions and bug reports: open an issue here, or write to hi@vexpay.app.

This repository is a read-only mirror of the module's source; releases are published from VEX Pay's main repository with a `vX.Y.Z` tag, which Packagist picks up.

## License

MIT. See [LICENSE](LICENSE).
