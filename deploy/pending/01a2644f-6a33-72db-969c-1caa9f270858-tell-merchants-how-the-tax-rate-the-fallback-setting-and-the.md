# Tell merchants how the tax rate, the fallback setting and the EUR-only rule change

- **Issue:** `01a2644f-6a33-72db-969c-1caa9f270858`
- **Kind:** manual
- **Since:** -

1. Deploy the app docs before or with the plugin release. The update to `prezet/content/{en,de}/integrations/payment-provider/10-woocommerce.md` is on vorgio-app `main` (commit 6ae41a4, merged in cfe49b8):
   - the setting row now reads "Fallback tax rate (%)";
   - a new section "Tax rates and currency" / "Steuersätze und Währung" covers the rates per order, taxes off, the total check and EUR only.
2. In the release note or merchant mail, tell three groups of merchants what changes for them:
   - **Shops with WooCommerce taxes on:** each invoice now takes the rate from its order. In 1.0.x a cart that mixes rates (for example 7 % and 19 %) does not offer Pay by invoice, and an order like that is refused with an order note. From 1.1.0 mixed carts are offered and invoiced with the rate per position (issue `01a26452-d71f-734d-9bbd-d8f274619a26`, release steps in vorgio-app `deploy/pending/`); if the message goes out with or after 1.1.0, say only that.
   - **Shops with WooCommerce taxes off:** prices are now read as including tax at "Fallback tax rate (%)" (default 19). Before, that rate was added on top of the prices. A small business exempt from VAT (Kleinunternehmer, §19 UStG) must set the fallback to 0.
   - **Shops selling in a currency other than EUR:** Pay by invoice is no longer offered, and such orders are refused.

Not covered: invoices issued before the release are not corrected.
