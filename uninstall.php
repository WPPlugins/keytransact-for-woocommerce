<?php
/**
 * Fires when the merchant deletes this plugin from the WordPress admin.
 * We remove our gateway settings so a fresh reinstall starts clean, but
 * we deliberately DO NOT touch:
 *   - WooCommerce orders or order meta (your sales history belongs to you)
 *   - WooCommerce customer tokens (your shoppers' saved cards belong to
 *     them; they'll re-enter on their next charge if the merchant comes
 *     back to KeyTransact)
 *
 * That split follows the WP.org guideline "deactivation does not delete
 * data; uninstall deletes only plugin-owned data."
 */

if (!defined('WP_UNINSTALL_PLUGIN')) exit;

delete_option('woocommerce_keytransact_settings');
delete_option('keytransact_webhook_last_received_at');
delete_option('keytransact_payment_method_types');
