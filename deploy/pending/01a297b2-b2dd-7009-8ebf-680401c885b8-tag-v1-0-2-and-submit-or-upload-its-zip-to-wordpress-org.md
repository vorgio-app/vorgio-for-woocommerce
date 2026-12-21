# Tag v1.0.2 and submit or upload its ZIP to wordpress.org instead of 1.0.1

- **Issue:** `01a297b2-b2dd-7009-8ebf-680401c885b8`
- **Kind:** manual
- **Since:** 1.0.2

1.0.1 still has the orphan clean-up defect: it can cancel paid invoices of other orders that had the same WooCommerce order ID. No shop should run 1.0.1 in live mode. Version, `CHANGELOG.md` and `readme.txt` are already at 1.0.2. The tag and the submission are the maintainer's.

1. Re-date `## [1.0.2]` in `CHANGELOG.md` to the day you push the tag. Run the smoke test on the ZIP from `composer build` (README, "Smoke test before a release").
2. Push the tag: `git tag v1.0.2 && git push origin v1.0.2`. `release.yml` attaches `vorgio-for-woocommerce-1.0.2.zip` to the GitHub release.
3. wordpress.org, following README "Releasing to wordpress.org" (Plugin Check on the ZIP first: 0 errors, only the 2 accepted `load_plugin_textdomainFound` warnings):
   - 1.0.1 **not yet submitted**: submit the 1.0.2 release ZIP instead. The task of issue `01a2644f-6a92-73d0-b679-c4ab6fd3eef3` (tag v1.0.1 and submit) is then done with this one: skip its submission step.
   - 1.0.1 **already submitted**: reply to the review mail with the 1.0.2 release ZIP and say that it fixes the defect above.

Not covered: the app docs page `10-woocommerce.md` does not list `metadata.wc_operation_id` yet (see the closing note of the issue).
