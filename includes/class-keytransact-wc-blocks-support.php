<?php
/**
 * KeyTransact — Cart & Checkout Blocks payment-method integration.
 *
 * Registers the gateway with the WooCommerce Blocks checkout so it appears
 * in the block-based checkout alongside the classic shortcode flow. The
 * tokenization itself still happens in the KeyTransact-hosted iframe; this
 * class only wires the block registry.
 */

if (!defined('ABSPATH')) exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class KeyTransact_WC_Blocks_Support extends AbstractPaymentMethodType {
    protected $name = 'keytransact';

    public function initialize() {
        $this->settings = get_option('woocommerce_keytransact_settings', []);
    }

    public function is_active() {
        return !empty($this->settings['enabled']) && $this->settings['enabled'] === 'yes';
    }

    public function get_payment_method_script_handles() {
        $handle = 'keytransact-wc-blocks';
        wp_register_script(
            $handle,
            KEYTRANSACT_WC_PLUGIN_URL . 'assets/js/checkout-block.js',
            ['wp-element', 'wp-html-entities', 'wc-blocks-registry'],
            KEYTRANSACT_WC_VERSION,
            true
        );
        return [$handle];
    }

    public function get_payment_method_data() {
        $testmode = isset($this->settings['testmode']) && $this->settings['testmode'] === 'yes';
        $pub_key  = $testmode
            ? ($this->settings['test_publishable_key'] ?? '')
            : ($this->settings['live_publishable_key'] ?? '');
        return [
            'title'         => $this->settings['title'] ?? __('Credit / Debit Card', 'keytransact-for-woocommerce'),
            'description'   => $this->settings['description'] ?? __('Pay securely with your card.', 'keytransact-for-woocommerce'),
            'pub_key'       => (string) $pub_key,
            'api_url'       => $testmode ? KEYTRANSACT_WC_SANDBOX_URL : KEYTRANSACT_WC_API_URL,
            'js_url'        => KEYTRANSACT_WC_JS_URL,
            'supports'      => ['products', 'refunds', 'tokenization'],
        ];
    }
}
