=== HSRC Pay ===
Contributors: hsrcpay
Tags: payments, woocommerce, payment gateway, donations, checkout
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept payments with HSRC Pay: payment buttons on any WordPress site, and a WooCommerce payment method.

== Description ==

HSRC Pay is a payment orchestration platform. This plugin connects your site to your HSRC Pay account.

**On any WordPress site**

* Add the "HSRC Pay payment button" block, or the `[hsrcpay_payment_link id="pml_..."]` shortcode, to sell a product, take a donation or collect a fee with a payment link from your HSRC Pay dashboard.

**With WooCommerce**

* HSRC Pay appears as a payment method in the classic checkout and in the Cart and Checkout blocks.
* Customers pay on the secure HSRC Pay hosted checkout; card data never touches your server.
* Orders are updated from HSRC Pay (on the customer's return and through webhooks).
* Full and partial refunds from the WooCommerce order screen. Refunds made in HSRC Pay appear on the order.
* Compatible with High-Performance Order Storage.

**Secure connection**

You connect the site by approving it in the HSRC Pay dashboard (OAuth). No API key is copied into WordPress, and you can disconnect the site at any time from the plugin or from the dashboard.

== External services ==

This plugin connects to HSRC Pay, the payment service it integrates, operated by Phine Up LLC.

* **Connecting the site:** when an administrator clicks "Connect HSRC Pay", the browser is sent to the HSRC Pay dashboard (https://dashboard.hsrcpay.com) to approve the connection. The site then exchanges the approval for access tokens at https://api.hsrcpay.com, sending the site's address.
* **Payments:** when a customer pays a WooCommerce order, the order total, currency, order id and number, and the site's return addresses are sent to https://api.hsrcpay.com to open a hosted checkout, and the customer is redirected to it. For a signed-in customer, their name, e-mail address, country and user id are sent once to create their customer record. Refunds send the payment id, the amount and the refund reason.
* **Payment buttons:** the button links to https://api.hsrcpay.com/pml/... ; nothing is sent until a visitor clicks it.
* **Webhooks:** the site registers its webhook address at HSRC Pay and receives payment status updates there.

Terms of service: https://hsrcpay.com/terms
Privacy policy: https://hsrcpay.com/privacy

== Installation ==

1. Install and activate the plugin.
2. Go to Settings > HSRC Pay and click "Connect HSRC Pay". Approve the connection in the HSRC Pay dashboard.
3. Choose the account the site uses. For testing, enable test mode and enter the account's sandbox account id.
4. WooCommerce: enable HSRC Pay in WooCommerce > Settings > Payments.

== Frequently Asked Questions ==

= Does my site need HTTPS? =

Yes for webhooks: HSRC Pay only delivers webhooks to https addresses. Without them, orders are still updated when the customer returns from the checkout.

= Are partial refunds supported? =

Yes, when the payment provider that took the payment supports them.

== Changelog ==

= 0.1.0 =
* First release: OAuth connection, payment link block and shortcode, WooCommerce payment method with block checkout, order sync and refunds.
