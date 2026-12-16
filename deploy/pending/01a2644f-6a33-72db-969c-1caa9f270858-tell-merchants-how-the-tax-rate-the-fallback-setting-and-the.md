# Tell merchants how the tax rate, the fallback setting and the EUR-only rule change

- **Issue:** `01a2644f-6a33-72db-969c-1caa9f270858`
- **Kind:** manual
- **Since:** -

1. Merge and deploy the app docs before or with the plugin release. The update to `prezet/content/{en,de}/integrations/payment-provider/10-woocommerce.md` is on vorgio-app branch `issue/01a2644f-6a33-72db-969c-1caa9f270858`:
   - the setting row now reads "Fallback tax rate (%)";
   - a new section "Tax rates and currency" / "Steuersätze und Währung" covers one rate per order, taxes off, the total check and EUR only.
2. In the release note or merchant mail, tell three groups of merchants what changes for them:
   - **Shops with WooCommerce taxes on:** each invoice now takes the rate from its order. A cart that mixes rates (for example 7 % and 19 %) no longer offers Pay by invoice, and an order like that is refused with an order note.
   - **Shops with WooCommerce taxes off:** prices are now read as including tax at "Fallback tax rate (%)" (default 19). Before, that rate was added on top of the prices. A small business exempt from VAT (Kleinunternehmer, §19 UStG) must set the fallback to 0.
   - **Shops selling in a currency other than EUR:** Pay by invoice is no longer offered, and such orders are refused.

Not covered: invoices issued before the release are not corrected.
