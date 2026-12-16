"""配布 ZIP の構成と Composer の同梱依存を照合する。"""

import json
from pathlib import Path, PurePosixPath
import sys
from zipfile import ZipFile

root = Path(__file__).resolve().parents[1]
slug = "od-admin-manual"
source_files = {f"{slug}.php", "uninstall.php", "LICENSE", "readme.txt", "CHANGELOG.md"}
for directory in ("assets", "languages", "src", "templates"):
    source_files.update(
        path.relative_to(root).as_posix()
        for path in (root / directory).rglob("*")
        if path.is_file()
    )

legacy_requester = "vendor/inc2734/wp-github-plugin-updater/src/App/Model/Requester.php"

with ZipFile(sys.argv[1]) as archive:
    files = set()
    for member in archive.infolist():
        parts = member.filename.rstrip("/").split("/")
        if parts[0] != slug or any(part in {"", ".", ".."} for part in parts):
            sys.exit(f"配布 ZIP のパスが不正です。 {member.filename}")
        if not member.is_dir():
            relative = "/".join(parts[1:])
            if relative in files:
                sys.exit(f"配布 ZIP に同じファイルが重複しています。 {relative}")
            files.add(relative)

    bundled_sources = {path for path in files if not path.startswith("vendor-scoped/") and path != legacy_requester}
    if bundled_sources != source_files:
        sys.exit(
            f"配布 ZIP の構成が不正です。 不足 {sorted(source_files - bundled_sources)}、"
            f"余分 {sorted(bundled_sources - source_files)}"
        )
    for path in sorted(source_files):
        if archive.read(f"{slug}/{path}") != (root / path).read_bytes():
            sys.exit(f"配布 ZIP のファイルが作業ツリーと一致しません。 {path}")

    if legacy_requester not in files or archive.read(f"{slug}/{legacy_requester}") != (root / legacy_requester).read_bytes():
        sys.exit("旧版の更新リクエストに必要な Requester が同梱されていません。")

    installed = json.loads(archive.read(f"{slug}/vendor-scoped/composer/installed.json"))
    lock = json.loads((root / "composer.lock").read_text())
    expected = {package["name"]: package["version"] for package in lock["packages"]}
    actual = {package["name"]: package["version"] for package in installed["packages"]}
    if actual != expected or installed.get("dev") is not False:
        sys.exit("配布 ZIP の Composer 依存がロック済みの本番依存と一致しません。")

    vendor_roots = {"vendor-scoped/autoload.php", "vendor-scoped/composer/"}
    vendor_roots.update(
        f"vendor-scoped/{package['name']}/" for package in installed["packages"]
        if package["type"] != "metapackage"
    )
    vendor_binaries = {
        f"vendor-scoped/bin/{PurePosixPath(binary).name}"
        for package in lock["packages"]
        for binary in package.get("bin", [])
    }
    if not vendor_binaries <= files:
        sys.exit("配布 ZIP に Composer のバイナリが不足しています。")
    if any(not any(path.startswith(prefix) for path in files) for prefix in vendor_roots):
        sys.exit("配布 ZIP に Composer の実行時ファイルが不足しています。")
    for path in files - bundled_sources - {legacy_requester}:
        vendor, owner, *rest = PurePosixPath(path).parts
        if path == "vendor-scoped/autoload.php" or owner == "composer" or path in vendor_binaries:
            continue
        if not rest or f"{vendor}/{owner}/{rest[0]}/" not in vendor_roots:
            sys.exit(f"配布 ZIP に想定外の Composer ファイルがあります。 {path}")

print(f"配布 ZIP を確認しました。 {len(files)} ファイル、実行時依存 {len(actual)} 件。")
