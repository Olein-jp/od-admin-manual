"""WordPress の閲覧権限、共有画像、公開経路を HTTP で確認する。"""

from io import BytesIO
import json
import re
import unittest
from urllib.parse import urlencode, urlsplit
from xml.etree import ElementTree
from zipfile import ZipFile

from test_manual import Forms, IMAGE, POST, SETTINGS, VIEWER, Site, key

CUSTOM = "od_manual_fixture_access"
QUERY = "公開確認語"
PUBLIC_SLUG = "od-manual-public-control"
TITLES = {
    "first": "導入資料",
    "author": "投稿者資料",
    "custom": "特別資料",
    "admin": "管理者限定資料",
    "last": "末尾資料",
}
CAPABILITIES = {"author": "publish_posts", "custom": CUSTOM, "admin": "manage_options"}
IMAGE_URL = POST + "?action=od_admin_manual_image&id=" + key("images/shared.png")
MATRIX = {
    "edit_posts": {
        "admin": ("first", "author", "admin", "last"),
        "editor": ("first", "author", "last"),
        "author": ("first", "author", "last"),
        "contributor": ("first", "last"),
        "subscriber": (),
        "custom": (),
    },
    "read": {
        "admin": ("first", "author", "admin", "last"),
        "editor": ("first", "author", "last"),
        "author": ("first", "author", "last"),
        "contributor": ("first", "last"),
        "subscriber": ("first", "last"),
        "custom": ("first", "custom", "last"),
    },
    CUSTOM: {
        "admin": (),
        "editor": (),
        "author": (),
        "contributor": (),
        "subscriber": (),
        "custom": ("first", "custom", "last"),
    },
}


def document(name, order, image=False, updated=False):
    capability = f"capability: {CAPABILITIES[name]}\n" if name in CAPABILITIES else ""
    revision = "（改訂後）" if updated else ""
    reference = "\n![共有画像](images/shared.png)\n" if image else ""
    return (
        f"---\n{capability}category: 回帰検証\norder: {order}\n---\n"
        f"# {TITLES[name]}\n\n{QUERY} {TITLES[name]}の抜粋{revision}\n{reference}"
    ).encode()


def access_archive():
    archive = BytesIO()
    with ZipFile(archive, "w") as destination:
        for order, name in enumerate(TITLES):
            destination.writestr(name + ".md", document(name, order, name in {"author", "custom"}))
        destination.writestr("images/shared.png", IMAGE)
    return archive.getvalue()


def doc_ids(html):
    return re.findall(r'doc=([0-9a-f]{64})"', html)


def section(html, start, end):
    return html.split(start, 1)[1].split(end, 1)[0] if start in html else ""


class AccessIntegrationTest(unittest.TestCase):
    def setUp(self):
        self.admin = Site("admin", "password")
        self.anonymous = Site()
        self.addCleanup(self.save_settings, "edit_posts")
        self.addCleanup(self.delete_manual)
        self.save_settings("edit_posts")
        self.publish("access.zip", access_archive())

    def save_settings(self, capability):
        status, _, html, _ = self.admin.request(SETTINGS)
        self.assertEqual(200, status)
        form = next(form for form in Forms(html.decode()).forms if form.get("option_page") == "od_admin_manual")
        form.update({
            "od_admin_manual_settings[capability]": capability,
            "od_admin_manual_settings[navigation]": "1",
            "od_admin_manual_settings[search]": "1",
            "od_admin_manual_settings[toc]": "1",
            "od_admin_manual_settings[updated]": "1",
        })
        self.assertIn(b"Settings saved.", self.admin.request("/wp-admin/options.php", form)[2])

    def publish(self, filename, payload):
        status, _, html, _ = self.admin.upload([(filename, payload)])
        self.assertEqual(200, status)
        self.assertIn(b"Import preview", html)
        form = Forms(html.decode()).action("confirm")
        self.assertIn(b"The manual was imported", self.admin.request(POST, form)[2])

    def delete_manual(self):
        form = dict(self.admin.form("delete"), confirm_delete="1")
        self.assertIn(b"The manual was deleted", self.admin.request(POST, form)[2])

    def test_distribution_routes_removed(self):
        editor = Site("manual-editor", "manual-test-pass")
        self.assertNotIn("od-admin-manual-download-file", self.admin.get(SETTINGS))
        self.assertNotIn("od_admin_manual_download", editor.get(VIEWER))

        path = POST + "?action=od_admin_manual_download"
        for site in (self.admin, editor, self.anonymous):
            self.assertEqual(400, site.request(path)[0])

        for action in ("od_admin_manual_save_download", "od_admin_manual_delete_download"):
            self.assertEqual(400, self.admin.request(POST, {"action": action})[0])

    def assert_image(self, site, allowed):
        status, headers, payload, _ = site.request(IMAGE_URL)
        self.assertEqual(200 if allowed else 404, status)
        directives = {item.strip().lower() for item in headers.get("Cache-Control", "").split(",")}
        self.assertTrue({"no-store", "private"} <= directives, directives)
        self.assertNotIn("public", directives)
        if allowed:
            self.assertEqual(IMAGE, payload)
            self.assertEqual("image/png", headers["Content-Type"])
            self.assertEqual("nosniff", headers["X-Content-Type-Options"])
        else:
            self.assertEqual(b"", payload)

    def assert_view(self, role, site, allowed, updated=False):
        ids = [key(name + ".md") for name in allowed]
        for name, title in TITLES.items():
            status, _, body, final = site.request(VIEWER + "&doc=" + key(name + ".md"))
            page = body.decode()
            if role == "anonymous":
                self.assertEqual("/wp-login.php", urlsplit(final).path)
            else:
                self.assertEqual(200 if allowed or role == "admin" else 403, status)
            contents = section(page, 'aria-label="Manual contents">', "</nav>")
            article = section(page, "<article>", "</article>")
            pagination = section(page, 'aria-label="Adjacent manual pages">', "</nav>")
            self.assertEqual(ids, doc_ids(contents))
            if name in allowed:
                index = allowed.index(name)
                self.assertIn(title + "の抜粋", article)
                adjacent = []
                if index:
                    adjacent.append(("prev", ids[index - 1]))
                if index + 1 < len(ids):
                    adjacent.append(("next", ids[index + 1]))
                self.assertEqual(adjacent, re.findall(r'rel="(prev|next)"[^>]*doc=([0-9a-f]{64})"', pagination))
            else:
                self.assertEqual("", article)
                self.assertEqual("", pagination)
                self.assertNotIn(title, page)
                if allowed:
                    self.assertIn("This manual page is unavailable", page)
                elif role == "admin":
                    self.assertIn("You cannot view this manual.", page)
            for hidden in TITLES.keys() - set(allowed):
                self.assertNotIn(TITLES[hidden], page)

        search = site.get(VIEWER + "&" + urlencode({"manual_search": QUERY}))
        results = section(search, '<ul class="od-admin-manual-results">', "</ul>")
        self.assertCountEqual(ids, doc_ids(results))
        self.assertEqual(len(ids), results.count("<li>"))
        excerpts = re.findall(r"<p>([^<]*)</p>", results)
        for name, title in TITLES.items():
            if name in allowed:
                excerpt = QUERY + " " + title + "の抜粋"
                if updated and name == "custom":
                    excerpt += "（改訂後）"
                self.assertTrue(any(excerpt in result for result in excerpts), excerpts)
            else:
                self.assertNotIn(title, search)

        if allowed and "admin" not in allowed:
            hidden_only = site.get(VIEWER + "&" + urlencode({"manual_search": TITLES["admin"]}))
            self.assertIn("No matching pages.", hidden_only)
            self.assertNotIn('class="od-admin-manual-results"', hidden_only)

    def test_role_matrix_and_image_after_changes(self):
        sites = {
            role: self.admin if role == "admin" else Site("manual-" + role, "manual-test-pass")
            for role in MATRIX["read"]
        }
        sites["anonymous"] = self.anonymous
        for capability, roles in MATRIX.items():
            with self.subTest(capability=capability):
                self.save_settings(capability)
                for role, site in sites.items():
                    with self.subTest(role=role):
                        allowed = roles.get(role, ())
                        self.assert_view(role, site, allowed)
                        self.assert_image(site, bool({"author", "custom"}.intersection(allowed)))
                self.assertEqual(200, self.admin.request(SETTINGS)[0])
                self.assertEqual(403, sites["custom"].request(SETTINGS)[0])

        self.save_settings("read")
        # ID が同じ画像から参照元を1件外す。投稿者の参照は維持する。
        self.publish("custom.md", document("custom", 2, updated=True))
        for role, site in sites.items():
            with self.subTest(role=role, update="共有画像の参照を削除"):
                allowed = MATRIX["read"].get(role, ())
                self.assert_view(role, site, allowed, updated=True)
                self.assert_image(site, "author" in allowed)
        self.publish("custom.md", document("custom", 2, image=True, updated=True))
        self.assert_image(sites["custom"], True)

    def public_response(self, site, path="/", **query):
        url = path + ("?" + urlencode(query) if query else "")
        status, _, payload, _ = site.request(url)
        self.assertEqual(200, status, url)
        page = payload.decode()
        for name, title in TITLES.items():
            self.assertNotIn(title, page)
            self.assertNotIn(key(name + ".md"), page)
        self.assertNotIn(key("images/shared.png"), page)
        return page

    def test_public_routes(self):
        self.save_settings("read")
        for site in (self.anonymous, self.admin):
            with self.subTest(logged_in=site is self.admin):
                posts = json.loads(self.public_response(site, rest_route="/wp/v2/posts", search=QUERY))
                self.assertEqual([PUBLIC_SLUG], [post["slug"] for post in posts])
                post_id = posts[0]["id"]
                results = json.loads(self.public_response(site, rest_route="/wp/v2/search", search=QUERY))
                self.assertEqual([post_id], [result["id"] for result in results])
                self.assertEqual([], json.loads(self.public_response(site, rest_route="/wp/v2/media", search=QUERY)))
                routes = json.loads(self.public_response(site, rest_route="/"))["routes"]
                self.assertFalse(any("od-admin-manual" in route or "od_admin_manual" in route for route in routes))
                self.assertIn(QUERY + " WordPress 投稿", self.public_response(site, s=QUERY))
                for query in ({"feed": "rss2"}, {"feed": "rss2", "s": QUERY}):
                    feed = ElementTree.fromstring(self.public_response(site, **query))
                    self.assertIn(QUERY + " WordPress 投稿", [item.text for item in feed.findall("./channel/item/title")])
                sitemap_ns = {"s": "http://www.sitemaps.org/schemas/sitemap/0.9"}
                index = ElementTree.fromstring(self.public_response(site, sitemap="index"))
                locations = []
                for item in index.findall("./s:sitemap/s:loc", sitemap_ns):
                    url = urlsplit(item.text)
                    path = url.path + ("?" + url.query if url.query else "")
                    sitemap = ElementTree.fromstring(self.public_response(site, path))
                    locations.extend(item.text for item in sitemap.findall("./s:url/s:loc", sitemap_ns))
                self.assertIn(posts[0]["link"], locations)
