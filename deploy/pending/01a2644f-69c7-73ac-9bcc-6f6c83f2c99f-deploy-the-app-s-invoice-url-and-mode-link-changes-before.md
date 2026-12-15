# Deploy the app's invoice url and mode-link changes before releasing this plugin version

- **Issue:** `01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`
- **Kind:** manual
- **Since:** -

The plugin's "View in Vorgio" link reads `data.invoice.url`, which only the app
changes of this issue send. Release the plugin only after they are live.

1. In `../vorgio-app`, merge branch `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`
   (commits `db16f45`, `2677e58`, `811494e`, `8bf63b8`) and deploy it to vorgio.app.
2. Check on production that an invoice carries the link, e.g. with a test-mode token:
   `curl -s -H "Authorization: Bearer <test token>" https://vorgio.app/api/v1/invoices?limit=1 | jq '.data[0].url'`
   → `https://vorgio.app/<team>/invoices/<id>?mode=test`, not `null`.
3. In `../vorgio-php`, merge branch `issue/01a2644f-69c7-73ac-9bcc-6f6c83f2c99f`
   (commit `5c68851`, the `[Unreleased]` changelog note on `url`); it ships with the
   next SDK release, no SDK code change is needed.
4. Only then tag or publish the plugin version that contains this issue.

Not covered: orders placed before the plugin update get their link only with their
next `invoice.sent` / `invoice.paid` webhook.
