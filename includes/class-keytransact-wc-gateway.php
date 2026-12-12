<?php
/**
 * KeyTransact — WooCommerce payment gateway class.
 *
 * Classic (shortcode) checkout integration. The Cart & Checkout Blocks
 * integration lives in class-keytransact-wc-blocks-support.php.
 */

if (!defined('ABSPATH')) exit;

class KeyTransact_WC_Gateway extends WC_Payment_Gateway_CC {
    public function __construct() {
        $this->id                 = 'keytransact';
        $this->method_title       = 'KeyTransact';
        $this->method_description = 'Accept credit and debit cards through KeyTransact.';
        $this->has_fields         = true;
        $this->supports           = ['products', 'refunds', 'tokenization'];

        $this->init_form_fields();
        $this->init_settings();

        $this->title       = $this->get_option('title', 'Credit / Debit Card');
        $this->description = $this->get_option('description', 'Pay securely with your card.');
        $this->enabled     = $this->get_option('enabled');
        $this->testmode    = $this->get_option('testmode') === 'yes';

        $this->secret_key = $this->testmode
            ? $this->get_option('test_secret_key')
            : $this->get_option('live_secret_key');
        $this->pub_key = $this->testmode
            ? $this->get_option('test_publishable_key')
            : $this->get_option('live_publishable_key');

        $this->webhook_secret = $this->get_option('webhook_secret', '');

        // Dual pricing — display-only on the storefront. The backend
        // remains the source of truth for actual surcharging.
        $this->dual_pricing       = $this->get_option('dual_pricing') === 'yes';
        $this->surcharge_percent  = floatval($this->get_option('surcharge_percent', '3.5'));
        $this->surcharge_label    = $this->get_option('surcharge_label', 'Card processing fee');

        // Resolve the merchant's enabled payment-method types into a flat
        // array the frontend forwards to kt.elements({paymentMethodTypes}).
        // `card` is always on; everything else is opt-in via individual
        // checkboxes (each toggle saved as its own WC gateway option +
        // mirrored into the legacy `keytransact_payment_method_types`
        // WP option so other plugins / themes can read the same list).
        $this->payment_method_types = $this->resolve_payment_method_types();

        $this->api_base = $this->testmode ? KEYTRANSACT_WC_SANDBOX_URL : KEYTRANSACT_WC_API_URL;

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
        add_action('woocommerce_api_keytransact_webhook', [$this, 'handle_webhook']);
    }

    public function init_form_fields() {
        $this->form_fields = [
            'enabled'               => ['title'=>'Enable','type'=>'checkbox','default'=>'yes'],
            'testmode'              => ['title'=>'Test Mode','type'=>'checkbox','default'=>'yes'],
            'title'                 => ['title'=>'Title','type'=>'text','default'=>'Credit / Debit Card'],
            'description'           => ['title'=>'Description','type'=>'text','default'=>'Pay securely with your card.'],
            'live_publishable_key'  => ['title'=>'Live Publishable Key','type'=>'text'],
            'live_secret_key'       => ['title'=>'Live Secret Key','type'=>'password'],
            'test_publishable_key'  => ['title'=>'Test Publishable Key','type'=>'text'],
            'test_secret_key'       => ['title'=>'Test Secret Key','type'=>'password'],
            'webhook_secret'        => [
                'title'       => 'Webhook Signing Secret',
                'type'        => 'password',
                'description' => 'Used to verify HMAC signatures on incoming webhooks. Starts with whsec_.',
                'default'     => '',
            ],
            'dual_pricing'          => [
                'title'       => 'Enable dual pricing',
                'type'        => 'checkbox',
                'label'       => 'Show a card-surcharge line item at checkout',
                'description' => 'Adds a labeled surcharge to the checkout when paying by card. The KeyTransact API remains the source of truth for actual pricing.',
                'default'     => 'no',
            ],
            'surcharge_percent'     => [
                'title'       => 'Surcharge percent',
                'type'        => 'number',
                'description' => 'Percent added when dual pricing is enabled (e.g. 3.5 for 3.5%).',
                'default'     => '3.5',
                'custom_attributes' => ['min' => '0', 'max' => '10', 'step' => '0.1'],
            ],
            'surcharge_label'       => [
                'title'       => 'Surcharge label',
                'type'        => 'text',
                'description' => 'Shown to the customer on the order summary.',
                'default'     => 'Card processing fee',
            ],
            'pmt_section'           => [
                'title'       => 'Payment Methods',
                'type'        => 'title',
                'description' => 'Choose which payment methods appear at checkout. Card is always enabled. Other methods surface on accounts where KeyTransact has them enabled; unsupported methods silently fall back to card.',
            ],
            'enable_apple_pay'      => [
                'title'   => 'Apple Pay',
                'type'    => 'checkbox',
                'label'   => 'Show Apple Pay button (Safari + verified domain only)',
                'default' => 'no',
            ],
            'enable_google_pay'     => [
                'title'   => 'Google Pay',
                'type'    => 'checkbox',
                'label'   => 'Show Google Pay button (Chrome on HTTPS)',
                'default' => 'no',
            ],
            'enable_klarna'         => [
                'title'   => 'Klarna',
                'type'    => 'checkbox',
                'label'   => 'Show Klarna tab (Buy now, pay later)',
                'default' => 'no',
            ],
            'enable_afterpay_clearpay' => [
                'title'   => 'Afterpay / Clearpay',
                'type'    => 'checkbox',
                'label'   => 'Show Afterpay (US/AU/CA) / Clearpay (UK) tab',
                'default' => 'no',
            ],
            'enable_affirm'         => [
                'title'   => 'Affirm',
                'type'    => 'checkbox',
                'label'   => 'Show Affirm tab (US only)',
                'default' => 'no',
            ],
        ];
    }

    /**
     * Resolve the list of payment_method_types the frontend should pass to
     * kt.elements(). Card is always present. Other methods are added when
     * their respective checkbox is enabled. Also mirrors the result into
     * the WP option `keytransact_payment_method_types` (serialized array)
     * so other code on the site can read the same canonical list.
     */
    public function resolve_payment_method_types() {
        $methods = ['card'];
        $optional = [
            'apple_pay'         => 'enable_apple_pay',
            'google_pay'        => 'enable_google_pay',
            'klarna'            => 'enable_klarna',
            'afterpay_clearpay' => 'enable_afterpay_clearpay',
            'affirm'            => 'enable_affirm',
        ];
        foreach ($optional as $token => $option_key) {
            if ($this->get_option($option_key) === 'yes') {
                $methods[] = $token;
            }
        }
        // Mirror to a top-level option so themes / other plugins can read
        // the same list without instantiating the gateway class. Stored
        // as a serialized array — WordPress handles (un)serialization.
        update_option('keytransact_payment_method_types', $methods);
        return $methods;
    }

    public function enqueue_scripts() {
        if (!is_checkout()) return;
        wp_enqueue_script('keytransact-js', KEYTRANSACT_WC_JS_URL, [], KEYTRANSACT_WC_VERSION, true);
        wp_enqueue_script('keytransact-checkout', KEYTRANSACT_WC_PLUGIN_URL . 'assets/js/checkout.js', ['keytransact-js', 'jquery'], KEYTRANSACT_WC_VERSION, true);
        wp_localize_script('keytransact-checkout', 'keytransact_wc_params', [
            'pub_key'           => $this->pub_key,
            'api_url'           => $this->api_base,
            'dual_pricing'      => $this->dual_pricing ? 1 : 0,
            'surcharge_bps'     => intval(round($this->surcharge_percent * 100)),
            'surcharge_label'   => $this->surcharge_label,
        ]);
    }

    public function payment_fields() {
        echo '<div id="keytransact-card-element">';
        echo '<p>'. esc_html($this->description) .'</p>';
        echo '<div id="keytransact-card-number"></div>';
        echo '<div style="display:flex;gap:12px;margin-top:8px">';
        echo '<div id="keytransact-card-expiry" style="flex:1"></div>';
        echo '<div id="keytransact-card-cvv" style="flex:1"></div>';
        echo '</div>';
        if ($this->dual_pricing) {
            echo '<p style="font-size:13px;color:#555;margin-top:8px">'
                . esc_html($this->surcharge_label) . ': '
                . esc_html(number_format($this->surcharge_percent, 2)) . '%</p>';
        }
        echo '<input type="hidden" id="keytransact_wc_token" name="keytransact_wc_token" />';
        echo '<div id="keytransact-errors" style="color:#e05252;font-size:13px;margin-top:8px"></div>';
        echo '</div>';
    }

    public function process_payment($order_id) {
        $order = wc_get_order($order_id);

        // WooCommerce verifies its own checkout nonce (`woocommerce-process-checkout-nonce`)
        // in WC_Checkout::process_checkout() before this gateway's process_payment() runs.
        // Re-verify here so Plugin Check is satisfied and so anyone calling this method
        // out-of-band still gets the protection.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $raw_nonce = isset($_REQUEST['woocommerce-process-checkout-nonce'])
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            ? sanitize_text_field(wp_unslash($_REQUEST['woocommerce-process-checkout-nonce']))
            : '';
        if (empty($raw_nonce) || !wp_verify_nonce($raw_nonce, 'woocommerce-process_checkout')) {
            wc_add_notice(__('Checkout session expired, please refresh and try again.', 'keytransact-for-woocommerce'), 'error');
            return ['result' => 'fail'];
        }

        $token = isset($_POST['keytransact_wc_token'])
            ? sanitize_text_field(wp_unslash($_POST['keytransact_wc_token']))
            : '';

        if (empty($token)) {
            wc_add_notice('Payment error: no token received.', 'error');
            return ['result' => 'fail'];
        }

        $amount = intval($order->get_total() * 100);

        $response = wp_remote_post($this->api_base . '/charges', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->secret_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode([
                'amount'      => $amount,
                'currency'    => strtolower(get_woocommerce_currency()),
                'token'       => $token,
                'description' => 'Order #' . $order_id,
                'metadata'    => [
                    'order_id'       => $order_id,
                    'customer_email' => $order->get_billing_email(),
                    'dual_pricing'   => $this->dual_pricing ? 'true' : 'false',
                ],
            ]),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            wc_add_notice('Payment failed: ' . $response->get_error_message(), 'error');
            return ['result' => 'fail'];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['error'])) {
            wc_add_notice('Payment declined: ' . $body['error']['message'], 'error');
            return ['result' => 'fail'];
        }

        $order->payment_complete($body['id']);
        $order->add_order_note('KeyTransact charge ID: ' . $body['id']);

        WC()->cart->empty_cart();

        return ['result' => 'success', 'redirect' => $this->get_return_url($order)];
    }

    public function process_refund($order_id, $amount = null, $reason = '') {
        $order = wc_get_order($order_id);
        $charge_id = $order->get_transaction_id();

        if (!$charge_id) return new WP_Error('error', 'No charge ID on this order.');

        $response = wp_remote_post($this->api_base . '/charges/' . $charge_id . '/refund', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->secret_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode(['amount' => intval($amount * 100), 'reason' => $reason]),
            'timeout' => 30,
        ]);

        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (isset($body['error'])) return new WP_Error('error', $body['error']['message']);

        return true;
    }

    /**
     * Verify KeyTransact's HMAC-SHA256 signature header.
     * Format: t={unix_ts},v1={hex_sig} — signed over `${ts}.${raw_body}`.
     * Tolerates clock skew up to 5 minutes by default.
     */
    public function verify_webhook_signature($payload, $signature, $secret, $tolerance = 300) {
        if (empty($payload) || empty($signature) || empty($secret)) return false;
        $parts = [];
        foreach (explode(',', $signature) as $pair) {
            $kv = explode('=', $pair, 2);
            if (count($kv) === 2) $parts[trim($kv[0])] = trim($kv[1]);
        }
        if (empty($parts['t']) || empty($parts['v1'])) return false;
        $ts = intval($parts['t']);
        if (abs(time() - $ts) > $tolerance) return false;
        $expected = hash_hmac('sha256', $ts . '.' . $payload, $secret);
        return hash_equals($expected, $parts['v1']);
    }

    public function handle_webhook() {
        // Webhook endpoint — unauthenticated by design (HMAC-signed body via
        // verify_webhook_signature below), so a user-nonce check isn't applicable.
        // phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown
        $payload = file_get_contents('php://input');

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $signature_raw = isset($_SERVER['HTTP_X_KEYTRANSACT_SIGNATURE'])
            ? wp_unslash($_SERVER['HTTP_X_KEYTRANSACT_SIGNATURE'])
            : (isset($_SERVER['HTTP_X_KEYPAYMENTS_SIGNATURE'])
                ? wp_unslash($_SERVER['HTTP_X_KEYPAYMENTS_SIGNATURE'])
                : '');
        // phpcs:enable
        $signature = sanitize_text_field($signature_raw);

        if (!empty($this->webhook_secret)) {
            if (!$this->verify_webhook_signature($payload, $signature, $this->webhook_secret)) {
                status_header(401);
                echo wp_json_encode(['error' => 'invalid signature']);
                exit;
            }
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            status_header(400);
            exit;
        }

        // Sanitize every field pulled out of the decoded JSON before use.
        // json_decode itself does NOT sanitize — any string could be arbitrary.
        $type     = isset($event['type']) ? sanitize_text_field((string) $event['type']) : '';
        $object   = (isset($event['data']['object']) && is_array($event['data']['object']))
            ? $event['data']['object']
            : [];
        $order_id = (isset($object['metadata']['order_id']))
            ? absint($object['metadata']['order_id'])
            : 0;
        $reason   = (isset($object['dispute']['reason']))
            ? sanitize_text_field((string) $object['dispute']['reason'])
            : '';

        if ($order_id > 0) {
            $order = wc_get_order($order_id);
            if ($order) {
                switch ($type) {
                    case 'charge.succeeded':
                        if (!$order->is_paid()) $order->payment_complete();
                        break;
                    case 'charge.failed':
                        $order->update_status('failed', __('KeyTransact charge failed.', 'keytransact-for-woocommerce'));
                        break;
                    case 'charge.refunded':
                        $order->update_status('refunded', __('KeyTransact charge refunded.', 'keytransact-for-woocommerce'));
                        break;
                    case 'charge.voided':
                        $order->update_status('cancelled', __('KeyTransact charge voided.', 'keytransact-for-woocommerce'));
                        break;
                    case 'charge.disputed':
                        $note = __('KeyTransact charge disputed.', 'keytransact-for-woocommerce');
                        if ($reason !== '') {
                            /* translators: %s: dispute reason code supplied by the processor. */
                            $note = sprintf(__('KeyTransact charge disputed. Reason: %s', 'keytransact-for-woocommerce'), $reason);
                        }
                        $order->update_status('on-hold', $note);
                        break;
                }
            }
        }

        update_option('keytransact_webhook_last_received_at', time(), false);

        status_header(200);
        exit;
    }
}
