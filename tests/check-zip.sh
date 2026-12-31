#!/usr/bin/env bash
# Installs a release ZIP on a clean WordPress, runs every Plugin Check check against it (as for a
# WordPress.org submission), then uninstalls it and fails on anything left behind or any PHP notice.
# Usage: tests/check-zip.sh dist/now-open-seo-<version>.zip
set -euo pipefail
zip="$(cd "$(dirname "${1:?usage: check-zip.sh <zip>}")" && pwd)/$(basename "$1")"
cd "$(dirname "$0")"
woocommerce="$(cd "${WOOCOMMERCE_DIR:-../../woocommerce}" && pwd)"
dir="$(mktemp -d)"
cp "$zip" "$dir/plugin.zip"
chmod 755 "$dir"
# The test site without the source tree, so that only what the ZIP holds is checked.
sed -e '/wp-content\/plugins\/now-open-seo:ro/d' \
	-e "s#\${WOOCOMMERCE_DIR:-../../woocommerce}#$woocommerce#" \
	-e "s#^  volumes:\$#  volumes:\n    - $dir:/zip:ro#" \
	-e 's/^name: .*/name: now-open-seo-zipcheck/' -e 's/8899/8898/g' \
	compose.yml > "$dir/compose.yml"

compose() { docker compose -f "$dir/compose.yml" "$@"; }
wp() { compose run --rm -T cli wp "$@"; }
trap 'compose down -v >/dev/null 2>&1; rm -rf "$dir"' EXIT

compose up -d --wait db web
for _ in $(seq 30); do
	compose exec -T web test -f wp-config.php && break
	sleep 1
done
wp core install --url=http://localhost:8898 --title='ZIP check' --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
wp rewrite structure '/%postname%/'
wp plugin install plugin-check --activate

# The ZIP must install and serve pages without WooCommerce.
wp plugin install /zip/plugin.zip --activate
for path in / /wp-sitemap.xml /robots.txt; do
	compose exec -T web curl -sf -o /dev/null "http://localhost:8898$path"
done
wp plugin activate woocommerce

report="$(wp plugin check now-open-seo --require=./wp-content/plugins/plugin-check/cli.php --include-experimental --include-low-severity-errors --include-low-severity-warnings)"
echo "$report"
grep -q 'No errors found' <<<"$report" || { echo 'FAIL Plugin Check'; exit 1; }

wp eval 'NowOpenSeo\Data\Settings::update( array( "indexnow_enabled" => true ) );'
compose exec -T web curl -sf http://localhost:8898/indexnow-key.txt | grep -Eq '^[a-f0-9]{64}$'
wp plugin uninstall now-open-seo --deactivate
# Plugin Check's own runtime tables use another prefix and are not the plugin's leftovers.
left="$(wp eval 'global $wpdb;
$like = "%now\_open\_seo%";
echo implode( "\n", array_merge(
	$wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", $like ) ),
	$wpdb->get_col( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->esc_like( $wpdb->prefix . "now_open_seo" ) . "%" ) ),
	$wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM $wpdb->usermeta WHERE meta_key LIKE %s", $like ) ),
	$wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM $wpdb->postmeta WHERE meta_key LIKE %s", $like ) ),
	preg_grep( "/^now_open_seo/", array_merge( array(), ...array_values( array_map( "array_keys", array_filter( (array) _get_cron_array(), "is_array" ) ) ) ) )
) );')"
[ -z "$left" ] || { echo "FAIL left after uninstall: $left"; exit 1; }

if compose exec -T web sh -c 'grep -i "PHP .*now[-_]open[-_]seo" wp-content/debug.log'; then
	echo 'FAIL PHP notices in debug.log'
	exit 1
fi
echo 'PASS'
