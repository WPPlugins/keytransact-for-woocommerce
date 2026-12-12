<?php
/**
 * Plugin Name:       KeyTransact for WooCommerce
 * Plugin URI:        https://keytransact.com/
 * Description:       Accept credit and debit cards securely through KeyTransact. Flat 2.7% + 25c or Zero-Cost (3.5% customer-paid service fee) processing.
 * Version:           1.2.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Requires WC:       7.0
 * Author:            KeyTransact LLC
 * Author URI:        https://keytransact.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keytransact-for-woocommerce
 * Domain Path:       /languages
 */

if (!defined('ABSPATH')) exit;

define('KEYTRANSACT_WC_VERSION',     '1.2.2');
define('KEYTRANSACT_WC_PLUGIN_DIR',  plugin_dir_path(__FILE__));
define('KEYTRANSACT_WC_PLUGIN_URL',  plugin_dir_url(__FILE__));
define('KEYTRANSACT_WC_API_URL',     'https://api.keytransact.com/v1');
define('KEYTRANSACT_WC_SANDBOX_URL', 'https://sandbox.keytransact.com/v1');
define('KEYTRANSACT_WC_JS_URL',      'https://js.keytransact.com/v1/keytransact.js');

// WooCommerce HPOS (High-Performance Order Storage / custom_order_tables)
// compatibility declaration. Ships WC 8.2+ and is now the default on new
// stores, so WP.org submissions must opt-in (or opt-out) explicitly.
// Our gateway reads/writes orders through CRUD ($order->get_meta /
// $order->update_meta_data / $order->save) exclusively, so we are
// compatible.
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
        // Cart & Checkout Blocks compatibility — we register a dedicated
        // block-payment-method integration in assets/js/checkout-block.js.
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'cart_checkout_blocks',
            __FILE__,
            true
        );
    }
});

add_action('plugins_loaded', function () {
    if (!class_exists('WC_Payment_Gateway')) return;

    require_once KEYTRANSACT_WC_PLUGIN_DIR . 'includes/class-keytransact-wc-gateway.php';

    add_filter('woocommerce_payment_gateways', function ($gateways) {
        $gateways[] = 'KeyTransact_WC_Gateway';
        return $gateways;
    });

    // Register the Cart & Checkout Blocks payment-method integration. Fires
    // after the Blocks extension bootstraps; safe no-op on older stores.
    add_action('woocommerce_blocks_loaded', function () {
        if (!class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) {
            return;
        }
        require_once KEYTRANSACT_WC_PLUGIN_DIR . 'includes/class-keytransact-wc-blocks-support.php';
        add_action(
            'woocommerce_blocks_payment_method_type_registration',
            function ($registry) {
                $registry->register(new KeyTransact_WC_Blocks_Support());
            }
        );
    });
});

/**
 * Apply the dual-pricing surcharge as a cart fee when the KeyTransact gateway
 * is the chosen payment method. Runs only when the merchant has enabled the
 * setting; the backend still re-checks during /charges processing.
 */
add_action('woocommerce_cart_calculate_fees', function ($cart) {
    if (is_admin() && !defined('DOING_AJAX')) return;
    $gateways = WC()->payment_gateways()->payment_gateways();
    if (empty($gateways['keytransact'])) return;
    $gw = $gateways['keytransact'];
    if (empty($gw->dual_pricing)) return;

    $chosen = WC()->session ? WC()->session->get('chosen_payment_method') : '';
    if ($chosen !== 'keytransact') return;

    $subtotal = floatval($cart->get_subtotal());
    if ($subtotal <= 0) return;
    $surcharge = round($subtotal * (floatval($gw->surcharge_percent) / 100), 2);
    if ($surcharge > 0) {
        $cart->add_fee($gw->surcharge_label, $surcharge, false);
    }
});
