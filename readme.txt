=== Instant Order Message for WooCommerce ===
Contributors: khanmd
Tags: order notification, whatsapp alerts, woocommerce orders, meta cloud api, cod orders
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.2
License: GPLv2 or later

Sends a WhatsApp notification with full order details when a customer places a WooCommerce order.

== What it does ==

1. Customer places an order on your WooCommerce website.
2. The plugin reads the order: order number, customer name, phone, products,
   quantity, total, payment method and delivery address.
3. The plugin sends those details to your WhatsApp number through the
   official Meta WhatsApp Cloud API.
4. Optionally, it also sends an order confirmation to the customer. This
   customer confirmation is included in this free plugin; it only needs its
   own approved Meta template (see "Optional customer template" below).
5. Every success or failure is written in the order notes, so you can check
   what happened. You can resend from the order screen:
   Order actions > Resend WhatsApp notification.

It works with classic checkout and WooCommerce Blocks checkout, and it will
not send the same admin alert twice for one order.

== Important: a plugin alone cannot send WhatsApp messages ==

WhatsApp does not allow websites to send messages directly to a phone number.
You need a WhatsApp Business sender connected to the Meta WhatsApp Cloud API:

- A Meta Business account
- A Meta app with WhatsApp added
- A sender phone number registered to the Cloud API
- The Phone Number ID from Meta
- A permanent System User access token
- An approved Utility message template

WARNING ABOUT NUMBERS:
- Sender number = the business number connected to Meta. Once registered to
  the Cloud API, it stops working in the normal WhatsApp phone app.
- Receiver number = your personal WhatsApp, where the alert arrives.
- Test first with Meta's test number or a second SIM as the sender.
  Do not register your main number until you are sure.

Meta charges per template conversation/message according to its current
WhatsApp pricing. There is no fee for this plugin itself.

Do not run this plugin and another WhatsApp order-alert plugin for the same
orders at the same time, or you will get duplicate messages.

== Installation ==

1. WordPress admin > Plugins > Add New > Upload Plugin.
2. Upload instant-order-message-for-woocommerce.zip and activate it.
3. Go to WooCommerce > Instant Order Message.
4. Enter your receiver WhatsApp number (country code + number, digits only).
5. Enter the Meta Phone Number ID and permanent access token.
6. Enter the approved template name and language.
7. Save, then click "Send test WhatsApp message".
8. Place a test order and check your WhatsApp and the order notes.

== Create this template in Meta ==

In Meta WhatsApp Manager > Message templates > Create template:

- Category: Utility
- Name: new_order_alert
- Language: English (US) / en_US
- Body:

New order #{{1}} received.
Customer: {{2}}
Phone: {{3}}
Items: {{4}}
Total: {{5}}
Payment: {{6}}
Address: {{7}}
Please open WooCommerce to process this order.

The plugin fills the variables in this order:
{{1}} order number
{{2}} customer name
{{3}} customer phone
{{4}} items with quantities
{{5}} order total with currency
{{6}} payment method
{{7}} delivery address

== Chat buyer button template (recommended) ==

To tap once and open the buyer's WhatsApp chat, create this template instead:

- Category: Utility
- Name: new_order_alert_chat
- Language: English (US) / en_US
- Body: same 7-variable body as new_order_alert above.
- Button: Visit website, button text "Chat buyer",
  URL: https://your-site.com/?waon_chat={{1}}
  Sample value for {{1}}: 971500000000
  (Meta blocks direct wa.me button links. The plugin redirects
  ?waon_chat=NUMBER to https://wa.me/NUMBER, opening the buyer chat.)

Then in WooCommerce > Instant Order Message set the admin template name to
new_order_alert_chat and tick "Chat buyer button". The plugin fills the
button with the buyer's phone number (country code included), so tapping
"Chat buyer" in the alert opens a WhatsApp chat with the buyer directly.

== Optional customer template ==

- Category: Utility
- Name: order_confirmation
- Language: English (US) / en_US
- Body:

Hello {{1}}, your order #{{2}} is confirmed.
Items: {{3}}
Total: {{4}}
We will contact you about delivery. Thank you.

Variables: {{1}} customer name, {{2}} order number, {{3}} items, {{4}} total.
The customer's phone number at checkout must include the country code.

== External service disclosure ==

This plugin connects to the official Meta WhatsApp Cloud API
(graph.facebook.com) only when you save your own Meta Phone Number ID and
access token and an order is placed or you click the test button. It sends
the order details listed above to Meta so Meta can deliver the WhatsApp
message to your receiver number. No data is sent anywhere else, and there
is no tracking or phone-home.

Meta terms: https://www.whatsapp.com/legal/business-terms
Meta privacy: https://www.facebook.com/privacy/policy

== Premium add-on ==

This free plugin is complete for one receiver number, including the
optional customer confirmation above. A separate premium add-on (sold
separately, installed as its own plugin) adds: multiple receiver numbers,
order-status alerts (processing / shipped / delivered / cancelled),
delivery-team alerts, an alert log, and priority setup support.

== Changelog ==

= 1.1.2 =
- Renamed for the WordPress.org directory review.
- Fixed a PHP parse error in the settings page that prevented activation.
- Added the WooCommerce plugin dependency header.
- Clarified that customer confirmation is included in the free plugin.

= 1.1.1 =
- Chat buyer button uses a site redirect (?waon_chat=NUMBER -> wa.me)
  because Meta blocks direct wa.me links in template buttons.

= 1.1.0 =
- Optional "Chat buyer" URL button in the admin alert: one tap opens the
  buyer's WhatsApp chat (wa.me link filled with the buyer phone number).
  UAE and Bangladesh local numbers get their country code added.

= 1.0.0 =
- First release: admin WhatsApp alert for every new WooCommerce order,
  optional customer confirmation, test message button, duplicate protection,
  order notes and manual resend.
