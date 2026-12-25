=== Vorgio for WooCommerce ===
Contributors: vorgio
Tags: woocommerce, invoice, e-rechnung, xrechnung, zugferd
Requires at least: 6.4
Tested up to: 7.2
Stable tag: 1.1.0
Requires PHP: 8.2
WC requires at least: 8.0
WC tested up to: 11.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Pay by invoice (Kauf auf Rechnung) for WooCommerce: Vorgio issues a numbered invoice at checkout and emails it to your customer in German or English.

== Description ==

Vorgio for WooCommerce adds a "Pay by invoice (Vorgio)" payment method to WooCommerce, the German "Kauf auf Rechnung". When a customer chooses it at checkout, the plugin:

* Calls the Vorgio API server-to-server to find-or-create the customer (keyed on the WooCommerce customer ID),
* Issues a numbered invoice from the order's line items,
* Sends the invoice to the customer by email, in German or English,
* Moves the order to **on-hold** until Vorgio confirms send and (optionally) payment via webhooks.

The payment method works in the classic checkout and in the block-based Cart and Checkout. Both create the invoice the same way, one invoice per order.

You configure the **fulfilment trigger**: either `invoice.sent` (you trust pay-by-invoice and ship when the invoice is out) or `invoice.paid` (you ship only after the invoice is marked paid in Vorgio).

The webhooks change the order as follows:

* `invoice.sent` moves the order to the configured status when the fulfilment trigger is "On invoice sent"; otherwise it adds an order note.
* `invoice.paid` marks the order paid and moves it to the configured status, unless it is already `processing` or `completed`.
* `invoice.cancelled` (the invoice was cancelled with a cancellation invoice in Vorgio) moves an order that is still `on-hold` or `pending` to `cancelled`. An order in any other status, such as `processing` or `completed`, keeps its status and only gets a private order note; refunds stay with you.
* `invoice.reminder_sent` adds a private order note that Vorgio sent a payment reminder, with the new pay-by date when Vorgio sends one. Nothing else changes.

The plugin never sends your Vorgio API token to the browser. All API calls run server-side, and the token is stored only in the gateway settings in your WordPress database.

The plugin's interface is available in English and in German (formal "Sie", also for sites set to German (Austria) or German (Switzerland)).

== Installation ==

1. In **Plugins → Add New Plugin**, search for "Vorgio" and click **Install Now** on **Vorgio for WooCommerce**. Without access to the plugin directory, upload the plugin ZIP from the GitHub release through **Plugins → Add New Plugin → Upload Plugin** instead, or extract it to `wp-content/plugins/vorgio-for-woocommerce`.
2. Activate **Vorgio for WooCommerce**.
3. In **WooCommerce → Settings → Payments**, enable **Pay by invoice (Vorgio)** and click **Manage**.
4. Paste your Vorgio API token (`act_…`) and webhook secret. Pick a fulfilment trigger and default language.
5. In Vorgio, register a webhook endpoint pointing at `https://your-shop.example/wp-json/vorgio/v1/webhook` and subscribe to `invoice.sent`, `invoice.paid`, `invoice.cancelled` and `invoice.reminder_sent`.

== Frequently Asked Questions ==

= Is this buy-now-pay-later with a payment guarantee? =

No. Vorgio is not a buy-now-pay-later or factoring provider. It does not check your customer's creditworthiness, does not buy the invoice and does not pay you in advance or guarantee payment. Vorgio issues and sends the invoice for you; your customer pays it as stated on the invoice, and the risk of non-payment stays with you, as with any sale on account. Vorgio can send payment reminders, and the order is marked paid once the invoice is marked paid in Vorgio. Use the fulfilment trigger "On invoice paid" if you want to ship only after payment.

= Where do I get an API token? =

In your Vorgio team settings, create an API token using the **Shop checkout (one-shot)** preset. It grants `checkouts:write` for the checkout, `invoices:read` and `invoices:cancel` for cleaning up after a failed order, `invoices:mark-paid` and `webhooks:manage`.

= Does the plugin store sensitive customer data? =

Customer name, address, and email are forwarded to Vorgio so the invoice can be issued (see "External services" below). The plugin saves the Vorgio invoice ID, number and link and a few technical IDs as WooCommerce order meta. After a failed attempt, the order also keeps a copy of the data sent to Vorgio, including name, address and email, so that a retry cannot create a second invoice; it is deleted once the invoice is on the order.

= What happens if Vorgio is unreachable at checkout? =

The order is held with status `failed` and a structured note describing the error. The customer sees a friendly retry message. If the request may have reached Vorgio before the connection broke, the plugin checks 15 minutes later whether Vorgio created an invoice for the order; if the order is still failed by then, it cancels that invoice (Vorgio issues a Stornorechnung) and notes it on the order. A paid invoice is never cancelled; an order note asks you to check it in Vorgio instead. The API token needs the `invoices:read` and `invoices:cancel` abilities for this, which the **Shop checkout (one-shot)** preset grants; without it, an order note asks you to cancel the invoice in Vorgio by hand.

= Does it work with the block-based checkout? =

Yes. "Pay by invoice (Vorgio)" appears in the Checkout block as well as in the classic checkout, with the title and description from the gateway settings. The order goes through the same code in both, so the invoice and the rules for currencies and tax rates are identical.

= Which Vorgio plan do I need? =

The Free plan includes 5 invoices per month and 10 clients, and every guest order counts as a new client, so it is only suitable for trying things out. The paid plans have no limit on either. When a limit is reached, the order fails with an order note and no invoice is issued; the plugin does not warn you beforehand, so check your plan before you enable the payment method.

= What happens when I cancel or refund an order? =

Nothing in Vorgio: cancellations and refunds in WooCommerce do not reach the invoice, and the plugin does not send money back. Cancel the invoice in Vorgio first ("View in Vorgio" on the order); Vorgio issues a cancellation invoice, and an order still `on-hold` or `pending` moves to `cancelled` by itself. If the customer has paid, transfer the money back yourself and record the refund in WooCommerce. Vorgio cannot issue a partial credit: for a partial refund, cancel the invoice and create a new one in Vorgio for the items the customer keeps.

= How are the API token and the webhook secret stored? =

Unencrypted in the gateway settings in your WordPress database. They are never sent to the browser and never logged, and deleting the plugin removes them. Keep database backups confidential; if one has leaked, revoke the token and rotate the webhook secret in Vorgio.

= Which tax rates does the plugin support? =

Any number per order, for example products at 7 % and 19 % with untaxed shipping. With WooCommerce taxes on, the rates come from the order's own tax lines, the invoice shows the VAT per rate, and a coupon becomes one discount position per rate. Not supported are a line with several taxes at once (compound taxes), a rate the order records no percentage for and, on an order with several rates, a rate with more than two decimals or a negative fee that exceeds the items at its rate or that WooCommerce spreads over several rates: such a cart is not offered Pay by invoice at checkout, and such an order is refused with an order note. With WooCommerce taxes off, the setting "Fallback tax rate (%)" (default 19 %) is used and prices are read as including tax at that rate. If your Vorgio team is a Kleinunternehmer (no VAT), Vorgio drops the VAT from the invoice: switch WooCommerce taxes off and set "Fallback tax rate (%)" to 0. An invoice whose total still differs from the order total is kept, and the order stays on-hold with a private order note naming both totals. Vorgio issues invoices in EUR only: a cart in another currency is not offered Pay by invoice, and an order in another currency is refused with an order note.

== External services ==

This plugin connects to the Vorgio API, run by Vorgio at `https://vorgio.app` (or the base URL set in the gateway settings). Vorgio issues the invoice, emails it to your customer and reports back on it. Without this service the payment method cannot work. All calls run from your server; the customer's browser never talks to Vorgio, and nothing is sent on activation or while the gateway has no API token.

The plugin calls Vorgio in two situations:

* **At checkout**, when a customer places an order with "Pay by invoice (Vorgio)", and again when that checkout is retried. One request creates the customer, issues the invoice and sends it. It contains: the billing name and company, billing address (street, address line 2, postcode, city, country) and billing email; the invoice language (German or English); the WooCommerce customer ID (the order ID for guests); the order number, order ID, the ID of the checkout attempt and currency; the line items, shipping and fees with name, quantity and net amount, plus any discount; the tax rates and payment term; the email subject and text from the gateway settings, with order number, site name and customer name filled in; and the plugin version.
* **When a failed order is cleaned up**: if the answer to a checkout request was lost and the order is still failed 15 minutes later (retried once an hour later if Vorgio cannot be reached), the plugin asks Vorgio for the invoices that checkout attempt created, by WooCommerce order ID and the attempt's ID, and cancels each unpaid one it finds. The cancellation carries the Vorgio invoice ID and a reason naming the order number.

Vorgio also calls your shop: it sends the `invoice.*` webhooks to `/wp-json/vorgio/v1/webhook`, signed with your webhook secret.

Vorgio terms of service: https://vorgio.app/agb
Vorgio privacy policy: https://vorgio.app/datenschutz

== Screenshots ==

1. The gateway settings under WooCommerce → Settings → Payments: API token, webhook secret, fulfilment trigger and invoice email.
2. "Pay by invoice (Vorgio)" in the block-based Checkout.
3. "Pay by invoice (Vorgio)" in the classic checkout.
4. The order screen with the Vorgio invoice number, the "View in Vorgio" link and the order notes the webhooks add.

== Changelog ==

= 1.1.0 =

* New: Orders with several tax rates, for example products at 7 % and 19 % or taxed products with untaxed shipping, are offered Pay by invoice and invoiced at the order total. Each position carries its own rate, and a coupon becomes one discount position per rate. Orders on one rate are sent as before.
* New: The German translation also loads on sites set to German (Austria) or German (Switzerland), in both Swiss variants. Until now these sites showed the plugin in English.
* Changed: Pay by invoice is still not offered for a cart whose taxes an invoice cannot show, and such an order is refused with an order note that names the reasons: a line taxed at several rates at once or only in part, a rate that is unknown or has more than two decimals, or deductions that exceed the items at their rate.
* Fix: The order note about a payment reminder shows the pay-by date in the site's date format and language instead of `2027-01-15`.

= 1.0.3 =

* Removed: the setting "Sender name override". It never had an effect: Vorgio sends the invoice email under the name of your Vorgio team.
* Fix: the API token tooltip names the preset that exists in Vorgio, "Shop checkout (one-shot)", and the webhook secret tooltip says how to get a new secret when the old one is lost.
* Fix: the descriptions of "Default invoice language" and "Debug logging" say what the settings do: the language also applies to customers whose language is neither German nor English, and the log gets successful checkouts and ignored webhooks, not every API request.

= 1.0.2 =

* Fix: the clean-up after a failed order cancels only the invoice of that order's own lost checkout attempt. Earlier versions looked invoices up by WooCommerce order ID alone, so after a shop reset or restore, or with two shops on one Vorgio team, they could cancel invoices of other orders with the same order ID, paid ones included. Each new invoice now carries the ID of its checkout attempt, and the clean-up cancels an invoice only when both IDs match. Invoices created before 1.0.2 do not carry it and are never cancelled by the clean-up.
* Fix: the clean-up never cancels a paid invoice. If the customer has already paid the invoice of a failed order, an order note asks you to check it in Vorgio and complete or refund the order by hand.
* Fix: a checkout attempt that started before the update to 1.0.2 and whose answer was lost is no longer cleaned up automatically: its invoice cannot be told apart from those of other orders. The order gets a note asking you to check in Vorgio whether it has an open invoice and to cancel it by hand.
* Fix: a webhook for an invoice that another shop or another checkout attempt created with version 1.0.2 or later under the same WooCommerce order ID no longer adds an order note or is answered with an error that makes Vorgio deliver it again; it is only logged.

= 1.0.1 =

* Changed: the installation instructions name the wordpress.org plugin directory as the first route: Plugins → Add New Plugin, search for "Vorgio".
* Changed: the release ZIP carries the plugin's `composer.json`, as the wordpress.org Plugin Check expects for a bundled `vendor/` folder.

= 1.0.0 =

* New: German translation of the whole interface in formal "Sie", loaded for both `de_DE` and `de_DE_formal`.
* New: "Pay by invoice (Vorgio)" is offered in the block-based Cart and Checkout, with the title and description from the gateway settings. The plugin declares compatibility with the Cart and Checkout blocks, so WooCommerce no longer flags it as incompatible. Block-checkout orders get their invoice the same way as classic ones, one per order.
* New: the plugin handles the `invoice.cancelled` and `invoice.reminder_sent` webhooks. A cancelled invoice moves an order that is still on-hold or pending payment to cancelled; an order in any other status only gets a private order note. A payment reminder adds a private order note, with the pay-by date when Vorgio sends one. Subscribe your Vorgio webhook endpoint to both events to use this.
* Fix: the invoice now carries the tax rate of the order (19 %, 7 %, 0 %, …) instead of the gateway setting, so its total equals the order total. Orders that mix tax rates are refused with an order note, and Pay by invoice is not offered for a cart that mixes them. The setting is now "Fallback tax rate (%)" and applies only while WooCommerce taxes are off, when prices are read as including tax at that rate. Before calling Vorgio the plugin checks the invoice total against the order total. Orders in a currency other than EUR are refused with an order note, and Pay by invoice is not offered for a cart in another currency.
* Fix: an order that stays failed after a checkout attempt whose answer was lost no longer leaves an open invoice in Vorgio. 15 minutes later the plugin looks the invoice up and cancels it, with an order note; a later retry of the order then issues a fresh invoice. Tokens without the `invoices:cancel` ability get an order note asking to cancel by hand instead.
* Fix: a checkout retried after the first attempt timed out no longer fails when the customer changed the billing address or shipping method in between. The order takes over the invoice Vorgio already created for the first attempt, and an order note says that this invoice carries the details of that attempt. With the fulfilment trigger "On invoice sent", such an order moves on to its configured status at once, since that invoice was already sent, and the note says that an earlier "not this order's invoice" note was about this invoice; the next `invoice.sent` for it changes nothing more.
* Fix: the Vorgio base URL now defaults to `https://vorgio.app`; an empty setting falls back to it as well. Earlier versions defaulted to a placeholder host that does not exist.
* Fix: the "View in Vorgio" link on the order screen now opens the invoice in Vorgio. It uses the invoice link Vorgio sends at checkout and with the `invoice.sent` / `invoice.paid` webhooks, so existing orders get it with their next webhook. Orders without such a link show the invoice number and no link.
* Fix: a Vorgio order now stays unpaid and on-hold after checkout. Earlier versions let WooCommerce mark it paid ("Payment complete") at once, which moved it to processing before the invoice was sent or paid.
* Fix: checkouts are accepted by the Vorgio API again. Each invoice position now carries the id, date and description the API requires, and its amount is the line total, so a line with quantity 2 is invoiced twice. A retried checkout sends the same positions, so it never creates a second invoice.
* Fix: a webhook delivered twice changes the order only once (no second note or status change).
* Fix: an invoice whose total differs from the order total (Vorgio drops the VAT for a Kleinunternehmer team) no longer lets the order move on. The order stays on-hold, also after `invoice.sent`, with a private order note naming both totals.
* Fix: the gateway settings page no longer sends the stored API token and webhook secret to the browser. Both fields stay empty and say "Stored — leave empty to keep"; saving them empty keeps the stored values, a new value replaces them.
* Fix: the block checkout shows the default title and description while the gateway settings were never saved with texts, instead of an empty label.
* Fix: `invoice.paid` stores the invoice number as the order's transaction ID.
* Fix: a fulfilment trigger other than "On invoice paid" behaves like the default "On invoice sent".
* Fix: an `invoice.sent` or `invoice.paid` webhook changes an order only when it names the invoice stored on that order. One for another invoice, such as one a lost checkout attempt created, adds an order note and changes nothing else; one that arrives while the order's checkout still waits for its answer is delivered again by Vorgio a minute later. If the clean-up cancels an invoice while a retry of the order takes it over, an order note asks to check the order.
* Fix: the release build no longer renames WordPress's `get_bloginfo()` and Action Scheduler's functions, so `{site_name}` in the email templates is filled in again.
* Fix: a stored base URL of `https://app.vorgio.example` from an earlier version is treated as empty and falls back to `https://vorgio.app`.
* Tested with WordPress 7.2 and WooCommerce 11.3.

= 0.1.0 =

* Initial release.

== Upgrade Notice ==

= 1.1.0 =

Orders with several tax rates can now be paid by invoice. The German texts also load on Austrian and Swiss sites. Orders on one rate are sent as before.

= 1.0.3 =

Corrects the settings page: the "Sender name override" field, which never had an effect, is gone. No change to checkouts, invoices or webhooks.

= 1.0.2 =

Important fix: the clean-up after a failed order could cancel invoices of other orders with the same order ID, paid ones included. Update now. A failed checkout from before the update gets an order note asking you to check Vorgio by hand.

= 1.0.1 =

Packaging update for the wordpress.org plugin directory; no change to how the plugin works.

= 1.0.0 =

First stable release. Subscribe your Vorgio webhook endpoint to `invoice.cancelled` and `invoice.reminder_sent` as well, and check the new "Fallback tax rate (%)" setting if WooCommerce taxes are off.
