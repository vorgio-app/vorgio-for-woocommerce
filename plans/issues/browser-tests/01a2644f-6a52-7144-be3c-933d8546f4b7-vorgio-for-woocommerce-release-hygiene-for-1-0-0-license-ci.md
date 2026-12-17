# Browser test: 01a2644f-6a52-7144-be3c-933d8546f4b7 — vorgio-for-woocommerce: release hygiene for 1.0.0 (LICENSE, CI, PHPStan, German translation, readme.txt, changelog)

**Date:** 2026-12-17 · **Branch:** main · **Base URL:** http://localhost:8080
**AC source:** plan + snapshot 2026-12-17
**Re-run:** TC-1 to TC-6 — surface changed in step 5 (`vorgio-for-woocommerce.php` bootstrap and `languages/*` regenerated; step 5's review ran no UI walkthrough, so nothing is covered); no case failed or was blocked last run; dist rebuilt from commit 4639602 for TC-6

Scope: only the browser-visible criteria. `LICENSE`, the CI and release workflows, CI green on `main`, `composer stan`, the `.pot` file, `readme.txt`, `CHANGELOG.md`, `uninstall.php` and the ZIP contents are files and pipelines with no page to open; the loop's Verify steps cover them.

## Preconditions

- **Role / user:** admin (`admin`, declared in the conventions)
- **Test data:** none — the local Docker shop from `bin/wp-env.sh up`. TC-1 to TC-5 run against this checkout (default mount); TC-6 reboots the stack with `VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce` (the built release folder, the declared recipe variant). The `de_DE_formal` core language pack is installed; `de_DE` is installed through **Settings → General → Site Language** in TC-3 and the site language is set back to English afterwards.

## Test cases

### TC-1 — The plugins list shows version 1.0.0

**AC:** "`CHANGELOG.md`; version `1.0.0` in the header, `VORGIO_WC_VERSION` and `Stable tag`; …"
**Status:** PASS

1. Navigate to `/wp-admin/plugins.php`.
2. Expect: the row **Vorgio for WooCommerce** reads "Version 1.0.0".

**Expected:** The plugin header's version is 1.0.0.
**Evidence:** Plugins list row reads "Version 1.0.0" (checkout mount and dist mount), no error notice on the page.

---

### TC-2 — English admin shows the English strings (negative)

**AC:** "`languages/vorgio-for-woocommerce.pot` and a complete `de_DE` translation (`.po` + `.mo`) in formal "Sie"; `de_DE_formal` uses the same file."
**Status:** PASS

1. Admin profile language **Site Default**, site language English (United States).
2. Navigate to `/wp-admin/admin.php?page=wc-settings&tab=checkout&section=vorgio`.
3. Expect: heading "Pay by invoice (Vorgio)", checkbox label "Enable Pay by invoice (Vorgio)", field "Fulfilment trigger".

**Expected:** Without a German locale nothing is forced into German.
**Evidence:** Site English, profile Site Default: "Pay by invoice (Vorgio)", "Enable Pay by invoice (Vorgio)", "Fulfilment trigger"; no German string; console clean.

---

### TC-3 — With site language Deutsch (de_DE) the settings page is German in "Sie"

**AC:** same as TC-2
**Status:** PASS

1. Settings → General (`/wp-admin/options-general.php`), **Site Language** → "Deutsch", **Save Changes**.
2. Navigate to the gateway settings page.
3. Expect: heading "Kauf auf Rechnung (Vorgio)", "Kauf auf Rechnung (Vorgio) aktivieren", "Auslöser für den Versand", the webhook-secret help reads "Bewahren Sie es sorgfältig auf …"; no English plugin string left.

**Expected:** The bundled `de_DE` `.mo` is loaded; the wording is formal.
**Evidence:** Site language Deutsch saved via Settings → General: html lang=de, "Kauf auf Rechnung (Vorgio)", "… aktivieren", "Auslöser für den Versand", help tips in Sie ("Bewahren Sie es sorgfältig auf …", "Erstellen Sie …"); no English plugin string, no du-form.

---

### TC-4 — With profile language Deutsch (Sie) (de_DE_formal) the settings page is German too

**AC:** same as TC-2
**Status:** PASS

1. Site language back to English (United States); Users → Profile (`/wp-admin/profile.php`), **Language** → "Deutsch (Sie)", **Update Profile**.
2. Navigate to the gateway settings page.
3. Expect: the same German strings as TC-3.
4. Set the profile **Language** back to "Site Default".

**Expected:** The `de_DE_formal` copy is loaded and matches `de_DE`.
**Evidence:** Site back to English, profile Deutsch (Sie): html lang=de, same German strings and Sie-form tips; profile reset to Site Default, admin back to en-US.

---

### TC-5 — No "translation loaded too early" notice or PHP error

**AC:** derived from D3 ("Load the text domain explicitly on `init`") supporting the translation criterion
**Status:** PASS

1. During TC-2 to TC-4, read the browser console and `bin/wp-env.sh logs`.
2. Expect: no `_load_textdomain_just_in_time` notice for `vorgio-for-woocommerce`, no PHP warning from the plugin.

**Expected:** The text domain loads on `init` without notices.
**Evidence:** debug.log stayed at 8478 bytes through TC-2–TC-6, no vorgio entry; only console errors are WP core user-profile.min.js "reading 'serialize'" on profile submit, unrelated.

---

### TC-6 — Plugin Check reports no errors against the built release folder

**AC:** "The built ZIP contains `LICENSE`, `languages/*.mo` and `readme.txt`, and the official Plugin Check reports no errors against it."
**Status:** PASS

1. Reboot with `VORGIO_WC_PLUGIN_SRC=./dist/vorgio-for-woocommerce bin/wp-env.sh up`.
2. Navigate to Tools → **Plugin Check** (`/wp-admin/tools.php?page=plugin-check`), pick **Vorgio for WooCommerce**, click **Check it!**.
3. Expect: the result lists no row of type ERROR (warnings are allowed).
4. Plugins list still shows version 1.0.0 for the built copy.

**Expected:** Plugin Check finds no errors in the release build.
**Evidence:** Dist build rebuilt from 4639602 (LICENSE, languages/*.mo, readme.txt in ZIP), dist mount: "Checks complete. 3 warnings found." — 0 ERROR; warnings missing_composer_json_file and load_plugin_textdomainFound at lines 38 (new step-5 bootstrap closure) and 53, expected per D3.

---
