# OD Admin Manual 保守資料

## 対象と現状

対象はリポジトリルートの [od-admin-manual.php](../od-admin-manual.php)。プラグイン名は OD Admin Manual、スラッグ・Text Domain は `od-admin-manual`。2026-12-16 の INIT 時点で、ローカルは初回コミット前の `main`。GitHub CLI で `Olein-jp/od-admin-manual` が公開リポジトリであり、デフォルトブランチ名とリリース一覧が空であることを確認した。[GitHub リポジトリ](https://github.com/Olein-jp/od-admin-manual)

| 項目 | 現行の足場 | 1.0.0 の要件・未決事項 |
| --- | --- | --- |
| バージョンと機能 | 開発版 `0.0.0`。閲覧・インポート・検索・認可・バックアップを実装し、既存 GitHub Releases アップデーターを登録する。 | [要件](requirements.md) と [検証計画](testing.md) の製品版条件を完了してから版を進める。 |
| WordPress | 下限は 7.2。日常用 wp-env の Core は固定せず、隔離検証では 7.2 を指定した。 | リリース時点の最新安定版で再確認する。 |
| PHP | ヘッダー、Composer の下限・依存解決対象は 8.2。wp-env とビルドの既定は 8.4。 | 製品版の下限はレンタルサーバーでの利用可能性と採用依存を確認して確定する。 |
| 命名と著者 | `OleinDesign\AdminManual`。著者は Koji Kuno、Author URI は `https://olein-design.com`。 | 仕様書での開発者表記は Olein Design。ヘッダーはリポジトリ既定の著者表記を使う。 |
| 配布物 | 固定名 `od-admin-manual.zip`。MVP のコード、実行時依存、CSS、テンプレート、翻訳、ライセンス、`readme.txt` を同梱する。 | 版付き製品 ZIP の名前は、アップデーターのアセット取得との互換性を確認して決める。 |

## 実行環境と検証

- ルートで Node.js 22.13 以降、npm、PHP、Composer 2、Docker を使う。依存は `composer install` と `npm ci` で再現する。設定の根拠は [package.json](../package.json)、[composer.json](../composer.json)、[.wp-env.json](../.wp-env.json)。
- 起動・有効化・停止は [README](../README.md) の既存 npm スクリプトを使う。版固定、隔離、Core/PHP の実測、実行順、成功条件、必須／任意は [検証計画](testing.md) を参照する。
- 足場段階では、模擬 GitHub 応答を使った `0.0.1` への更新を確認した。MVP の実測結果と未検証項目は [検証計画](testing.md)、保存と認可の判断は [設計資料](architecture.md) に記録する。
- 保存が実装された後は、権限付きの本文、原文、相対リンク、保護画像を含む旧版データで更新・再有効化・テーマ変更・失敗回復を確認する。新旧のプラグイン版とデータ構造版を記録する。

## 版管理と配布

配布方式は **既存の実装あり、GitHub 上での初回実行は未確認**。[release.yml](../.github/workflows/release.yml) は `X.Y.Z` タグの push で起動し、`contents: write` を持つ GitHub Actions のトークンで GitHub Release と ZIP アセットを作成する。ブランチによるフィルターはない。公開作業では対象コミット・タグ・ブランチと承認範囲を確認する。[GitHub Releases](https://github.com/Olein-jp/od-admin-manual/releases)

1. ローカルの梱包だけを試す場合は、ルートで `bash scripts/package-release.sh 0.0.0` を実行する。引数は対象コードのヘッダー `Version` と一致させる。ローカルの `dist/od-admin-manual.zip` に書き出す。配布対象の追加は [梱包スクリプト](../scripts/package-release.sh) の対象に反映する。
2. 梱包時はヘッダー、内部バージョン定数、`readme.txt` の `Stable tag`、タグをスクリプトで照合する。製品候補では `CHANGELOG.md` と版付き ZIP 名もそろえる。`Tested up to` は WordPress の実測に基づく表記として管理する。
3. [検証計画](testing.md) の必須項目と ZIP の内容・実インストールを確認する。配布名の決定、保存データを持つ旧版からの更新、主要環境での検証を完了する。GitHub Releases の公開につながるタグの push も、WordPress.org への申請も、明示承認を得てから行う。
4. 公開が承認され実行されたら、`gh run` と `gh release view <タグ>` で対象の実行結果・タグ・アセットを照合する。公開アセットのインストールと管理画面からの更新を隔離環境で確認する。失敗時はワークフローの失敗箇所と公開済みアセットの有無を確認し、公開状態と原因を確認したうえで再実行を判断する。

互換性の再検証、版更新、配布の依頼は、利用できる場合に `wp-plugin-maintenance` へ引き継ぐ。過去の結果は比較材料として使い、公開判定には対象版での新しい実測を使う。
