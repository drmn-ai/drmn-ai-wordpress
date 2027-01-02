#!/usr/bin/env bash
# Disposable GitHub-hosted runner only. Never use a developer's own database or site.
set -euo pipefail
trap 'echo "Directory test failed at line $LINENO"; grep -E "PHP (Fatal|Parse) error" "$base"/{php,server}.log 2>/dev/null | cut -c1-170 | tail -4 || true' ERR
[[ "${GITHUB_ACTIONS:-}" == true && "${RUNNER_ENVIRONMENT:-}" == github-hosted && "$RUNNER_OS" == Linux ]] || exit 2
src="$PWD"
base="$RUNNER_TEMP/directory"
mkdir "$base"
cd "$base"
site="$base/site"
url=https://shop.example.test
export HTTP_HOST=shop.example.test
sudo systemctl start mysql
mysql -uroot -proot -e 'SELECT VERSION(); CREATE DATABASE directory_qa;'
curl -fsSL --retry 3 https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o wp-cli.phar
wp() { php -d memory_limit=512M -d log_errors=1 -d error_log="$base/php.log" "$base/wp-cli.phar" --path="$site" "$@"; }
mkdir "$site"
wp core download --version=7.2
wp config create --dbname=directory_qa --dbuser=root --dbpass=root --skip-salts --extra-php <<'PHP'
define( 'DOORMAN_DIRECTORY_QA', true );
define( 'WP_HOME', 'https://shop.example.test' );
define( 'WP_SITEURL', WP_HOME );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
PHP
wp core install --url="$url" --title="Cedar & Finch" --admin_user=demo --admin_password="$(openssl rand -hex 16)" --admin_email=demo@example.test --skip-email
wp rewrite structure '/%postname%/'
wp plugin install "$src/drmn-ai.zip" --activate
wp plugin is-active drmn-ai
cmp "$src/docs/wordpress-org/assets/icon.svg" "$site/wp-content/plugins/drmn-ai/assets/drmn.svg"
php "$src/tests/directory/toolbar.php" "$site"
php -d disable_functions=openssl_verify "$src/tests/directory/no-openssl.php" "$site"
wp plugin install plugin-check --version=2.2.0 --activate
# Plugin Check 2.2 prints a FILE header and a JSON array per file, even in JSON mode.
wp plugin check drmn-ai --format=json >plugin-check.log
python3 - <<'PYCHECK'
import json, pathlib
findings = []
for line in pathlib.Path('plugin-check.log').read_text().splitlines():
    if line.startswith('FILE: '):
        path = line[6:]
    elif line.startswith('['):
        findings.extend(dict(item, file=path) for item in json.loads(line))
    elif line.strip() and not line.startswith('Success:'):
        raise SystemExit('Unexpected Plugin Check output: ' + line[:120])
pathlib.Path('plugin-check.json').write_text(json.dumps(findings, indent=2))
errors = [item for item in findings if item['type'] == 'ERROR']
print('Plugin Check:', len(errors), 'errors,', len(findings)-len(errors), 'warnings')
for error in errors:
    print(error['file'], error['line'], error['code'], error['message'][:160])
if any("textdomain" in item["code"].lower() for item in findings):
    raise SystemExit("The package slug and text domain must agree")
if errors or (not findings and 'Success:' not in pathlib.Path('plugin-check.log').read_text()):
    raise SystemExit(1)
PYCHECK
wp plugin deactivate plugin-check
failed=0
php "$src/tests/wordpress/run.php" "$site" || failed=1
php "$src/tests/wordpress/prompt-cache.php" "$site" || failed=1
php "$src/tests/directory/retention.php" "$site" || failed=1
wp plugin deactivate drmn-ai
if wp plugin is-active drmn-ai; then
  echo "Plugin remained active after deactivation"
  exit 1
fi
wp plugin uninstall drmn-ai
wp eval '
global $wpdb;
foreach ( array( "settings", "privacy", "visitor_requests", "table_repairs", "table_error", "tables_lock", "db_version" ) as $key ) {
    if ( false !== get_option( "doorman_ai_$key" ) ) throw new Exception( "Leftover option $key" );
}
foreach ( array( "doorman_ai_repair_wait", "doorman_ai_provider_check", "doorman_ai_activated", "dai_overview" ) as $key ) {
    if ( false !== get_transient( $key ) ) throw new Exception( "Leftover transient $key" );
}
foreach ( array( "sessions", "jtis", "conversations", "events", "requests", "grants", "codes", "tokens", "bindings", "leads" ) as $name ) {
    $table = $wpdb->prefix . "doormanai_" . $name;
    if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->esc_like( $table ) ) ) ) throw new Exception( "Leftover table $name" );
}
echo "PASS uninstall removes all ten runtime tables, settings, requests and diagnostics.\n";
'
curl -fsSL --retry 3 https://github.com/drmn-ai/drmn-ai-wordpress/releases/download/v0.3.18/doorman-ai.zip -o old.zip
echo '572950e95f37a39a309f84b457195b707de7575279fd7cf809df900f330d9523  old.zip' | sha256sum -c -
wp plugin install "$base/old.zip" --activate
wp option update doorman_ai_settings '{"business":"Open weekdays","assistant_name":"Cam","api_key":"fixture-only","deepgram_api_key":"fixture-voice"}' --format=json
wp option update doorman_ai_visitor_requests '[{"name":"Avery","email":"avery@example.test","message":"Is there gift wrapping?"}]' --format=json
# Reproduce a switch with the inactive 0.3.18 copy still present in Plugins.
wp eval '
$legacy = "doorman-ai/doorman-ai.php";
if (!is_plugin_active($legacy)) throw new Exception("Expected the GitHub package to be active");
deactivate_plugins($legacy);
if (is_plugin_active($legacy)) throw new Exception("Could not deactivate the GitHub package");
echo "PASS deactivated the GitHub package before switching\n";
'
# Keep installation and activation in separate PHP processes. The two
# distributions define the same interfaces and must never bootstrap together.
wp plugin install "$src/drmn-ai.zip"
wp eval 'if (is_plugin_active("doorman-ai/doorman-ai.php") || defined("DOORMAN_AI_FILE")) throw new Exception("Expected both copies to be inactive before the switch");'
wp plugin activate drmn-ai
wp plugin is-active drmn-ai
test -f "$site/wp-content/plugins/drmn-ai/drmn-ai.php"
test ! -e "$site/wp-content/plugins/drmn-ai/src/WordPress/GithubUpdater.php"
php "$src/tests/directory/shared-install.php" "$site"
# Deleting the new copy while both are inactive must also leave the older install intact.
wp plugin deactivate drmn-ai
wp plugin uninstall drmn-ai
test ! -d "$site/wp-content/plugins/drmn-ai"
wp eval '
global $wpdb;
if ("fixture-only" !== get_option("doorman_ai_settings")["api_key"] || "Avery" !== get_option("doorman_ai_visitor_requests")[0]["name"]) throw new Exception("Reverse switch lost data");
$lead = $wpdb->get_row($wpdb->prepare("SELECT name, summary, resolved_at FROM %i WHERE email = %s", $wpdb->prefix . "doormanai_leads", "switch@example.test"));
if (!$lead || "Cam" !== $lead->name || "Arrange pickup" !== $lead->summary || 0 !== (int) $lead->resolved_at) throw new Exception("Reverse switch lost the Inbox lead");
echo "PASS reverse switch preserved settings, visitor forms and the Inbox lead\n";
'
mv "$site/wp-content/plugins/doorman-ai" "$base/previous-plugin"
wp plugin install "$src/drmn-ai.zip" --activate
wp eval 'if ("Open weekdays" !== get_option("doorman_ai_settings")["business"] || "Avery" !== get_option("doorman_ai_visitor_requests")[0]["name"]) throw new Exception("Lost settings or inbox");'
wp option delete doorman_ai_visitor_requests
wp plugin install woocommerce --version=11.4.1 --activate
mkdir -p "$site/wp-content/mu-plugins"
cp "$src/tests/e2e/fake-brain.php" "$site/wp-content/mu-plugins/"
cp "$src/tests/directory/fixture.php" "$site/wp-content/mu-plugins/"
wp option update doorman_ai_settings '{"business":"Open Monday to Friday from 9 am to 6 pm. We offer gift wrapping and store pickup.","assistant_name":"Cam","greeting":"Welcome to Cedar & Finch! How can I help?","agents_enabled":1,"chat_enabled":1,"api_key":"fixture"}' --format=json
wp option update woocommerce_onboarding_profile '{"completed":true}' --format=json
wp eval 'update_user_meta(1, "show_welcome_panel", 0); update_user_meta(1, "dismissed_wp_pointers", "wp496_privacy,theme_auto_updates,plugin_auto_updates");'
wp eval 'delete_option( "doorman_ai_table_repairs" );'
wp transient delete --all
wp rewrite flush
bash "$src/tests/directory/server.sh" "$site"
export NODE_EXTRA_CA_CERTS="$base/cert.pem"
for attempt in {1..20}; do
  if nc -z 127.0.0.1 8181; then break; fi
  sleep 0.2
done
curl -fsS --retry 3 --retry-all-errors --cacert cert.pem "$url/.well-known/poppy.json" >/dev/null
npm install --no-save --ignore-scripts --no-audit --no-fund playwright-core@1.56.1
cp "$src/tests/directory/screenshots.mjs" .
mkdir -p listing/assets
cp "$src/docs/wordpress-org/banner.html" listing/
cp "$src/docs/wordpress-org/assets/icon.svg" listing/assets/
mkdir screenshots
export QA_PASSWORD="$(openssl rand -hex 16)"
wp eval 'wp_set_password(getenv("QA_PASSWORD"), 1);'
node screenshots.mjs || failed=1
unset QA_PASSWORD

# Use the public validator kit's own temporary, locally hosted identity.
kit_rev=c1223588c289269b905839f2eee7d1d986b91de0
curl -fsSL --retry 3 "https://codeload.github.com/personal-agent-protocol/personal-agent-protocol/tar.gz/$kit_rev" | tar -xz --strip-components=1 "personal-agent-protocol-$kit_rev/kit/company/validate"
kit="$base/kit/company/validate"
node "$kit/index.ts" keygen --base-url https://agent.example.test >/dev/null
mkdir "$site/identity"
cp .poppy/{agent,jwks}.json "$site/identity/"
wp eval '
if ( ! has_filter( "pre_wp_mail", "__return_true" ) ) {
    throw new Exception( "Missing QA fixture" );
}
foreach ( array( "agent", "jwks" ) as $file ) {
    $r = wp_safe_remote_get( "https://agent.example.test/$file.json", array( "redirection" => 0 ) );
    if ( is_wp_error( $r ) ) {
        throw new Exception( $r->get_error_code() . " " . $r->get_error_message() );
    }
    if ( 200 !== wp_remote_retrieve_response_code( $r ) || file_get_contents( ABSPATH . "identity/$file.json" ) !== wp_remote_retrieve_body( $r ) ) {
        throw new Exception( "Unexpected $file response " . wp_remote_retrieve_response_code( $r ) );
    }
}
echo "WordPress retrieved both public identity files over HTTPS.\n";
' || failed=1
fixtures="$(php "$src/tests/e2e/setup.php" "$site")"
node "$src/tests/e2e/signin.ts" "$kit" "$url" "$fixtures" || failed=1
php "$src/tests/woocommerce/orders.php" "$site" hpos || failed=1
php "$src/tests/woocommerce/orders.php" "$site" posts || failed=1
exit "$failed"
