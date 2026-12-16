# Tell merchants to subscribe their webhook endpoint to invoice.cancelled and invoice.reminder_sent

- **Issue:** `01a2644f-6a15-72e3-a9f7-c27cd66d8cb3`
- **Kind:** manual
- **Since:** -

1. The app docs for this change (`10-woocommerce.md`, en + de, commit e902824) sit on vorgio-app branch `issue/01a27ad0-d703-732c-b781-28952d6e0689` and ship with that branch's deploy task — nothing extra to merge.
2. In the release note / merchant mail: an endpoint created with the Webhooks page's default selection already receives every event, so it needs nothing. An endpoint created with only `invoice.sent` and `invoice.paid` needs `invoice.cancelled` and `invoice.reminder_sent` added. The Webhooks page (`app/Livewire/Teams/Webhooks.php`) cannot edit an endpoint's events, so the merchant must add a new endpoint for the same URL with all four events, paste its new secret into the gateway's **Webhook secret**, and then delete the old endpoint. Once the secret is swapped, the old endpoint's deliveries fail the signature check, so it should be deleted right after. Both endpoints deliver the same event id, so the overlap never changes an order twice.

Not covered: invoices cancelled before the release, or before the merchant subscribed, leave their orders unchanged; those orders need a manual cancel in WooCommerce.
