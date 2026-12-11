/**
 * VEX Pay payment module for Magento 2: registers the checkout renderer of the "vexpay" method.
 */
define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push({
        type: 'vexpay',
        component: 'VexPay_Payment/js/view/payment/method-renderer/vexpay'
    });

    return Component.extend({});
});
