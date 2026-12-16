#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

: "${WP_ENV_HOME:?検証専用の wp-env 保存先を指定してください。}"
: "${WP_ENV_CONFIG:?検証専用の新規設定ファイルを絶対パスで指定してください。}"
: "${WORDPRESS_VERSION:?検証する WordPress の版を指定してください。}"
: "${PHP_SERIES:?検証する PHP の系列を指定してください。}"
: "${OD_MANUAL_TEST_URL:?検証専用サイトの URL を指定してください。}"

if [[ ! "$OD_MANUAL_TEST_URL" =~ ^http://localhost:([0-9]+)$ ]]; then
    echo 'http://localhost:<ポート> を指定してください。' >&2
    exit 1
fi
export WP_ENV_PORT="${BASH_REMATCH[1]}"

if [[ "$WP_ENV_CONFIG" != /* || -e "$WP_ENV_CONFIG" ]]; then
    echo '検証設定には新規ファイルの絶対パスを指定してください。' >&2
    exit 1
fi
if [[ $# -ne 1 || ! -f "$1" ]]; then
    echo '検証する配布 ZIP を1つ指定してください。' >&2
    exit 1
fi
archive=$(basename "$1")

fixtures=$(mktemp -d "$(dirname "$WP_ENV_CONFIG")/od-manual-fixtures.XXXXXX")
chmod 755 "$fixtures"
export OD_MANUAL_FIXTURES="$fixtures"
cp "$1" "$fixtures/"
cat > "$fixtures/runtime.php" <<'PHP'
<?php
require dirname( __DIR__, 2 ) . '/wp-includes/version.php';
echo $wp_version, ' / ', PHP_VERSION, ' / ', PHP_SAPI, PHP_EOL;
PHP
trap 'rm -f "$fixtures/runtime.php"' EXIT

node <<'JS'
const fs = require('node:fs');
const env = process.env;
const config = {
    core: `https://wordpress.org/wordpress-${env.WORDPRESS_VERSION}.zip`,
    phpVersion: env.PHP_SERIES,
    testsEnvironment: false,
    plugins: [],
    mappings: { 'wp-content/ci-fixtures': env.OD_MANUAL_FIXTURES },
    config: { WP_DEBUG: true, WP_DEBUG_DISPLAY: false },
};
fs.writeFileSync(env.WP_ENV_CONFIG, JSON.stringify(config), { flag: 'wx' });
JS

wp_env=(node_modules/.bin/wp-env)
wp_cli=("${wp_env[@]}" run cli --config="$WP_ENV_CONFIG" wp)
"${wp_env[@]}" start --config="$WP_ENV_CONFIG"

web_runtime=$(curl --fail --silent --show-error "$OD_MANUAL_TEST_URL/wp-content/ci-fixtures/runtime.php")
echo "WordPress / PHP / SAPI (Web): $web_runtime"
if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
    echo "- WordPress / PHP / SAPI (Web): $web_runtime" >> "$GITHUB_STEP_SUMMARY"
fi
[[ "$web_runtime" == "$WORDPRESS_VERSION / $PHP_SERIES."* ]]

"${wp_cli[@]}" core version
"${wp_cli[@]}" eval 'echo "PHP (CLI): ", PHP_VERSION, PHP_EOL;'
"${wp_cli[@]}" plugin install "/var/www/html/wp-content/ci-fixtures/$archive" --activate
for role in editor author contributor subscriber admin custom; do
    wp_role="$role"
    if [[ "$role" == admin ]]; then
        wp_role=administrator
    elif [[ "$role" == custom ]]; then
        wp_role=subscriber
    fi
    "${wp_cli[@]}" user create "manual-$role" "manual-$role@example.test" --role="$wp_role" --user_pass=manual-test-pass
done
"${wp_cli[@]}" user add-cap manual-custom od_manual_fixture_access
"${wp_cli[@]}" post create --post_type=post --post_status=publish \
    --post_name=od-manual-public-control --post_title='公開確認語 WordPress 投稿' \
    --post_content='公開経路の確認用本文'
