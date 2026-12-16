# OD Admin Manual 保守資料

## 対象と現状

対象はリポジトリルートの [od-admin-manual.php](../od-admin-manual.php)。プラグイン名は OD Admin Manual、スラッグ・Text Domain は `od-admin-manual`。2026-12-16 の INIT 時点で、ローカルは初回コミット前の `main`。GitHub CLI で `Olein-jp/od-admin-manual` が公開リポジトリであり、デフォルトブランチ名とリリース一覧が空であることを確認した。[GitHub リポジトリ](https://github.com/Olein-jp/od-admin-manual)

| 項目 | 現行の足場 | 1.0.0 の要件・未決事項 |
| --- | --- | --- |
| バージョンと機能 | 開発版 `0.0.0`。閲覧・インポート・検索・認可・バックアップを実装し、既存 GitHub Releases アップデーターを登録する。 | [要件](requirements.md) と [検証計画](testing.md) の製品版条件を完了してから版を進める。 |
| WordPress | 下限は 7.2。日常用 wp-env の Core は固定せず、隔離検証では 7.2 を指定した。 | リリース時点の最新安定版で再確認する。 |
| PHP | ヘッダーと Composer の下限は 8.3。依存解決対象は 8.3.0。wp-env とビルドの既定は 8.4。 | PHP 8.3 を下限、8.4 を推奨とする。 |
| 命名と著者 | `OleinDesign\AdminManual`。著者は Koji Kuno、Author URI は `https://olein-design.com`。 | 仕様書での開発者表記は Olein Design。ヘッダーはリポジトリ既定の著者表記を使う。 |
| 配布物 | 固定名 `od-admin-manual.zip`。MVP のコード、実行時依存、CSS、テンプレート、翻訳、ライセンス、`readme.txt` を同梱する。 | 版付き製品 ZIP の名前は、アップデーターのアセット取得との互換性を確認して決める。 |

## 実行環境と検証

- ルートで Node.js 22.13 以降、npm、PHP、Composer 2、Docker を使う。依存は `composer install` と `npm ci` で再現する。設定の根拠は [package.json](../package.json)、[composer.json](../composer.json)、[.wp-env.json](../.wp-env.json)。
- 起動・有効化・停止は [README](../README.md) の既存 npm スクリプトを使う。版固定、隔離、Core/PHP の実測、実行順、成功条件、必須／任意は [検証計画](testing.md) を参照する。
- 足場段階では、模擬 GitHub 応答を使った `0.0.1` への更新を確認した。MVP の実測結果と未検証項目は [検証計画](testing.md)、保存と認可の判断は [設計資料](architecture.md) に記録する。
- 保存が実装された後は、権限付きの本文、原文、相対リンク、保護画像を含む旧版データで更新・再有効化・テーマ変更・失敗回復を確認する。新旧のプラグイン版とデータ構造版を記録する。

## ホスティング要件

- WordPress 7.2 以上のシングルサイトと、Web リクエストを処理する PHP 8.3 以上で利用する。PHP 8.2 のセキュリティサポートは 2026-12-31 に終了するため製品版の下限を 8.3 とした。WordPress 7.2 は PHP 8.3 と 8.4 に対応し、ロック済みの実行時依存は PHP 8.3.0 の解決条件を満たす。日常運用には 8.4 を推奨する。[PHP のサポート期間](https://www.php.net/supported-versions.php) · [WordPress 7.2 のサーバー互換性](https://make.wordpress.org/hosting/handbook/compatibility/version/7-2/)
- エックスサーバーと ConoHa WING の公式案内では PHP 8.3 と 8.4 を選択できる。契約先では WordPress のサイトヘルスなどから Web 側の PHP 版と `zip`、`mbstring`、`fileinfo` を確認する。SSH の PHP が Web 側と異なる場合は Web 側の値を記録する。[エックスサーバーの PHP 設定](https://www.xserver.ne.jp/manual/man_program_php_ver.php) · [ConoHa WING の PHP 設定](https://support.conoha.jp/wing/faq/website-q/website-setting-q/)
- WordPress の DB ユーザーで専用テーブルを作成・更新できることを確認する。有効化後にテーブル接頭辞を含む `od_admin_manual_files` のエンジンが InnoDB であることと、同じ接続条件で `SELECT @@SESSION.max_allowed_packet;` の値を確認する。ファイルは1件ごとに原文または画像とメタデータを含む SQL 文で保存するため、パケット上限にはエスケープ後の SQL 文が収まる余裕が必要。画像の既定上限 10 MiB まで扱うときは 32 MiB 以上を設定の目安とし、利用する最大サイズの原稿で登録と書き出しを確認する。
- 設定画面の ZIP 上限は WordPress の `wp_max_upload_size()` とプラグインの ZIP 上限（既定 20 MiB）の小さい方。WordPress の値には PHP の `upload_max_filesize` と `post_max_size` が反映される。Web サーバーやプロキシの本文制限と、ファイル以外のフォームデータを含む POST 全体の大きさも確認する。既定の 20 MiB まで受け付ける場合、`upload_max_filesize` を 20 MiB 以上とし、`post_max_size` と Web 側の本文上限にフォームの付加分を見込む。
- 導入先の隔離サイトで配布 ZIP を有効化し、利用するサイズの ZIP でプレビュー・確定・表示・エクスポートまで行い、保存した原文と画像を照合する。隔離 Docker と Local での実測、実ホスティングの実施状況は [検証計画](testing.md#issue-1-の互換性検証) を参照する。

## 版管理と配布

配布方式は **既存の実装あり、GitHub 上での初回実行は未確認**。[release.yml](../.github/workflows/release.yml) は `X.Y.Z` タグの push で起動し、`contents: write` を持つ GitHub Actions のトークンで GitHub Release と ZIP アセットを作成する。ブランチによるフィルターはない。公開作業では対象コミット・タグ・ブランチと承認範囲を確認する。[GitHub Releases](https://github.com/Olein-jp/od-admin-manual/releases)

1. ローカルの梱包だけを試す場合は、ルートで開発依存を含む `composer install` を実行し、続けて `bash scripts/package-release.sh 0.0.0` を実行する。引数は対象コードのヘッダー `Version` と一致させる。ローカルの `dist/od-admin-manual.zip` に書き出す。ZIP の `vendor-scoped/` にはロック済みの実行時依存を分離して入れる。配布対象の追加は [梱包スクリプト](../scripts/package-release.sh) の対象に反映する。
2. 梱包時はヘッダー、内部バージョン定数、`readme.txt` の `Stable tag`、タグをスクリプトで照合する。製品候補では `CHANGELOG.md` と版付き ZIP 名もそろえる。`Tested up to` は WordPress の実測に基づく表記として管理する。
3. [検証計画](testing.md) の必須項目と ZIP の内容・実インストールを確認する。配布名の決定、保存データを持つ旧版からの更新、主要環境での検証を完了する。GitHub Releases の公開につながるタグの push も、WordPress.org への申請も、明示承認を得てから行う。

候補コミットの自動検証には [GitHub Actions の検証手順](testing.md#github-actions-の検証) を使う。検証結果と ZIP は Actions の実行に紐づき、公開の承認とタグ操作は上記の手順に従う。
4. 公開が承認され実行されたら、`gh run` と `gh release view <タグ>` で対象の実行結果・タグ・アセットを照合する。公開アセットのインストールと管理画面からの更新を隔離環境で確認する。失敗時はワークフローの失敗箇所と公開済みアセットの有無を確認し、公開状態と原因を確認したうえで再実行を判断する。

互換性の再検証、版更新、配布の依頼は、利用できる場合に `wp-plugin-maintenance` へ引き継ぐ。過去の結果は比較材料として使い、公開判定には対象版での新しい実測を使う。
