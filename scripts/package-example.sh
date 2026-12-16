#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
mkdir -p dist
output="$PWD/dist/od-admin-manual-example.zip"
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
(
    cd examples
    zip -qr "$stage/example.zip" manual -x '*/.DS_Store'
)
mv "$stage/example.zip" "$output"
