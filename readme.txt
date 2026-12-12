=== KeyTransact for WooCommerce ===
Contributors: keyinventions
Tags: payments, credit card, payment gateway, woocommerce, zero cost
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept credit and debit cards securely through KeyTransact. Flat 2.7% + 25c or Zero-Cost (customer-paid service fee) processing.

== Description ==

KeyTransact is a US-licensed payment platform that lets WooCommerce stores accept credit and debit cards. Two plans ship out of the box:

* **Flat rate** — 2.7% + 25c per transaction.
* **Zero-Cost** — your business pays 0% to process; a 3.5% service fee is applied to card-paying customers at checkout. Cash and debit-tender customers pay nothing extra.

= Shopper experience =

* First-class checkout card form. No redirect to an off-site hosted page.
* Card data is tokenized inside a KeyTransact-hosted iframe and never touches your WordPress server, so your store stays within PCI SAQ-A scope.
* Dual-pricing surcharge disclosure meets Visa/Mastercard surcharge rules when the Zero-Cost plan is enabled.
* 3-D Secure 2 authentication is handled automatically for cards that require it.

= Merchant experience =

* Real-time refunds from the WooCommerce order screen (full or partial).
* Live webhooks reconcile charge events back to the WooCommerce order: `charge.succeeded` marks the order paid, `charge.failed` marks it failed, `charge.refunded` marks it refunded, `charge.voided` cancels it, and `charge.disputed` moves the order to On-hold with the dispute reason as an order note.
* Separate test / live API keys so you can sandbox integrations before going live.
* HPOS (High-Performance Order Storage) compatible out of the box.
* Compatible with WooCommerce Blocks (new checkout) and the classic shortcode checkout.

= Payment methods supported =

* Visa, Mastercard, American Express, Discover (via your KeyTransact merchant account)
* ACH / bank debit (for merchants with ACH enabled)
* Apple Pay (optional, enabled per merchant)

= Account required =

You need a KeyTransact merchant account to use this plugin. [Sign up at keytransact.com](https://keytransact.com/signup) — onboarding is 5 steps and most US businesses are approved the same day.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/keytransact-for-woocommerce` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Go to WooCommerce -> Settings -> Payments and enable "KeyTransact".
4. Click "Manage" and paste your KeyTransact publishable + secret API keys (find them at [app.keytransact.com -> Developers -> API keys](https://app.keytransact.com/developers)).
5. Paste your Webhook Signing Secret in the same settings screen so inbound webhooks can be verified.
6. Save. The gateway appears at checkout.

== Frequently Asked Questions ==

= Do I need to switch away from another gateway to use KeyTransact? =

No. KeyTransact appears alongside any other gateway you have enabled. Shoppers pick which method they prefer at checkout.

= Is my store PCI compliant? =

Your card data entry happens inside a KeyTransact-hosted iframe, so the card number, CVV, and expiry never pass through your WordPress server. Your store stays within PCI SAQ-A scope, which is the simplest compliance level.

= Does this work with WooCommerce Blocks (the new checkout)? =

Yes. A dedicated block-payment-method integration ships in `assets/js/checkout-block.js` and is registered automatically via `includes/class-keytransact-wc-blocks-support.php` when the Blocks extension is active.

= Where are refunds issued? =

From the WooCommerce order screen. Click "Refund", enter the amount, and the refund posts to KeyTransact immediately. Partial refunds are supported.

= What happens if a charge is disputed? =

KeyTransact fires a `charge.disputed` webhook that this plugin receives, and the WooCommerce order moves to "On-hold" with an order note indicating the dispute reason. You handle the dispute response inside the KeyTransact dashboard.

= Can I use this in test mode? =

Yes. Enable "Test mode" in the gateway settings and use your KeyTransact test API keys. No real money moves.

= Is this GDPR-compliant? =

Yes. KeyTransact signs a DPA with every EU merchant. No cardholder data is stored in your WordPress database; only the KeyTransact charge ID (a pointer) is kept on the order.

== Screenshots ==

1. The gateway appears alongside other payment methods at checkout.
2. KeyTransact-hosted card form with inline validation.
3. Merchant settings page in WooCommerce -> Payments.
4. Refund button posting a refund from the order screen.

== Changelog ==

= 1.2.2 =
* Move the gateway class into its own file (`includes/class-keytransact-wc-gateway.php`) so the main plugin file no longer declares a class, satisfying the `WordPress.Files.FileName` coding-standard rule.
* Replace `json_encode()` with `wp_json_encode()` in the charge, refund, and webhook-error response bodies for consistent WordPress-core JSON handling.

= 1.2.1 =
* Sanitize every field pulled out of the decoded webhook body with the appropriate WordPress function before use.
* Prefix all plugin-owned constants, class and localized-script names with `keytransact_wc_` / `KeyTransact_WC_`.
* Register a real Cart & Checkout Blocks payment-method integration so the gateway renders in the new block-based checkout.
* Handle the `charge.disputed` webhook event: order moves to On-hold with the dispute reason recorded as an order note.
* Fix the Plugin URI header to point at a valid public URL and remove the `Update URI` header (not needed for WordPress.org-hosted plugins).

= 1.2.0 =
* HPOS (custom_order_tables) compatibility declared.
* WooCommerce Blocks compatibility declared and block-payment-method integration shipped.
* WordPress.org readme + License file.
* Updated minimum WordPress to 6.5, minimum PHP to 7.4.

= 1.1.0 =
* Dual-pricing / zero-cost plan supported with Visa/MC-compliant surcharge disclosure.
* Multiple payment-method types per gateway.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.2.2 =
Coding-standard cleanup: gateway class extracted to its own file and `wp_json_encode` used throughout. No behavior changes; safe in-place upgrade.

= 1.2.1 =
Review-round hardening: input sanitization, prefixed names, real Blocks integration, dispute webhook handling. Safe in-place upgrade.

= 1.2.0 =
Adds HPOS compatibility and WooCommerce Blocks checkout support. Safe in-place upgrade; no setting changes required.

== External services ==

This plugin loads JavaScript from the KeyTransact JS SDK host (`js.keytransact.com`) on checkout pages so the hosted card form iframe can be embedded. The iframe collects the shopper's card number, expiry, and CVV; these are sent directly to KeyTransact's PCI DSS Level 1 environment and never pass through your server.

* **Service:** KeyTransact JS SDK and API
* **What's sent:** Shopper card details (via the hosted iframe), the cart total and currency (via your WooCommerce server), the WooCommerce order ID (via your WooCommerce server) and your KeyTransact merchant ID (via your WooCommerce server).
* **When:** On every checkout attempt and on every refund issued from the WooCommerce order screen.
* **Terms of service:** https://keytransact.com/terms
* **Privacy policy:** https://keytransact.com/privacy
