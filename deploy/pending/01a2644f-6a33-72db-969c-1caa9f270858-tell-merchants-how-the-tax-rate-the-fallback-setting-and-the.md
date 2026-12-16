# Tell merchants how the tax rate, the fallback setting and the EUR-only rule change

- **Issue:** `01a2644f-6a33-72db-969c-1caa9f270858`
- **Kind:** manual
- **Since:** -

1. Update the app docs page `../vorgio-app/prezet/content/{en,de}/integrations/payment-provider/10-woocommerce.md` before the release. Its settings table still says "**Tax rate (%)** — Forwarded as `tax_rate`. Vorgio computes invoice totals from this single rate." (line 45 of the en page). It should say what README.md now says:
   - the rate comes from the order;
   - the setting is "Fallback tax rate (%)", used only while WooCommerce taxes are off;
   - only one tax rate is allowed per order, and orders must be in EUR.

   File an issue in the app for this; don't edit the app from the plugin.
2. In the release note or merchant mail, tell three groups of merchants what changes for them:
   - **Shops with WooCommerce taxes on:** each invoice now takes the rate from its order. A cart that mixes rates (for example 7 % and 19 %) no longer offers Pay by invoice, and an order like that is refused with an order note.
   - **Shops with WooCommerce taxes off:** prices are now read as including tax at "Fallback tax rate (%)" (default 19). Before, that rate was added on top of the prices. A small business exempt from VAT (Kleinunternehmer, §19 UStG) must set the fallback to 0.
   - **Shops selling in a currency other than EUR:** Pay by invoice is no longer offered, and such orders are refused.

Not covered: invoices issued before the release are not corrected.
