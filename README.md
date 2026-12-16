# OD Admin Manual

WordPress の管理画面で、Markdown の運用マニュアルを閲覧・検索できます。MVP の開発版では、Markdown と ZIP のインポート、ページ・画像の権限管理、ZIP バックアップ、印刷に対応します。

[使い方](docs/user-guide.md) · [マニュアルの書き方](docs/manual-format.md) · [要件](docs/requirements.md) · [検証計画](docs/testing.md)

初回製品版 `1.0.0` は WordPress 7.2 以上、PHP 8.3 以上のシングルサイトを対象とします。PHP 8.4 を推奨します。PHP の `zip`、`mbstring`、`fileinfo` 拡張と、InnoDB でテーブルを作成・更新できる WordPress 用データベースが必要です。

ZIP を登録する前に、プラグインの設定画面に表示されるアップロード上限と、サーバーのリクエストサイズおよび DB の `max_allowed_packet` を確認してください。導入先での照合手順は [保守資料](docs/maintenance.md#ホスティング要件) を参照してください。

## ローカル開発

Node.js 22.13 以降、npm、PHP、Composer 2、Docker が必要です。開発環境の WordPress は PHP 8.4 で起動します。

```sh
composer install
npm ci
npm run env:start
npm run env:cli -- plugin activate od-admin-manual
composer lint
composer test
```

管理画面は [http://localhost:8888/wp-admin/](http://localhost:8888/wp-admin/) です。既定のユーザー名は `admin`、パスワードは `password` です。停止するには `npm run env:stop` を使います。

日本語サンプル ZIP は `bash scripts/package-example.sh` で `dist/od-admin-manual-example.zip` に生成できます。隔離サイトでの HTTP 統合・Playwright テストは [検証計画](docs/testing.md) を参照してください。

## リリース

タグを GitHub にプッシュすると公開が始まるため、公開の明示承認を得てから実施してください。製品版の配布条件と版管理は [保守資料](docs/maintenance.md) を参照してください。

1. [od-admin-manual.php](od-admin-manual.php) の `Version` と `VERSION`、[readme.txt](readme.txt) の `Stable tag`、[変更履歴](CHANGELOG.md) の版をそろえます。`Tested up to` には実測した WordPress の系列を記載します。
2. `composer install` の後、`bash scripts/package-release.sh 1.0.0` で `dist/od-admin-manual-1.0.0.zip` を作成し、[検証計画](docs/testing.md#issue-9-の配布と更新の検証) に従って確認します。
3. 公開の明示承認を得てから、検証済みコミットにヘッダーの版と同じタグを設定し、GitHub に push します。GitHub Actions が同じ名前の ZIP を生成し、[GitHub Releases](https://github.com/Olein-jp/od-admin-manual/releases) の唯一のアセットとして公開します。

## WordPress でのインストールと更新

1. 初回は GitHub Releases のアセットから、`od-admin-manual-1.0.0.zip` のような版付き ZIP をダウンロードします。
2. WordPress 管理画面の **プラグイン → 新規プラグインを追加 → プラグインのアップロード** から ZIP をインストールし、有効化します。
3. 新しいリリースの公開後に **ダッシュボード → 更新 → もう一度確認する** を実行すると、利用可能な更新が表示されます。**プラグイン** 画面からも更新できます。

更新の取得には公開リポジトリ `Olein-jp/od-admin-manual` への接続が必要です。既に登録したマニュアルの閲覧・検索・管理はサイト内で完結します。
