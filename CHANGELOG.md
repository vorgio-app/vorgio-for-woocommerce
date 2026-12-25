# Changelog

All notable changes to Vorgio for WooCommerce are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
The `== Changelog ==` section of `readme.txt` carries the same entries for wordpress.org.

## [Unreleased]

## [1.1.0] - 2026-12-25

### Added

- Orders with several tax rates, for example products at 7 % and 19 % or taxed products with untaxed shipping, are offered Pay by invoice and invoiced at the order total. Each position carries its own rate, and a coupon becomes one discount position per rate. Orders on one rate are sent as before.
- The German translation also loads on sites set to German (Austria) or German (Switzerland), in both Swiss variants. Until now these sites showed the plugin in English.

### Changed

- Pay by invoice is still not offered for a cart whose taxes an invoice cannot show, and such an order is refused with an order note that names the reasons: a line taxed at several rates at once or only in part, a rate that is unknown or has more than two decimals, or deductions that exceed the items at their rate.

### Fixed

- The order note about a payment reminder shows the pay-by date in the site's date format and language instead of `2027-01-15`.

## [1.0.3] - 2026-12-24

### Removed

- The setting "Sender name override". It never had an effect: Vorgio sends the invoice email under the name of your Vorgio team.

### Fixed

- The API token tooltip names the preset that exists in Vorgio, "Shop checkout (one-shot)", and the webhook secret tooltip says how to get a new secret when the old one is lost.
- The descriptions of "Default invoice language" and "Debug logging" say what the settings do: the language also applies to customers whose language is neither German nor English, and the log gets successful checkouts and ignored webhooks, not every API request.

## [1.0.2] - 2026-12-21

### Fixed

- The clean-up after a failed order cancels only the invoice of that order's own lost checkout attempt. Earlier versions looked invoices up by WooCommerce order ID alone, so after a shop reset or restore, or with two shops on one Vorgio team, they could cancel invoices of other orders with the same order ID, paid ones included. Each new invoice now carries the ID of its checkout attempt, and the clean-up cancels an invoice only when both IDs match. Invoices created before 1.0.2 do not carry it and are never cancelled by the clean-up.
- The clean-up never cancels a paid invoice. If the customer has already paid the invoice of a failed order, an order note asks you to check it in Vorgio and complete or refund the order by hand.
- A checkout attempt that started before the update to 1.0.2 and whose answer was lost is no longer cleaned up automatically: its invoice cannot be told apart from those of other orders. The order gets a note asking you to check in Vorgio whether it has an open invoice and to cancel it by hand.
- A webhook for an invoice that another shop or another checkout attempt created with version 1.0.2 or later under the same WooCommerce order ID no longer adds an order note or is answered with an error that makes Vorgio deliver it again; it is only logged.

## [1.0.1] - 2026-12-20

### Changed

- The installation instructions name the wordpress.org plugin directory as the first route: Plugins → Add New Plugin, search for "Vorgio".
- The release ZIP carries the plugin's `composer.json`, as the wordpress.org Plugin Check expects for a bundled `vendor/` folder.

## [1.0.0] - 2026-12-20

### Added

- German translation of the whole interface in formal "Sie", loaded for both `de_DE` and `de_DE_formal`.
- "Pay by invoice (Vorgio)" is offered in the block-based Cart and Checkout, with the title and description from the gateway settings. The plugin declares compatibility with the Cart and Checkout blocks, so WooCommerce no longer flags it as incompatible. Block-checkout orders get their invoice the same way as classic ones, one per order.
- The plugin handles the `invoice.cancelled` and `invoice.reminder_sent` webhooks. A cancelled invoice moves an order that is still on-hold or pending payment to cancelled; an order in any other status only gets a private order note. A payment reminder adds a private order note, with the pay-by date when Vorgio sends one. Subscribe your Vorgio webhook endpoint to both events to use this.

### Changed

- Tested with WordPress 7.2 and WooCommerce 11.3.

### Fixed

- The invoice now carries the tax rate of the order (19 %, 7 %, 0 %, …) instead of the gateway setting, so its total equals the order total. Orders that mix tax rates are refused with an order note, and Pay by invoice is not offered for a cart that mixes them. The setting is now "Fallback tax rate (%)" and applies only while WooCommerce taxes are off, when prices are read as including tax at that rate. Before calling Vorgio the plugin checks the invoice total against the order total. Orders in a currency other than EUR are refused with an order note, and Pay by invoice is not offered for a cart in another currency.
- An order that stays failed after a checkout attempt whose answer was lost no longer leaves an open invoice in Vorgio. 15 minutes later the plugin looks the invoice up and cancels it, with an order note; a later retry of the order then issues a fresh invoice. Tokens without the `invoices:cancel` ability get an order note asking to cancel by hand instead.
- A checkout retried after the first attempt timed out no longer fails when the customer changed the billing address or shipping method in between. The order takes over the invoice Vorgio already created for the first attempt, and an order note says that this invoice carries the details of that attempt. With the fulfilment trigger "On invoice sent", such an order moves on to its configured status at once, since that invoice was already sent, and the note says that an earlier "not this order's invoice" note was about this invoice; the next `invoice.sent` for it changes nothing more.
- The Vorgio base URL now defaults to `https://vorgio.app`; an empty setting falls back to it as well. Earlier versions defaulted to a placeholder host that does not exist.
- The "View in Vorgio" link on the order screen now opens the invoice in Vorgio. It uses the invoice link Vorgio sends at checkout and with the `invoice.sent` / `invoice.paid` webhooks, so existing orders get it with their next webhook. Orders without such a link show the invoice number and no link.
- A Vorgio order now stays unpaid and on-hold after checkout. Earlier versions let WooCommerce mark it paid ("Payment complete") at once, which moved it to processing before the invoice was sent or paid.
- Checkouts are accepted by the Vorgio API again. Each invoice position now carries the id, date and description the API requires, and its amount is the line total, so a line with quantity 2 is invoiced twice. A retried checkout sends the same positions, so it never creates a second invoice.
- A webhook delivered twice changes the order only once (no second note or status change).
- An invoice whose total differs from the order total (Vorgio drops the VAT for a Kleinunternehmer team) no longer lets the order move on. The order stays on-hold, also after `invoice.sent`, with a private order note naming both totals.
- The gateway settings page no longer sends the stored API token and webhook secret to the browser. Both fields stay empty and say "Stored — leave empty to keep"; saving them empty keeps the stored values, a new value replaces them.
- The block checkout shows the default title and description while the gateway settings were never saved with texts, instead of an empty label.
- `invoice.paid` stores the invoice number as the order's transaction ID.
- A fulfilment trigger other than "On invoice paid" behaves like the default "On invoice sent".
- An `invoice.sent` or `invoice.paid` webhook changes an order only when it names the invoice stored on that order. One for another invoice, such as one a lost checkout attempt created, adds an order note and changes nothing else; one that arrives while the order's checkout still waits for its answer is delivered again by Vorgio a minute later. If the clean-up cancels an invoice while a retry of the order takes it over, an order note asks to check the order.
- The release build no longer renames WordPress's `get_bloginfo()` and Action Scheduler's functions, so `{site_name}` in the email templates is filled in again.
- A stored base URL of `https://app.vorgio.example` from an earlier version is treated as empty and falls back to `https://vorgio.app`.

## [0.1.0]

### Added

- Initial release.
