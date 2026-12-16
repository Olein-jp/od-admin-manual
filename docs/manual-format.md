# マニュアルの書き方

UTF-8 の `.md` または `.markdown` を1ファイルにつき1ページとして扱います。ZIP は直下に原稿を配置するか、1つのルートフォルダーの下にまとめます。下の例では `manual` をZIPにします。ディレクトリ名はカテゴリーになりません。

```text
manual/
  introduction.md
  basic/
    login.md
  images/
    login.png
```

各原稿の先頭に任意で YAML Front Matter を置けます。

```markdown
---
title: ログイン方法
order: 0
category: 基本操作
category_order: 10
description: ログイン画面の使い方です。
updated: "2026-12-16"
capability: edit_posts
---

# ログイン方法

## ログイン画面

![ログイン画面](../images/login.png)

[はじめに](../introduction.md#最初に確認すること)
```

| 項目 | 型と意味 |
| --- | --- |
| `title` | 文字列。省略時は最初の H1、次いでファイル名。 |
| `order` | 0以上の整数。0が最優先、同順位は相対パス順、未指定は後。 |
| `category` | 文字列。未指定のページは分類見出しを付けず目次の先頭に置く。 |
| `category_order` | 0以上の整数。カテゴリー内の最小値を使い、同順位は名前順、未指定は後。 |
| `description` | 文字列。ページ概要と検索に使用。 |
| `updated` | 文字列。日付は引用符で囲む。 |
| `capability` | 文字列。サイトの閲覧権限に追加で要求する権限。値が不正なページは非表示。 |

見出し、箇条書き・タスクリスト、表、リンク、画像その他の CommonMark/GFM 構文を使えます。H2・H3 からページ内目次を作ります。見出しへのリンクには、見出し文字列を小文字にして空白と句読点をハイフンにした ID を使います。同名見出しの2個目以降には `-2`、`-3` が付きます。生 HTML、ショートコード、実行コード、外部画像、YAML のエイリアスは利用対象外です。

画像は PNG・JPEG・GIF・WebP・AVIF を、原稿からの相対パスで参照します。原稿間リンクも相対パスで記述します。パッケージの外への参照は拒否し、外部リンクの許可スキームは HTTP、HTTPS、mailto です。ZIP の既定上限は20 MiB、展開後100 MiB、500エントリ、深度12です。Markdown は1ファイル1 MiB、画像は10 MiBまでです。サーバーの上限が低い場合は、その制限が適用されます。

[サンプル](../examples/manual/introduction.md) を試す場合は `bash scripts/package-example.sh` で ZIP にしてインポートしてください。
