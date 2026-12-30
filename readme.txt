=== Alta Integrated Checkout for WooCommerce ===
Tags: woocommerce, payment gateway, pix, brazil, checkout
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept credit card (up to 12x) and Pix in WooCommerce through the InfinitePay Integrated Checkout API. Unofficial plugin.

== Description ==

This plugin adds a payment method to WooCommerce that uses the Integrated Checkout API of InfinitePay (a Brazilian payment provider). At checkout the customer is redirected to the secure InfinitePay payment page, pays by credit card (up to 12x) or Pix, and returns to your store. The order is completed after the payment is confirmed with InfinitePay.

**This plugin is independent. It is not developed, endorsed by or affiliated with InfinitePay.** InfinitePay is a trademark of its respective owner. The plugin is compatible with the public InfinitePay Integrated Checkout API.

= Requirements =

* A WooCommerce store using the Brazilian Real (BRL). The minimum order amount is R$ 1.00.
* An InfinitePay merchant account with the **"Habilitar checkout integrado"** (Enable integrated checkout) option turned on in the Checkout settings (app or web account). Without it, InfinitePay refuses to create payment links.
* Your InfiniteTag (the "handle"), without the $ sign. An API Key is optional and only needed for advanced options.

= Features =

* Credit card (up to 12x) and Pix on the InfinitePay payment page.
* Works with the block checkout and the classic checkout. Compatible with HPOS.
* Payment is always verified with InfinitePay (payment_check) before the order is completed.
* Webhook support (HTTPS sites) as a fallback in case the customer does not return to the store.
* Optional, with an API Key: single-use links, link expiration, Pix on/off, installments without fees, Pix and card discounts.
* Customer and shipping data are pre-filled on the payment page (Brazilian Market plugin fields supported).

= Limitations (set by the InfinitePay API) =

* No sandbox: test with a real R$ 1.00 purchase and refund it in the InfinitePay app.
* No transparent checkout, iframe or SDK: the customer pays on the InfinitePay page.
* Refunds and cancellations are done only in the InfinitePay app or web account.
* Webhooks require an HTTPS URL, so they are not sent from a local (HTTP) environment.

== External services ==

This plugin connects to the InfinitePay Integrated Checkout API (https://api.checkout.infinitepay.io) to create the payment link and to verify the payment status.

When a customer chooses this payment method, the plugin sends to InfinitePay: the order items (descriptions and amounts), the order number, the return and webhook URLs, and, when available, the customer's name, email, phone number and shipping address. When the payment is confirmed, the plugin sends the order number, transaction NSU and invoice slug to verify it. The customer is then redirected to the InfinitePay payment page.

This service is provided by CloudWalk Instituição de Pagamento e Serviços Ltda. (InfinitePay): [Terms of use](https://www.infinitepay.io/legal/termos-de-uso) and [Privacy notice](https://www.infinitepay.io/legal/aviso-de-privacidade).

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install the zip in Plugins > Add New > Upload Plugin, then activate it.
2. In InfinitePay (app or web account), turn on "Habilitar checkout integrado" in the Checkout settings.
3. Copy your handle (InfiniteTag without the $). Optionally create an API Key (inchk_...).
4. Go to WooCommerce > Settings > Payments > InfinitePay, fill in the handle, enable the method and save.
5. Make a real R$ 1.00 test purchase and refund it afterwards in the InfinitePay app.

== Frequently Asked Questions ==

= I get "External checkout is not enabled for this merchant" =

Turn on "Habilitar checkout integrado" in your InfinitePay Checkout settings, on the same account as the handle, and check that the handle is exactly your current InfiniteTag without the $.

= Is there a sandbox? =

No. InfinitePay has no sandbox. Use a real purchase of R$ 1.00 and refund it.

= Why is the webhook not sent on my local site? =

InfinitePay requires an HTTPS URL for webhooks. On HTTP/localhost the order is confirmed when the customer returns to the store.

== Changelog ==

= 1.0.0 =
* First release.
