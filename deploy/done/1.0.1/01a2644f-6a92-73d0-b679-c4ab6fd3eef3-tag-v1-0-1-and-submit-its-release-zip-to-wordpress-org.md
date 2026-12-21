# Tag v1.0.1 and submit its release ZIP to wordpress.org

- **Issue:** `01a2644f-6a92-73d0-b679-c4ab6fd3eef3`
- **Kind:** manual
- **Since:** 1.0.1

The version is bumped to 1.0.1 and the changelog entry exists. The tag and the submission are the maintainer's.

1. Re-date `## [1.0.1]` in `CHANGELOG.md` to the day you push the tag. Run the smoke test on the ZIP from `composer build` (README, "Smoke test before a release").
2. Push the tag: `git tag v1.0.1 && git push origin v1.0.1`. `release.yml` attaches `vorgio-for-woocommerce-1.0.1.zip` to the GitHub release. `wporg-deploy.yml` skips while the repo variable `WPORG_DEPLOY` is unset, which is right before approval.
3. Follow README, "Releasing to wordpress.org": log in as the wordpress.org user `vorgio` and submit that release ZIP (never a local build) at https://wordpress.org/plugins/developers/add/. Before that, run Plugin Check on the ZIP. It must report 0 errors and only the 2 accepted `load_plugin_textdomainFound` warnings.
4. Answer the review mails. Fix each requested change in the repo and release it as 1.0.x.

Not covered: everything after approval (SVN secrets, `WPORG_DEPLOY=true`, the first deploy, docs naming wordpress.org first). That is the follow-up issue.
