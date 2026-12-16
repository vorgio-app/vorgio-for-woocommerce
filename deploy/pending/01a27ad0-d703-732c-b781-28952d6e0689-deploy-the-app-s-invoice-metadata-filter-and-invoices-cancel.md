# Deploy the app's invoice metadata filter and invoices:cancel ability before releasing the plugin, and tell merchants to re-issue their token

- **Issue:** `01a27ad0-d703-732c-b781-28952d6e0689`
- **Kind:** manual
- **Since:** -

1. In `../vorgio-app`, merge branch `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f` first (its own deploy task), then branch `issue/01a27ad0-d703-732c-b781-28952d6e0689`, which is stacked on it (c24702c metadata filter, 9d03cd3 `invoices:cancel`, 5aeae39 docs: preset name and ability table). Deploy the app.
2. Check on production with a test-mode token that has `invoices:read`:
   `curl -s -H "Authorization: Bearer <token>" "https://vorgio.app/api/v1/invoices?metadata[wc_order_id]=1"` must answer 200 with a `data` list (empty is fine), and `?metadata[Bad-Key]=1` must answer 422. A 200 for the bad key means the filter is not deployed — do not release the plugin.
3. In `../vorgio-php`, merge branch `issue/01a27ad0-d703-732c-b781-28952d6e0689` (9ea3849, CHANGELOG only; stacked on `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`).
4. Release the plugin only after steps 1–2.
5. Tell merchants (release note / mail): existing tokens lack `invoices:cancel`, and the token page cannot edit abilities. For the automatic clean-up of orphaned invoices they create a new token with the **Shop checkout (one-shot)** preset and paste it into the gateway settings. Without it the plugin still works and adds an order note asking to cancel by hand.

Not covered: orphaned invoices created before this release stay open; the plugin only checks orders that fail after the update.
