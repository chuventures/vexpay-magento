<?php
/**
 * VEX Pay payment module for Magento 2.
 */
declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(ComponentRegistrar::MODULE, 'VexPay_Payment', __DIR__);
