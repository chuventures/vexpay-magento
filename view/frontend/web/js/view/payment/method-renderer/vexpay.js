/**
 * VEX Pay payment module for Magento 2: the method in Luma's checkout. No fields of its own; after
 * "Place Order" Magento goes to the success page, which sends a VEX Pay order on to VEX Pay's checkout.
 */
define([
    'Magento_Checkout/js/view/payment/default'
], function (Component) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'VexPay_Payment/payment/vexpay'
        }
    });
});
