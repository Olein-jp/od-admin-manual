"""隔離サイトで公開 ZIP または模擬リリースの管理画面更新を検証する。"""

import argparse
from io import BytesIO
import json
from pathlib import Path
import re
from zipfile import ZipFile

from test_manual import Forms, IMAGE, POST, SETTINGS, VIEWER, Site, key


def check_update(previous_version, version, archive):
    admin = Site("admin", "password")
    editor = Site("manual-editor", "manual-test-pass")
    sample = archive.read_bytes()
    preview = admin.upload([("sample.zip", sample)])[2].decode()
    confirmation = Forms(preview).action("confirm")
    assert b"The manual was imported" in admin.request(POST, confirmation)[2]

    title = "製品版の更新確認"
    settings = next(
        form for form in Forms(admin.get(SETTINGS)).forms if form.get("option_page") == "od_admin_manual"
    )
    settings.update({
        "od_admin_manual_settings[title]": title,
        "od_admin_manual_settings[capability]": "edit_posts",
    })
    assert admin.request("/wp-admin/options.php", settings)[0] == 200

    def check_manual():
        exported = admin.request(POST, admin.form("export"))[2]
        with ZipFile(BytesIO(sample)) as before, ZipFile(BytesIO(exported)) as after:
            entries = {name for name in before.namelist() if not name.endswith("/")}
            assert entries == set(after.namelist())
            for name in entries:
                assert before.read(name) == after.read(name), name
        restricted = VIEWER + "&doc=" + key("maintenance.md")
        asset = POST + "?action=od_admin_manual_image&id=" + key("images/login.png")
        assert title in editor.get(VIEWER)
        assert "管理者向けの保守手順" in admin.get(restricted)
        assert "This manual page is unavailable" in editor.get(restricted)
        assert editor.request(asset)[2] == IMAGE
        assert Site().request(asset)[0] == 404

    check_manual()
    admin.get("/wp-admin/update-core.php?force-check=1")
    page = admin.get("/wp-admin/plugins.php")
    assert f"Version {previous_version} |" in page
    assert "There is a new version of OD Admin Manual available" in page
    assert f"View version {version} details" in page

    nonce = re.search(r'"ajax_nonce":"([^"]+)"', page).group(1)
    status, _, payload, _ = admin.request("/wp-admin/admin-ajax.php", {
        "action": "update-plugin",
        "_ajax_nonce": nonce,
        "plugin": "od-admin-manual/od-admin-manual.php",
        "slug": "od-admin-manual",
    })
    assert status == 200, (status, payload.decode()[:800])
    result = json.loads(payload)
    assert result["success"] and result["data"]["newVersion"] == f"Version {version}", result
    assert f"Version {version} |" in admin.get("/wp-admin/plugins.php")
    check_manual()
    print(f"{previous_version} → {version}: 管理画面で更新に成功し、原文・画像・設定・認可を維持しました。")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("previous_version")
    parser.add_argument("version")
    parser.add_argument("sample", type=Path)
    args = parser.parse_args()
    check_update(args.previous_version, args.version, args.sample)
