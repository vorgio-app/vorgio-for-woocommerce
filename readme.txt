=== Vorgio for WooCommerce ===
Contributors: vorgio
Tags: woocommerce, invoice, payment, gateway, billing
Requires at least: 6.4
Tested up to: 6.7
Stable tag: 1.0.0
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Pay-by-invoice gateway backed by Vorgio. Issues a numbered invoice on checkout and emails it to the customer.

== Description ==

Vorgio for WooCommerce adds a "Pay by invoice (Vorgio)" payment method to WooCommerce. When a customer chooses it at checkout, the plugin:

* Calls the Vorgio API server-to-server to find-or-create the customer (keyed on the WC customer ID),
* Issues a numbered invoice from the WC line items,
* Sends the invoice to the customer by email in the configured language,
* Moves the WC order to **on-hold** until Vorgio confirms send and (optionally) payment via webhooks.

The payment method works in the classic checkout and in the block-based Cart and Checkout. Both create the invoice the same way, one invoice per order.

You configure the **fulfilment trigger** — either `invoice.sent` (the merchant trusts pay-by-invoice and ships when the invoice is out) or `invoice.paid` (ships only after the invoice is marked paid in Vorgio).

The webhooks change the order as follows:

* `invoice.sent` moves the order to the configured status when the fulfilment trigger is "On invoice sent"; otherwise it adds an order note.
* `invoice.paid` marks the order paid and moves it to the configured status, unless it is already `processing` or `completed`.
* `invoice.cancelled` (the invoice was cancelled with a cancellation invoice in Vorgio) moves an order that is still `on-hold` or `pending` to `cancelled`. An order in any other status, such as `processing` or `completed`, keeps its status and only gets a private order note; refunds stay with you.
* `invoice.reminder_sent` adds a private order note that Vorgio sent a payment reminder, with the new pay-by date when Vorgio sends one. Nothing else changes.

The plugin never embeds your Vorgio API token in the browser. All API calls run server-side; the token only ever lives in `wp-config.php`-equivalent storage (the WC settings table).

== Installation ==

1. Upload the plugin ZIP through **Plugins → Add New → Upload**, or extract it to `wp-content/plugins/vorgio-for-woocommerce`.
2. Activate **Vorgio for WooCommerce**.
3. In **WooCommerce → Settings → Payments**, enable **Pay by invoice (Vorgio)** and click **Manage**.
4. Paste your Vorgio API token (`act_…`) and webhook secret. Pick a fulfilment trigger and default language.
5. In Vorgio, register a webhook endpoint pointing at `https://your-shop.example/wp-json/vorgio/v1/webhook` and subscribe to `invoice.sent`, `invoice.paid`, `invoice.cancelled` and `invoice.reminder_sent`.

== Frequently Asked Questions ==

= Where do I get an API token? =

In your Vorgio team settings, create an API token using the **Shop checkout (one-shot)** preset. It grants `checkouts:write` for the checkout, `invoices:read` and `invoices:cancel` for cleaning up after a failed order, `invoices:mark-paid` and `webhooks:manage`.

= Does the plugin store sensitive customer data? =

Customer name, address, and email are forwarded to Vorgio so the invoice can be issued. Nothing is stored locally beyond the Vorgio invoice ID, number and link, which are saved as WooCommerce order meta.

= What happens if Vorgio is unreachable at checkout? =

The order is held with status `failed` and a structured note describing the error. The customer sees a friendly retry message. If the request may have reached Vorgio before the connection broke, the plugin checks 15 minutes later whether Vorgio created an invoice for the order; if the order is still failed by then, it cancels that invoice (Vorgio issues a Stornorechnung) and notes it on the order. The API token needs the `invoices:read` and `invoices:cancel` abilities for this, which the **Shop checkout (one-shot)** preset grants; without it, an order note asks you to cancel the invoice in Vorgio by hand.

= Does it work with the block-based checkout? =

Yes. "Pay by invoice (Vorgio)" appears in the Checkout block as well as in the classic checkout, with the title and description from the gateway settings. The order goes through the same code in both, so the invoice and the rules for currencies and tax rates are identical.

= Which tax rates does the plugin support? =

One tax rate per order, because a Vorgio invoice carries a single rate. With WooCommerce taxes on, the invoice takes the rate from the order's own tax lines. A cart that mixes rates (for example products at 7 % and 19 %, or taxed products with untaxed shipping) is not offered Pay by invoice at checkout, and such an order is refused with an order note. With WooCommerce taxes off, the setting "Fallback tax rate (%)" (default 19 %) is used and prices are read as including tax at that rate. Vorgio issues invoices in EUR only: a cart in another currency is not offered Pay by invoice, and an order in another currency is refused with an order note.

== Changelog ==

= Unreleased =

* New: "Pay by invoice (Vorgio)" is offered in the block-based Cart and Checkout, with the title and description from the gateway settings. The plugin declares compatibility with the Cart and Checkout blocks, so WooCommerce no longer flags it as incompatible. Block-checkout orders get their invoice the same way as classic ones, one per order.
* Fix: the invoice now carries the tax rate of the order (19 %, 7 %, 0 %, …) instead of the gateway setting, so its total equals the order total. Orders that mix tax rates are refused with an order note, and Pay by invoice is not offered for a cart that mixes them. The setting is now "Fallback tax rate (%)" and applies only while WooCommerce taxes are off, when prices are read as including tax at that rate. Before calling Vorgio the plugin checks the invoice total against the order total. Orders in a currency other than EUR are refused with an order note, and Pay by invoice is not offered for a cart in another currency.
* New: the plugin handles the `invoice.cancelled` and `invoice.reminder_sent` webhooks. A cancelled invoice moves an order that is still on-hold or pending payment to cancelled; an order in any other status only gets a private order note. A payment reminder adds a private order note, with the pay-by date when Vorgio sends one. Subscribe your Vorgio webhook endpoint to both events to use this.
* Fix: an order that stays failed after a checkout attempt whose answer was lost no longer leaves an open invoice in Vorgio. 15 minutes later the plugin looks the invoice up and cancels it, with an order note; a later retry of the order then issues a fresh invoice. Tokens without the `invoices:cancel` ability get an order note asking to cancel by hand instead.
* Fix: a checkout retried after the first attempt timed out no longer fails when the customer changed the billing address or shipping method in between. The order takes over the invoice Vorgio already created for the first attempt, and an order note says that this invoice carries the details of that attempt. With the fulfilment trigger "On invoice sent", such an order moves on to its configured status at once, since that invoice was already sent, and the note says that an earlier "not this order's invoice" note was about this invoice; the next `invoice.sent` for it changes nothing more.
* Fix: the Vorgio base URL now defaults to `https://vorgio.app`; an empty setting falls back to it as well. Earlier versions defaulted to a placeholder host that does not exist.
* Fix: the "View in Vorgio" link on the order screen now opens the invoice in Vorgio. It uses the invoice link Vorgio sends at checkout and with the `invoice.sent` / `invoice.paid` webhooks, so existing orders get it with their next webhook. Orders without such a link show the invoice number and no link.
* Fix: a Vorgio order now stays unpaid and on-hold after checkout. Earlier versions let WooCommerce mark it paid ("Payment complete") at once, which moved it to processing before the invoice was sent or paid.
* Fix: checkouts are accepted by the Vorgio API again. Each invoice position now carries the id, date and description the API requires, and its amount is the line total, so a line with quantity 2 is invoiced twice. A retried checkout sends the same positions, so it never creates a second invoice.
* Fix: a webhook delivered twice changes the order only once (no second note or status change).
* Fix: an `invoice.sent` or `invoice.paid` webhook changes an order only when it names the invoice stored on that order. One for another invoice, such as one a lost checkout attempt created, adds an order note and changes nothing else; one that arrives while the order's checkout still waits for its answer is delivered again by Vorgio a minute later. If the clean-up cancels an invoice while a retry of the order takes it over, an order note asks to check the order.
* Fix: the release build no longer renames WordPress's `get_bloginfo()` and Action Scheduler's functions, so `{site_name}` in the email templates is filled in again.
* Fix: a stored base URL of `https://app.vorgio.example` from an earlier version is treated as empty and falls back to `https://vorgio.app`.

= 0.1.0 =

* Initial release.
