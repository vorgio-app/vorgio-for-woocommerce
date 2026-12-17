# Browser test: 01a2644f-6a52-7144-be3c-933d8546f4b7 — vorgio-for-woocommerce: release hygiene for 1.0.0 (LICENSE, CI, PHPStan, German translation, readme.txt, changelog)

**Date:** 2026-12-17 · **Branch:** main · **Base URL:** http://localhost:8080
**AC source:** plan + snapshot 2026-12-17
**Re-run:** TC-1 to TC-6, all on the built plugin (`VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce`) — step 6 changed `scoper.inc.php`, which changes only the release build (dist built from tree 826c62de0ce0d82c93d2746361d625311b929cc2, commit 42dc70d); step 6's review ran no UI walkthrough, so nothing is covered; no case failed or was blocked last run

Scope: only the browser-visible criteria. `LICENSE`, the CI and release workflows, CI green on `main`, `composer stan`, the `.pot` file, `readme.txt`, `CHANGELOG.md`, `uninstall.php` and the ZIP contents are files and pipelines with no page to open; the loop's Verify steps cover them.

## Preconditions

- **Role / user:** admin (`admin`, declared in the conventions)
- **Test data:** none — the local Docker shop from `bin/wp-env.sh up`. This re-run boots the stack once with `VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce` (the built release folder, the declared recipe variant) and runs every case against it. The `de_DE_formal` core language pack is installed; `de_DE` is installed through **Settings → General → Site Language** in TC-3 and the site language is set back to English afterwards.

## Test cases

### TC-1 — The plugins list shows version 1.0.0

**AC:** "`CHANGELOG.md`; version `1.0.0` in the header, `VORGIO_WC_VERSION` and `Stable tag`; …"
**Status:** PASS

1. Navigate to `/wp-admin/plugins.php`.
2. Expect: the row **Vorgio for WooCommerce** reads "Version 1.0.0".

**Expected:** The plugin header's version is 1.0.0.
**Evidence:** Dist mount (no `tests/` in the plugin dir): plugins list row reads "Version 1.0.0", no error notice.

---

### TC-2 — English admin shows the English strings (negative)

**AC:** "`languages/vorgio-for-woocommerce.pot` and a complete `de_DE` translation (`.po` + `.mo`) in formal "Sie"; `de_DE_formal` uses the same file."
**Status:** PASS

1. Admin profile language **Site Default**, site language English (United States).
2. Navigate to `/wp-admin/admin.php?page=wc-settings&tab=checkout&section=vorgio`.
3. Expect: heading "Pay by invoice (Vorgio)", checkbox label "Enable Pay by invoice (Vorgio)", field "Fulfilment trigger".

**Expected:** Without a German locale nothing is forced into German.
**Evidence:** Dist mount, site English, profile Site Default: html lang=en-US, "Pay by invoice (Vorgio)", "Enable Pay by invoice (Vorgio)", "Fulfilment trigger"; no German string.

---

### TC-3 — With site language Deutsch (de_DE) the settings page is German in "Sie"

**AC:** same as TC-2
**Status:** PASS

1. Settings → General (`/wp-admin/options-general.php`), **Site Language** → "Deutsch", **Save Changes**.
2. Navigate to the gateway settings page.
3. Expect: heading "Kauf auf Rechnung (Vorgio)", "Kauf auf Rechnung (Vorgio) aktivieren", "Auslöser für den Versand", the webhook-secret help reads "Bewahren Sie es sorgfältig auf …"; no English plugin string left.

**Expected:** The bundled `de_DE` `.mo` is loaded; the wording is formal.
**Evidence:** Dist mount, site language Deutsch saved via Settings → General: html lang=de, "Kauf auf Rechnung (Vorgio)", "… aktivieren", "Auslöser für den Versand", tips in Sie ("Erstellen Sie …", "Bewahren Sie es sorgfältig auf …"); no English plugin string, no du-form — the unscoped `load_plugin_textdomain` loads the bundled .mo in the build.

---

### TC-4 — With profile language Deutsch (Sie) (de_DE_formal) the settings page is German too

**AC:** same as TC-2
**Status:** PASS

1. Site language back to English (United States); Users → Profile (`/wp-admin/profile.php`), **Language** → "Deutsch (Sie)", **Update Profile**.
2. Navigate to the gateway settings page.
3. Expect: the same German strings as TC-3.
4. Set the profile **Language** back to "Site Default".

**Expected:** The `de_DE_formal` copy is loaded and matches `de_DE`.
**Evidence:** Dist mount, site back to English, profile Deutsch (Sie): html lang=de, same German strings and Sie-form tips; profile reset to Site Default (admin back to en-US), site language English.

---

### TC-5 — No "translation loaded too early" notice or PHP error

**AC:** derived from D3 ("Load the text domain explicitly on `init`") supporting the translation criterion
**Status:** PASS

1. During TC-2 to TC-4, read the browser console and `bin/wp-env.sh logs`.
2. Expect: no `_load_textdomain_just_in_time` notice for `vorgio-for-woocommerce`, no PHP warning from the plugin.

**Expected:** The text domain loads on `init` without notices.
**Evidence:** debug.log stayed at 8478 bytes through TC-1–TC-6, no vorgio entry; only console error is WP core user-profile.min.js "reading 'serialize'" on profile submit, unrelated.

---

### TC-6 — Plugin Check reports no errors against the built release folder

**AC:** "The built ZIP contains `LICENSE`, `languages/*.mo` and `readme.txt`, and the official Plugin Check reports no errors against it."
**Status:** PASS

1. Stack booted with `VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce bin/wp-env.sh up` (from the start of this run).
2. Navigate to Tools → **Plugin Check** (`/wp-admin/tools.php?page=plugin-check`), pick **Vorgio for WooCommerce**, click **Check it!**.
3. Expect: the result lists no row of type ERROR (warnings are allowed).
4. Plugins list still shows version 1.0.0 for the built copy.

**Expected:** Plugin Check finds no errors in the release build.
**Evidence:** Dist built at step 6 (42dc70d): "Checks complete. 3 warnings found." — 0 ERROR; warnings missing_composer_json_file and load_plugin_textdomainFound at lines 38 and 53, expected per D3.

---
