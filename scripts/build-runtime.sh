#!/usr/bin/env bash
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
target=$(cd "${1:-$root}" && pwd)
scoper="$root/vendor/bin/php-scoper"

if [[ ! -x "$scoper" ]]; then
    echo '実行時依存を生成するには開発依存を含めて composer install を実行してください。' >&2
    exit 1
fi

stage=$(mktemp -d "$target/.od-admin-manual-runtime.XXXXXX")
trap 'rm -rf "$stage"' EXIT
cp "$root/composer.json" "$root/composer.lock" "$stage/"
cp -R "$target/src" "$stage/src"

export COMPOSER_VENDOR_DIR="$stage/vendor-scoped"
composer --working-dir="$stage" install --no-dev --no-scripts --no-interaction --prefer-dist

(
    cd "$COMPOSER_VENDOR_DIR"
    # Composer のローダー本体を除き、依存コードとオートロード用メタデータを変換する。
    packages=()
    for directory in */; do
        case "$directory" in
            bin/|composer/) continue ;;
        esac
        packages+=("$directory")
    done
    "$scoper" scope --config="$root/scripts/scoper.inc.php" --output-dir="$stage/scoped" \
        --quiet --no-interaction composer/installed.json "${packages[@]}"
)

cp -R "$stage/scoped/." "$COMPOSER_VENDOR_DIR/"
# 開発側の Composer ローダーと初期化クラス名が衝突しないようにする。
composer --working-dir="$stage" config autoloader-suffix ODAdminManualScoped
composer --working-dir="$stage" dump-autoload --no-dev --no-scripts --classmap-authoritative

if [[ -d "$target/vendor-scoped" ]]; then
    mv "$target/vendor-scoped" "$stage/previous"
fi
if ! mv "$COMPOSER_VENDOR_DIR" "$target/vendor-scoped"; then
    if [[ -d "$stage/previous" ]]; then
        mv "$stage/previous" "$target/vendor-scoped"
    fi
    exit 1
fi
