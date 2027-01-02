# Keeping Admin and WordPress aligned

Run `node scripts/admin-parity.mjs` from the repository root. Use `node scripts/admin-parity.mjs /path/to/other-checkout` to check both working trees before a release. The script only reads the other tree. Run the paired check in the WordPress checkout with Node 24 or newer, then run `node scripts/sync-voice.mjs /path/to/admin --check` there.

## Adding or changing a feature

1. Choose the common section, title and order. Update the matching controls, field names and tests in both repositories.
2. Update the two copies of `scripts/admin-parity.json` together. Use the settings map for equivalents. The two extra lists cover fields outside the peer's main form or label registry. Explain any intentional platform difference in the PR.
3. For a change to the hosted call transports, run `node scripts/sync-voice.mjs /path/to/admin` from WordPress. Review the generated diff. The session adapter, credentials and WordPress AJAX permissions stay local.
4. Test existing bookmarks, an unsaved change, a save and a reload on a fixture. Verify mobile, keyboard and disconnected states. Confirm a test cannot write visitor records. A changed handler, permission or server response can change behavior without changing a label.
5. Link the corresponding PRs. Ship server capability changes before the hosted UI. Check the WordPress directory ZIP separately.

## Automation

Both PR workflows check the local contract. The private Admin workflow also checks public WordPress on each push to main, every day and on manual runs from main. Run `bash scripts/check-wordpress.sh` in Admin to reproduce it. No cross-repository token is needed. The job reads a single revision of WordPress using Git with SHA-256 support. It never executes WordPress code or posts private source to public logs.

Until the contract reaches WordPress main, the job follows the 0.4.0 integration branch. Remove this fallback after #57 lands. When changing the generator or the contract checker, update both copies together. The paired run compares those files too.

The existing server sync covers a separate repository. These checks catch navigation drift, changes to recognized settings and selected missing components. They do not infer the semantics of every control, copy backend changes or publish builds.
