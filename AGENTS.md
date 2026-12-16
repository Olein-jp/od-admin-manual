# OD Admin Manual 開発・保守ガイド

## 対象と資料

- OD Admin Manual は、制作担当者が Markdown で作成した運用マニュアルを、納品先の WordPress 管理画面で安全に提供するプラグイン。
- リポジトリとスラッグは `od-admin-manual`。入口は [od-admin-manual.php](od-admin-manual.php)、Text Domain は `od-admin-manual`。
- [開発指示書](docs/development-brief.md) を出典とし、[要件](docs/requirements.md) の機能 ID と [検証計画](docs/testing.md) のテスト ID で変更の影響を追う。現行環境・配布・保守の引き継ぎは [保守資料](docs/maintenance.md) を参照する。
- `0.0.0` は MVP の開発版。初回製品版 `1.0.0` の対象は Phase 1〜3。対象外と設計判断待ちは要件に従う。

## コミュニケーションと GitHub

- 返答、説明、コメントは日本語を使う。技術用語と、国際化の対象となる UI 原文は所定の表記に従う。
- GitHub の操作はローカルの `git` と `gh` を優先する。読み取りには `gh repo`、`gh issue`、`gh pr`、`gh run`、`gh api` を使う。認証に問題がある場合は `gh auth status` で確認する。
- CLI や API で実行できない操作にブラウザが必要な場合は、切り替える前に理由を説明する。
- 書き込む前にリポジトリ、ブランチ、Issue、Pull Request などの対象を確認する。既存のユーザー差分を保つ。
- GitHub Releases の公開と WordPress.org への申請には明示承認が必要。バージョンタグの push は公開を起動するため、同じ条件で扱う。

## コーディングと責務

- WordPress Coding Standards と標準 API を優先する。製品版の名前空間は `OleinDesign\AdminManual`、関数プレフィックスは `od_admin_manual_`、CSS プレフィックスは `od-admin-manual-`。現行との差は [要件](docs/requirements.md) を確認する。
- プラグインヘッダーは `Author: Koji Kuno`、`Author URI: https://olein-design.com` を使う。ライセンスは GPL-2.0-or-later。
- Markdown 解析、保管、権限、ナビゲーション、描画の責務を分ける。必要な場合に限り、PHP と CSS に少量の JavaScript を加える。画面用の CSS はプラグイン画面に限定する。
- UI の翻訳原文は英語とし、日本語翻訳を用意する。マニュアル本文は原文のまま扱う。

## データとセキュリティ

- Markdown 原文と相対パスを保ち、マニュアルデータをプラグイン本体の外に永続化する。更新、無効化、再有効化、テーマ変更で保持する。アンインストール時も既定で保持する。
- `order: 0` を最優先にする。目次、一覧、前後ナビゲーションは同じ並び順とアクセス判定を使う。
- `current_user_can()` を使い、本文・目次・検索・画像配信・ナビゲーションに同じ認可を適用する。状態変更では Capability と Nonce の両方を検証する。
- Markdown の生 HTML と危険な URL を制限し、変換後は `wp_kses()` で許可した要素・属性に絞る。画像は認証・認可を経て配信する。
- アーカイブの形式、パス、ファイル数、実データ量を検証する。インポート確定までは既存マニュアルを保持し、失敗・並行実行に備える。
- 本番データ、秘密、利用者ごとの設定をリポジトリや検証記録に含めない。保存・権限・セキュリティの重大な仕様変更は合意を得て記録する。

## 開発・検証

- ルートで `composer install`、`npm ci`。日常開発は `npm run env:start`、`npm run env:cli -- plugin activate od-admin-manual`、`npm run env:stop` を使う。手順と前提は [README](README.md) を参照する。
- PHP の静的確認は `php -l od-admin-manual.php` と `composer lint`。WordPress・PHP の実測、隔離環境、機能テストとローカル梱包の順序は [検証計画](docs/testing.md) に従う。
- `composer test` で PHPUnit の単体テストを実行する。HTTP 統合テストと Playwright は [検証計画](docs/testing.md) の隔離環境で実行し、対応するテスト ID を更新する。未実施・未整備・実行不能は区別して報告する。
- 既存の DB、ボリュームや本番を検証に使わない。破壊的なコマンドは明示承認なしに実行しない。Core 互換性や版更新の保守作業には、利用できる場合に `wp-plugin-maintenance` を使う。

## 完了と配布

- 変更した要件とテスト ID、実行結果、影響する資料を照合する。仕様・互換性・運用・配布が変わるときは、同じ作業で該当する資料を更新する。
- 版、配布対象ファイル、アップデーターの動作は [保守資料](docs/maintenance.md) で照合する。必須検証の失敗・未実施や、リリースに関わる未決事項がある場合は解消してから公開に進む。
