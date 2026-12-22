"""隔離サイトで配布用 PDF・ZIP の登録、認可と配信を確認する。"""

from io import BytesIO
import unittest
from urllib.parse import quote
from zipfile import ZipFile

from test_manual import POST, SETTINGS, VIEWER, Forms, Site

DOWNLOAD = POST + "?action=od_admin_manual_download"
SAVED = b"The download file was saved."
REMOVED = b"The download file was removed."
FORMAT = b"Choose a valid PDF or ZIP file with the matching extension."


def blank_pdf():
    output = b"%PDF-1.4\n"
    offsets = []
    objects = (
        b"<< /Type /Catalog /Pages 2 0 R >>",
        b"<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << >> >>",
    )
    for index, value in enumerate(objects, 1):
        offsets.append(len(output))
        output += f"{index} 0 obj\n".encode() + value + b"\nendobj\n"
    xref = len(output)
    output += b"xref\n0 4\n0000000000 65535 f \n"
    output += b"".join(f"{offset:010d} 00000 n \n".encode() for offset in offsets)
    return output + f"trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n".encode()


def upload_download(site, filename, payload, form=None):
    return site.upload([(filename, payload)], action="save_download", field="manual_download", form=form)


class DownloadIntegrationTest(unittest.TestCase):
    def setUp(self):
        self.admin = Site("admin", "password")
        self.editor = Site("manual-editor", "manual-test-pass")
        self.subscriber = Site("manual-subscriber", "manual-test-pass")
        self.anonymous = Site()
        self.addCleanup(self.set_capability, "edit_posts")
        self.addCleanup(self.remove_download)
        self.set_capability("edit_posts")
        self.remove_download()

    def set_capability(self, capability):
        forms = Forms(self.admin.get(SETTINGS)).forms
        form = next(form for form in forms if form.get("option_page") == "od_admin_manual")
        form["od_admin_manual_settings[capability]"] = capability
        self.assertIn(b"Settings saved.", self.admin.request("/wp-admin/options.php", form)[2])

    def remove_download(self):
        html = self.admin.get(SETTINGS)
        if "od_admin_manual_delete_download" in html:
            form = Forms(html).action("delete_download")
            self.assertIn(REMOVED, self.admin.request(POST, form)[2])

    def assert_download(self, site, name, mime, expected):
        status, headers, payload, _ = site.request(DOWNLOAD)
        self.assertEqual(200, status)
        self.assertEqual(expected, payload)
        self.assertEqual(mime, headers["Content-Type"])
        self.assertEqual(str(len(expected)), headers["Content-Length"])
        self.assertEqual("nosniff", headers["X-Content-Type-Options"])
        self.assertEqual("private, no-store", headers["Cache-Control"])
        self.assertIn("attachment;", headers["Content-Disposition"])
        self.assertIn("filename*=UTF-8''" + quote(name), headers["Content-Disposition"])

    def assert_unavailable(self, site):
        status, headers, payload, _ = site.request(DOWNLOAD)
        self.assertEqual(404, status)
        self.assertEqual(b"", payload)
        self.assertIn("no-store", headers["Cache-Control"])

    def test_registration_replacement_and_permissions(self):
        pdf = blank_pdf()
        self.assertNotIn("Download PDF", self.editor.get(VIEWER))
        self.assertNotIn("Download ZIP", self.editor.get(VIEWER))
        self.assert_unavailable(self.editor)

        body = upload_download(self.admin, "運用資料.pdf", pdf)[2]
        self.assertIn(SAVED, body)
        self.assertIn("運用資料.pdf (PDF)", body.decode())
        self.assertIn("Download PDF", self.editor.get(VIEWER))
        self.assert_download(self.editor, "運用資料.pdf", "application/pdf", pdf)
        self.assert_unavailable(self.anonymous)
        self.assert_unavailable(self.subscriber)

        # 配信時に現在の閲覧設定を適用する。
        self.set_capability("read")
        self.assert_download(self.subscriber, "運用資料.pdf", "application/pdf", pdf)
        self.set_capability("edit_posts")
        self.assert_unavailable(self.subscriber)

        buffer = BytesIO()
        with ZipFile(buffer, "w") as archive:
            archive.writestr("manual.pdf", pdf)
        zipped = buffer.getvalue()
        for name, payload in (("spoof.pdf", zipped), ("spoof.zip", pdf), ("truncated.zip", zipped[:-10])):
            with self.subTest(filename=name):
                self.assertIn(FORMAT, upload_download(self.admin, name, payload)[2])
                self.assert_download(self.editor, "運用資料.pdf", "application/pdf", pdf)

        too_large = pdf + b" " * (10 * 1024 * 1024)
        self.assertIn(b"within the download upload limit", upload_download(self.admin, "large.pdf", too_large)[2])
        self.assert_download(self.editor, "運用資料.pdf", "application/pdf", pdf)

        save = self.admin.form("save_download")
        remove = self.admin.form("delete_download")
        self.assertEqual(403, upload_download(self.editor, "guide.zip", zipped, save)[0])
        self.assertEqual(403, self.editor.request(POST, remove)[0])
        self.assertEqual(403, upload_download(self.admin, "guide.zip", zipped, {"action": save["action"]})[0])
        self.assertEqual(403, self.admin.request(POST, {"action": remove["action"]})[0])
        self.assert_download(self.editor, "運用資料.pdf", "application/pdf", pdf)

        self.assertIn(SAVED, upload_download(self.admin, "guide.zip", zipped)[2])
        self.assertIn("guide.zip (ZIP)", self.admin.get(SETTINGS))
        self.assertIn("Download ZIP", self.editor.get(VIEWER))
        self.assertNotIn("Download PDF", self.editor.get(VIEWER))
        self.assert_download(self.editor, "guide.zip", "application/zip", zipped)

        source = b"# Download check\n\nMarkdown source."
        imported = self.admin.upload([("manual.zip", self.markdown_archive(source))])[2]
        confirm = Forms(imported.decode()).action("confirm")
        self.assertIn(b"The manual was imported.", self.admin.request(POST, confirm)[2])
        self.addCleanup(self.remove_manual)
        exported = self.admin.request(POST, self.admin.form("export"))[2]
        with ZipFile(BytesIO(exported)) as backup:
            self.assertEqual(["manual/check.md"], backup.namelist())
            self.assertEqual(source, backup.read("manual/check.md"))
        self.remove_manual()
        self.assert_download(self.editor, "guide.zip", "application/zip", zipped)

        self.remove_download()
        self.assertNotIn("Download ZIP", self.editor.get(VIEWER))
        self.assert_unavailable(self.editor)

    def remove_manual(self):
        forms = Forms(self.admin.get(SETTINGS))
        form = next((form for form in forms.forms if form.get("action") == "od_admin_manual_delete"), None)
        if form:
            self.assertIn(b"The manual was deleted.", self.admin.request(POST, dict(form, confirm_delete="1"))[2])

    @staticmethod
    def markdown_archive(source):
        buffer = BytesIO()
        with ZipFile(buffer, "w") as archive:
            archive.writestr("check.md", source)
        return buffer.getvalue()
