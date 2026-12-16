#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

tag=${1:-}
if [[ ! "$tag" =~ ^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]]; then
    echo 'リリースタグを X.Y.Z 形式で指定してください。' >&2
    exit 1
fi

slug=od-admin-manual
version=$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+)[[:space:]]*$/\1/p' "$slug.php")
if [[ "$tag" != "$version" ]]; then
    echo "タグ $tag とプラグインヘッダーの Version $version が一致しません。" >&2
    exit 1
fi

stable_tag=$(sed -nE 's/^Stable tag:[[:space:]]*([^[:space:]]+)[[:space:]]*$/\1/p' readme.txt)
internal_version=$(sed -nE "s/^const VERSION = '([^']+)';$/\1/p" "$slug.php")
if [[ "$version" != "$stable_tag" || "$version" != "$internal_version" ]]; then
    echo 'プラグインヘッダー、VERSION 定数、readme.txt の Stable tag をそろえてください。' >&2
    exit 1
fi

changelog_version=$(awk '/^## / { print $2; exit }' CHANGELOG.md)
if [[ "$version" != "$changelog_version" ]]; then
    echo 'CHANGELOG.md の最新バージョンをプラグインヘッダーとそろえてください。' >&2
    exit 1
fi

archive="$slug-$version.zip"
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
plugin="$stage/$slug"
mkdir -p "$plugin" dist

cp "$slug.php" uninstall.php LICENSE readme.txt CHANGELOG.md "$plugin/"
cp -R src assets templates languages "$plugin/"
bash scripts/build-runtime.sh "$plugin"

# 0.0.0 の更新リクエストでは、ファイル置換後も旧オートローダーが動く。
# そのリクエストが遅延ロードするクラスだけを旧パスにも配置する。
legacy_requester=inc2734/wp-github-plugin-updater/src/App/Model/Requester.php
mkdir -p "$plugin/vendor/$(dirname "$legacy_requester")"
cp "vendor/$legacy_requester" "$plugin/vendor/$legacy_requester"

(
    cd "$stage"
    zip -qr "$archive" "$slug" -x '*/.github/*'
)
mv "$stage/$archive" "dist/$archive"
