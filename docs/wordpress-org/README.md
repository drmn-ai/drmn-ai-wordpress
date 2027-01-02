# WordPress.org candidate

Build in a clean checkout with PHP 8.1 or later and Python 3.

```sh
bash scripts/build-zip.sh --wporg 0.4.0
```

Review `drmn-ai.zip`. The WordPress.org copy contains the runtime, license, readme and changelog. The ordinary GitHub ZIP has its own update channel. Keep release tags and the directory submission separate. A successful test run never submits a plugin.

## Directory listing

- The contributor is [arnaudbud](https://profiles.wordpress.org/arnaudbud/). Confirm that the submitting account is correct before accepting a slug.
- Confirm that WordPress.org assigns **drmn-ai** before approval. It matches the directory folder, drmn-ai.php and the translation domain. A public lookup cannot reserve a name. The GitHub download keeps its existing doorman-ai.zip updater path. Only one copy should be present on a site.
- Check the **packaged** readme against the [readme guidelines](https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/). The builder verifies the version, the size budget, and removal of the GitHub updater and its disclosure.
- Keep the five reviewed screenshots, two banners and icon files in the top-level SVN [assets directory](https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/) outside the plugin files. The SVG is the source for the two icon PNGs. The workflow renders both banner sizes from `banner.html`. The first screenshot shows a real widget with scripted answers, followed by settings, chat, integrations and Mystery shopper. Keep these in the order used in the packaged readme. Regenerate with the directory workflow on a disposable site and inspect each file before replacing the listing images.

## Service review

The standard installation uses the site's own WordPress storage, settings and AI provider account. The service descriptions and privacy links in `readme.txt` cover the information leaving the site. The settings page can check a configured key and an outage can trigger hourly retries. These requests may incur provider charges.

**My account** is a plain link that opens on request without forwarding the WordPress URL. It does not sign anyone in, create a local user, grant an owner role or start network activity when settings load. The hosted service manages identity, preferences, sessions and account removal. Confirm the account disclosure and Google availability on the public sign-in page before submission.

The two optional connections have different purposes. The Playground opens a temporary preview and passes a draft between tabs. Only the administrator can save it in WordPress. Mystery shopper uses a drmn.ai account to fetch the hosted visitor profiles. WordPress runs the visit against the site's provider and keeps its report. Explain this division of work if the directory team asks about [serviceware and external services](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/). The public drmn.ai links explain the service, pricing and privacy. Confirm any separate service terms with the operator before submitting.

## Switching packages

Back up the database. Deactivate the GitHub version and keep its folder in place until you verify the directory version. Move the inactive folder outside the web root using the host's file manager. Choosing Delete on an older copy can erase both packages' data.

## Verification

The **WordPress directory checks** workflow checks out the exact pull request head on a disposable GitHub-hosted Linux runner and runs the PHP and JavaScript suites. It requires jsdom and checks that no JavaScript tests were skipped. It builds both ZIPs and exercises the directory ZIP on WordPress 7.2 with MySQL, WooCommerce and Plugin Check. Review the `wordpress-directory-review` artifact for the complete scanner output and synthetic dashboard images.

The runner tests installation, database migration and repair, default retention, opt-in expiry, uninstall of all ten active tables and diagnostics, a switch from the 0.3.18 GitHub ZIP, an attempt to delete the inactive legacy plugin, removal of the new copy with the old one present, settings and Inbox retention, and WooCommerce HPOS and legacy storage. The HTTPS test uses the public validator kit, local TLS, temporary identities and two synthetic customers. Its AI replies are scripted. No paid provider credentials or production accounts are required. The separate missing-OpenSSL test checks that verification fails closed and the admin sees a warning. Have a maintainer review the authentication change before release.

### Plugin Check 2.2.0 warnings to review

| Group | What to inspect |
| --- | --- |
| Direct AI integrations | The selected provider receives requests under the site's credentials. Compare these calls with the disclosures in the packaged readme. |
| Database queries | Check the two shared query methods in `Adapters.php` and the schema loop in `Tables.php`. The adapter translates value placeholders for WordPress. Schema statements come from `Schema::statements()` with the site's database prefix and collation. |
| Hook names | Three calls use WooCommerce's existing extension points. The dynamic lead action selects one of four fixed, prefixed plugin hooks. |
| Performance | Knowledge search excludes the site's skipped pages. The agent and background job handlers request bounded execution times on hosts that support it. |

These notes help reviewers reproduce and assess the findings. They do not suppress any scanner checks.
