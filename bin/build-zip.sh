#!/usr/bin/env bash
# Builds dist/now-open-seo-<version>.zip from the last commit, with only the files the plugin runs on.
set -euo pipefail
cd "$(dirname "$0")/.."

version="$(sed -n 's/^ \* Version: *//p' now-open-seo.php | head -1)"
mkdir -p dist
git archive --format=zip --prefix=now-open-seo/ -o "dist/now-open-seo-${version}.zip" HEAD \
	LICENSE assets languages now-open-seo.php readme.txt src uninstall.php
echo "dist/now-open-seo-${version}.zip"
