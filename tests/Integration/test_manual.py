"""隔離した WordPress で管理・閲覧・画像・エクスポートの経路を検証する。"""

from hashlib import sha256
from html.parser import HTMLParser
from http.cookiejar import CookieJar
from io import BytesIO
import os
from pathlib import Path
import unittest
from urllib.error import HTTPError
from urllib.parse import urlencode, urlsplit
from urllib.request import HTTPCookieProcessor, Request, build_opener
from uuid import uuid4
from zipfile import ZipFile

BASE = os.environ["OD_MANUAL_TEST_URL"].rstrip("/")
if urlsplit(BASE).hostname not in {"localhost", "127.0.0.1"}:
    raise RuntimeError("検証専用のローカル WordPress を指定してください。")

SETTINGS = "/wp-admin/admin.php?page=od-admin-manual-settings"
VIEWER = "/wp-admin/admin.php?page=od-admin-manual"
POST = "/wp-admin/admin-post.php"
EXAMPLE = Path(__file__).resolve().parents[2] / "examples" / "manual"
IMAGE = (EXAMPLE / "images/login.png").read_bytes()
IMAGE_FIXTURE = Path(__file__).resolve().parents[1] / "Fixtures" / "image-formats"
IMAGE_MIME_TYPES = {
    "png": "image/png",
    "jpg": "image/jpeg",
    "jpeg": "image/jpeg",
    "gif": "image/gif",
    "webp": "image/webp",
    "avif": "image/avif",
}


def key(path):
    return sha256(path.encode()).hexdigest()


class Forms(HTMLParser):
    def __init__(self, content):
        super().__init__()
        self.forms = []
        self.current = None
        self.feed(content)

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if tag == "form":
            self.current = {}
        if self.current is not None and tag == "input" and attrs.get("type") == "hidden":
            self.current[attrs.get("name")] = attrs.get("value", "")

    def handle_endtag(self, tag):
        if tag == "form" and self.current is not None:
            self.forms.append(self.current)
            self.current = None

    def action(self, name):
        return next(form for form in self.forms if form.get("action") == "od_admin_manual_" + name)


class Site:
    def __init__(self, login=None, password=None, *, base=BASE):
        self.base = base
        self.opener = build_opener(HTTPCookieProcessor(CookieJar()))
        if login:
            self.get("/wp-login.php")
            status, _, _, final = self.request(
                "/wp-login.php",
                {"log": login, "pwd": password, "testcookie": "1", "redirect_to": self.base + "/wp-admin/"},
            )
            if status != 200 or "/wp-login.php" in final:
                raise AssertionError(f"{login} でログインできません。")

    def request(self, path, data=None, content_type=None):
        headers = {"Content-Type": content_type} if content_type else {}
        if isinstance(data, dict):
            data = urlencode(data).encode()
        try:
            response = self.opener.open(Request(self.base + path, data=data, headers=headers), timeout=25)
        except HTTPError as error:
            response = error
        with response:
            return response.status, response.headers, response.read(), response.url

    def get(self, path):
        return self.request(path)[2].decode()

    def form(self, action):
        return Forms(self.get(SETTINGS)).action(action)

    def upload(self, files, *, action="import", field="manual_files[]", form=None):
        boundary = uuid4().hex
        body = []
        for name, value in (self.form(action) if form is None else form).items():
            body.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode())
        for name, value in files:
            part = (
                f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"; filename="{name}"'
                '\r\nContent-Type: application/octet-stream\r\n\r\n'
            )
            body.append(part.encode() + value + b"\r\n")
        body.append(f"--{boundary}--\r\n".encode())
        return self.request(POST, b"".join(body), f"multipart/form-data; boundary={boundary}")


def fixture():
    archive = BytesIO()
    fence = chr(96) * 3
    with ZipFile(archive, "w") as destination:
        for file in EXAMPLE.rglob("*"):
            if file.is_file():
                destination.write(file, "manual/" + file.relative_to(EXAMPLE).as_posix())
        destination.write(IMAGE_FIXTURE / "image-formats.md", "manual/image-formats.md")
        for extension in IMAGE_MIME_TYPES:
            path = f"images/sample.{extension}"
            destination.write(IMAGE_FIXTURE / path, f"manual/{path}")
        destination.writestr("manual/images/private.png", IMAGE)
        destination.writestr(
            "manual/private.md",
            "---\ncapability: manage_options\n---\n# 非公開資料\n\n限定検索語\n\n![](images/private.png)\n",
        )
        destination.writestr("manual/invalid.md", '---\ncapability: false\n---\n# 無効権限の資料')
        destination.writestr(
            "manual/render.md",
            (
                "---\ntitle: 検証ページ\nunknown: keep\n---\n# 検証ページ\n\n"
                "## 重複\n## 重複\n\n[内部リンク](basic/login.md#ログイン画面)\n\n部分**一致**検索\n\n"
                "- [x] 完了\n\n| 列 |\n| --- |\n| 値 |\n\n"
                f"{fence}php\n## 見出し風のコード\n{fence}\n\n"
                '<span data-foreign="strip-me">HTMLの本文</span>\n\n'
                "[不許可リンク](data:text/plain,ignored)\n"
            ).encode(),
        )
    return archive.getvalue()


class ManualIntegrationTest(unittest.TestCase):

    def test_manual_workflow(self):
        admin = Site("admin", "password")
        editor = Site("manual-editor", "manual-test-pass")
        subscriber = Site("manual-subscriber", "manual-test-pass")
        other_admin = Site("manual-admin", "manual-test-pass")
        archive = fixture()

        with self.subTest("T-007 プレビュー前後の分離"):
            self.assertNotIn("検証ページ", admin.get(VIEWER))
            status, _, response, _ = admin.upload([("fixture.zip", archive)])
            self.assertEqual(200, status)
            self.assertIn(b"Import preview", response)
            self.assertIn(b"This page will be hidden.", response)
            self.assertNotIn("検証ページ", admin.get(VIEWER))
            form = Forms(response.decode()).action("confirm")

        with self.subTest("T-006/T-010 別の利用者と Nonce を拒否"):
            self.assertEqual(403, editor.request(POST, form)[0])
            self.assertEqual(403, admin.request(POST, {"action": "od_admin_manual_confirm", "draft": form["draft"]})[0])
            other_response = other_admin.upload([("fixture.zip", archive)])
            other_form = Forms(other_response[2].decode()).action("confirm")
            self.assertIn(b"preview expired", other_admin.request(POST, dict(other_form, draft=form["draft"]))[2])

        with self.subTest("T-009 確定と古いプレビューの拒否"):
            self.assertIn(b"The manual was imported", admin.request(POST, form)[2])
            self.assertIn(b"preview expired", other_admin.request(POST, other_form)[2])
            self.assertIn("最初に確認すること", editor.get(VIEWER))

        with self.subTest("T-001/T-003/T-004/T-005/T-012 表示・構文"):
            page = editor.get(VIEWER + "&doc=" + key("render.md"))
            self.assertIn('id="重複"', page)
            self.assertIn('id="重複-2"', page)
            self.assertIn('type="checkbox"', page)
            self.assertIn("<table>", page)
            self.assertIn("見出し風のコード", page)
            self.assertNotIn('id="見出し風のコード"', page)
            self.assertNotIn('data-foreign', page)
            self.assertNotIn('href="data:', page)
            self.assertIn(key("basic/login.md"), page)
            self.assertIn('aria-current="page"', page)
            self.assertEqual(1, page.count('>検証ページ</h2>'))
            self.assertNotIn('od-admin-manual-css', editor.get("/wp-admin/"))

        with self.subTest("T-006/T-011 日本語部分一致と権限"):
            self.assertIn("ログイン方法", editor.get(VIEWER + "&" + urlencode({"manual_search": "ログイン"})))
            self.assertIn("検証ページ", editor.get(VIEWER + "&" + urlencode({"manual_search": "部分一致検索"})))
            private_search = VIEWER + "&" + urlencode({"manual_search": "限定検索語"})
            self.assertNotIn("非公開資料", editor.get(private_search))
            self.assertIn("非公開資料", admin.get(private_search))
            self.assertIn("This manual page is unavailable", editor.get(VIEWER + "&doc=" + key("private.md")))
            self.assertNotIn("非公開資料", editor.get(VIEWER))
            self.assertNotIn("無効権限の資料", admin.get(VIEWER))
            self.assertEqual(403, subscriber.request(VIEWER)[0])

        with self.subTest("T-005/T-006 画像配信"):
            endpoint = POST + "?action=od_admin_manual_image&id="
            status, headers, payload, _ = editor.request(endpoint + key("images/login.png"))
            self.assertEqual(200, status)
            self.assertEqual(IMAGE, payload)
            self.assertEqual("image/png", headers["Content-Type"])
            self.assertEqual("nosniff", headers["X-Content-Type-Options"])
            self.assertIn("no-store", headers["Cache-Control"])
            self.assertEqual(404, Site().request(endpoint + key("images/login.png"))[0])
            self.assertEqual(404, editor.request(endpoint + key("images/private.png"))[0])
            self.assertEqual(200, admin.request(endpoint + key("images/private.png"))[0])
            self.assertEqual(404, subscriber.request(endpoint + key("images/login.png"))[0])

        anonymous = Site()
        for extension, mime in IMAGE_MIME_TYPES.items():
            path = f"images/sample.{extension}"
            image_url = endpoint + key(path)
            with self.subTest("T-005/T-006 画像形式と認可", extension=extension):
                status, headers, payload, _ = admin.request(image_url)
                self.assertEqual(200, status)
                self.assertEqual(mime, headers["Content-Type"])
                self.assertEqual((IMAGE_FIXTURE / path).read_bytes(), payload)
                self.assertEqual("nosniff", headers["X-Content-Type-Options"])
                self.assertIn("no-store", headers["Cache-Control"])
                for visitor in (anonymous, editor, subscriber):
                    self.assertEqual(404, visitor.request(image_url)[0])

            with self.subTest("T-008 拡張子と実形式の不一致", extension=extension):
                actual = "gif" if extension == "png" else "png"
                mismatched = BytesIO()
                with ZipFile(mismatched, "w") as destination:
                    destination.write(IMAGE_FIXTURE / "image-formats.md", "image-formats.md")
                    destination.write(IMAGE_FIXTURE / f"images/sample.{actual}", path)
                status, _, response, _ = admin.upload([("mismatch.zip", mismatched.getvalue())])
                self.assertEqual(200, status)
                self.assertIn(b"The package contains an unsupported file or image format.", response)
                self.assertNotIn(b"Import preview", response)

        with self.subTest("T-008/T-009 失敗時の保持と原文の往復"):
            self.assertIn(b"invalid YAML", admin.upload([("broken.md", b"---\norder: [0,\n---\n# Bad")])[2])
            self.assertIn("最初に確認すること", editor.get(VIEWER))
            status, headers, payload, _ = admin.request(POST, admin.form("export"))
            self.assertEqual(200, status)
            self.assertEqual("application/zip", headers["Content-Type"])
            with ZipFile(BytesIO(archive)) as original, ZipFile(BytesIO(payload)) as exported:
                self.assertEqual(set(original.namelist()), set(exported.namelist()))
                for path in original.namelist():
                    self.assertEqual(original.read(path), exported.read(path), path)
            reimport = admin.upload([("fixture.zip", payload)])[2]
            for count in (b"Added: 0", b"Changed: 0", b"Removed: 0"):
                self.assertIn(count, reimport)
            self.assertIn(b"The manual was imported", admin.request(POST, Forms(reimport.decode()).action("confirm"))[2])

        with self.subTest("T-009 Markdown の追加と更新"):
            edits = admin.upload([("new.md", b"# New document"), ("faq.md", b"# Updated FAQ")])[2]
            for count in (b"Added: 1", b"Changed: 1", b"Removed: 0"):
                self.assertIn(count, edits)
            self.assertIn(b"The manual was imported", admin.request(POST, Forms(edits.decode()).action("confirm"))[2])
            self.assertIn("Updated FAQ", editor.get(VIEWER + "&doc=" + key("faq.md")))
            self.assertIn("最初に確認すること", editor.get(VIEWER))

        with self.subTest("T-010 設定と確認付き削除"):
            settings = next(form for form in Forms(admin.get(SETTINGS)).forms if form.get("option_page") == "od_admin_manual")
            settings.update({
                "od_admin_manual_settings[menu]": "Operations handbook",
                "od_admin_manual_settings[title]": "Client handbook",
                "od_admin_manual_settings[capability]": "read",
            })
            self.assertEqual(200, admin.request("/wp-admin/options.php", settings)[0])
            subscriber_page = subscriber.get(VIEWER)
            self.assertIn("Client handbook", subscriber_page)
            self.assertNotIn('type="search" id="od-admin-manual-search"', subscriber_page)
            form = admin.form("delete")
            self.assertIn(b"Confirm deletion before continuing", admin.request(POST, form)[2])
            self.assertIn("最初に確認すること", editor.get(VIEWER))
            form["confirm_delete"] = "1"
            self.assertIn(b"The manual was deleted", admin.request(POST, form)[2])
            self.assertIn("There are no manual pages", editor.get(VIEWER))


if __name__ == "__main__":
    unittest.main(verbosity=2)
