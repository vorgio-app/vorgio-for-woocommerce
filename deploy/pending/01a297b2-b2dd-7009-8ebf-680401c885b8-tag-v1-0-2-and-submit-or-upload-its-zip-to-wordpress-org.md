# Tag v1.0.2; the first wordpress.org deploy ships 1.0.2 or later, never 1.0.1

- **Issue:** `01a297b2-b2dd-7009-8ebf-680401c885b8`
- **Kind:** manual
- **Since:** 1.0.2

1.0.1 still has the orphan clean-up defect: it can cancel paid invoices of other orders that had the same WooCommerce order ID. No shop should run 1.0.1 in live mode. Version, `CHANGELOG.md` and `readme.txt` are already at 1.0.2. The tag is the maintainer's.

1. Re-date `## [1.0.2]` in `CHANGELOG.md` to the day you push the tag. Run the smoke test on the ZIP from `composer build` (README, "Smoke test before a release").
2. Push the tag: `git tag v1.0.2 && git push origin v1.0.2`. `release.yml` attaches `vorgio-for-woocommerce-1.0.2.zip` to the GitHub release, so merchants installing from GitHub get the fix.
3. wordpress.org (1.0.1 has been "Awaiting Review" since 2026-12-20): leave the submission alone, because nobody can install from wordpress.org before approval and the first SVN deploy. When the review mail arrives, upload the 1.0.2 release ZIP (or a later 1.0.x with the review's fixes) together with the reply, using "Upload updated plugin for review" on https://wordpress.org/plugins/developers/add/. The first run of "Deploy to wordpress.org" (issue `01a294fa-3945-7037-bed6-bd56ab10c145`) uses tag `v1.0.2` or later, never `v1.0.1`.
