#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
xgettext --language=PHP --from-code=UTF-8 --package-name="OD Admin Manual" \
    --keyword=__:1 --keyword=esc_html__:1 --keyword=esc_html_e:1 --keyword=esc_attr_e:1 \
    --add-comments=translators: --output=languages/od-admin-manual.pot \
    od-admin-manual.php src/*.php templates/*.php
