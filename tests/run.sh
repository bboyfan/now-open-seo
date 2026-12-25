#!/usr/bin/env bash
# Domain tests, then integration tests on a fresh WordPress + WooCommerce site.
# KEEP=1 leaves the site running at http://localhost:8899 (admin / admin).
set -euo pipefail
cd "$(dirname "$0")"

for version in 8.1 8.3; do
	docker run --rm -v "$PWD/..:/p:ro" -w /p "php:$version-cli" sh -c 'if find . -name "*.php" -not -path "./.git/*" -print0 | xargs -0 -n1 php -l | grep -v "^No syntax"; then exit 1; fi; php tests/domain.php'
done

compose() { docker compose -f compose.yml "$@"; }
wp() { compose run --rm -T cli wp "$@"; }

compose down -v --remove-orphans >/dev/null 2>&1 || true
[ -n "${KEEP:-}" ] || trap 'compose down -v >/dev/null 2>&1' EXIT
compose up -d --wait db web
for _ in $(seq 30); do
	compose exec -T web test -f wp-config.php && break
	sleep 1
done

wp core install --url=http://localhost:8899 --title='Open SEO Test' --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
wp rewrite structure '/%postname%/'
wp plugin activate woocommerce now-open-seo
wp plugin install mcp-adapter --version=0.7.4 --activate
wp eval-file wp-content/plugins/now-open-seo/tests/integration.php

# Notices raised while pages were served fail the run.
if compose exec -T web sh -c 'grep -i "PHP .*now[-_]open[-_]seo" wp-content/debug.log' ; then
	echo 'FAIL PHP notices in debug.log'
	exit 1
fi
