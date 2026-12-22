# OD Admin Manual 検証計画

対象機能と成功条件の出典は [要件](requirements.md) と [開発指示書 §23・27](development-brief.md)。フェーズの終了時に該当分を実施し、リリース候補ではすべての必須項目を候補版で判定する。

## 実行環境と順序

1. 対象コードと依存のロックファイルを特定する。ルートで `composer validate --strict`、`php -l od-admin-manual.php`、`composer lint` を実行する。PHP ファイルや設定が増えた場合は構文チェック対象を広げる。
2. 実行用コピーまたは専用の `wp-env` 設定を用意し、既存サイトと別の `WP_ENV_HOME`、空きポート、対象プラグインのマッピングを確認する。各環境の `core` に検証対象版を明示し、`phpVersion` も指定する。PHP の下限は 8.3、代表版は 8.4 とする。専用設定では全コマンドに同じ `--config` を渡す。日常開発コマンドは [保守資料](maintenance.md) を参照する。[wp-env 公式ガイド](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/)
3. WordPress 7.2 と検証時の最新安定版、確定した PHP 下限を確認する。Core 版が同一ならその旨を記録する。専用設定を使った場合は `npm run env:cli -- --config=<設定ファイル> core version` と `npm run env:cli -- --config=<設定ファイル> eval 'echo PHP_VERSION, PHP_EOL;'` で実測する。テストランナーが別サイトを使う場合は、その環境も測る。
4. PHPUnit の単体、WordPress 統合、Playwright の順で実行する。サンプルおよびテスト専用アカウントで手動確認を補い、最後にローカル ZIP を生成して新規導入と更新を確認する。依存の `composer audit --locked` も公開前に実施する。
5. コマンド、コミットまたは作業ツリー、WordPress/PHP の実測値、終了コードと実行件数、ログ位置、判定を記録する。データは検証専用のものを使い、後片付けは自分が作成した環境に限定する。

## MVP のテスト実行

- 単体テストは `composer test`。[単体テスト](../tests/Unit/ManualTest.php) が Front Matter、順序、パス、ZIP の上限と形式を確認する。
- HTTP 統合テストは、次節の手順で英語の専用 wp-env にプラグイン・検証用アカウント・対照用の通常投稿を準備し、`OD_MANUAL_TEST_URL=http://localhost:<専用ポート> python3 -m unittest discover -v -s tests/Integration` で実行する。原稿の登録や設定・削除を行うため、普段使う開発サイトと分離する。[登録・設定の HTTP 統合テスト](../tests/Integration/test_manual.py) · [認可・公開経路の HTTP 統合テスト](../tests/Integration/test_access.py)
- Playwright は `bash scripts/package-example.sh` で入力 ZIP を生成し、隔離サイトに `wp language core install ja` を実行して `manual-editor` のユーザー設定 `locale` を `ja` にする。`npx playwright install chromium` の後、`OD_MANUAL_TEST_URL=http://localhost:<専用ポート> npm run test:e2e`。インストール済みの Chrome を使う場合は `OD_MANUAL_BROWSER_CHANNEL=chrome` を指定できる。[ブラウザテスト](../tests/E2E/manual.spec.mjs)
- 配布 ZIP とサンプル ZIP の出力先は `dist/`。検証サイトには配布 ZIP を直接入れ、開発依存なしで有効化と主要な操作を確認する。
- [更新経路のテスト](../tests/Integration/verify-upgrade.php) は、検証サイトの `wp-content/od-admin-manual-packages/` にサンプル ZIP と更新先の版付き ZIP を置き、`wp eval-file` で実行する。`wp eval-file` の引数に更新先の版を指定する。GitHub の応答とダウンロードを模擬し、実際の WordPress 一括更新でプラグインファイルが入れ替わる。

下表は製品版に必要なすべての受け入れ条件。MVP で実行した範囲は末尾に記録する。

## GitHub Actions の検証

[プラグイン検証](../.github/workflows/verify.yml) は Pull Request、`main` への push、手動実行に対応する。PHP 8.3 で構文、WPCS、PHPUnit、ロック済み依存の監査を実行する。配布スクリプトで作った ZIP を開き、構成、ソースファイル、実行時依存を照合する。同じ ZIP を WordPress 7.2 の隔離サイトに導入し、PHP 8.3 と 8.4 で HTTP 統合と Chromium の Playwright を実行する。WordPress の最新安定版が変わった場合は、リリース候補の確認時に下限版と最新安定版をマトリクスに指定する。

Actions の各実行の **Summary** には WordPress と Web 側 PHP の実測値、サイト準備・HTTP 統合・Playwright の成否と未実行が表示される。CLI 側 PHP の実測値とテスト件数は各ステップのログで確認できる。配布 ZIP、WordPress のログ、失敗した Playwright のトレースは Actions の成果物に7日間保存する。検証ワークフローの権限はリポジトリの読み取りに限定しており、ZIP は検証用の成果物として扱う。

CI の F-017 の検証範囲は、単体・HTTP 統合の T-001〜012 の一部、Playwright の T-012・T-016 の一部、配布用 PDF・ZIP の HTTP 統合と Playwright（T-018）、配布 ZIP の構成・新規導入（T-014）、WordPress/PHP の組み合わせ・監査・日英表示（T-015 の一部）。T-013 のライフサイクル、T-014 の更新経路、T-015 のテーマ切替・依存競合・実ホスティング、および各テスト ID の残りの条件は候補版で別途確認する。T-017 の支援技術による任意の確認もこの CI の範囲外。

ローカルで同じサイトを準備するには、`npm ci` と配布 ZIP の作成後、Docker を起動して次を実行する。ポート番号は空いているものを選ぶ。設定と保存先は実行ごとに新規作成する。

```bash
test_dir=$(mktemp -d)
export WP_ENV_HOME="$test_dir/wp-env"
export WP_ENV_CONFIG="$test_dir/ci.wp-env.json"
export OD_MANUAL_TEST_URL=http://localhost:8892
export WORDPRESS_VERSION=7.2 PHP_SERIES=8.3
bash scripts/prepare-test-site.sh dist/od-admin-manual-1.0.0.zip
python3 -m unittest discover -v -s tests/Integration
npm run env:cli -- --config="$WP_ENV_CONFIG" language core install ja
npm run env:cli -- --config="$WP_ENV_CONFIG" user update manual-editor --locale=ja
bash scripts/package-example.sh
npx playwright install chromium
npm run test:e2e -- --workers=1 --trace=retain-on-failure
npm run env:stop -- --config="$WP_ENV_CONFIG"
```

### Issue #7 のブラウザと支援技術（T-012・T-017）

2026-12-16、`6b016a3` を起点とする開発版 `0.0.0` の配布 ZIP を、新規の隔離 wp-env（WordPress 7.2、PHP 8.4.28 Web・CLI、macOS 15.7.3）に導入した。F-014・F-015 をサンプル ZIP と、長い本文、長い識別子を含む表・コード、存在しない相対リンクを持つテスト Markdown で確認した。

| 環境 | 確認結果 |
| --- | --- |
| Playwright Chromium 160.0.8195.19、Firefox 162.0、WebKit 27.2 | 幅390・768・1360 px、目次の開閉、見えるページへのキーボード移動、現在ページ、ページ内見出しへのフォーカス、表のヘッダー、狭い画面での横幅、画像、日英 UI、検索とプレビュー警告を確認した。3エンジンで印刷スタイルを検証し、Chromium で PDF 生成も確認した。WebKit の既定設定ではリンクへの順次移動に Option+Tab を使った。 |
| Safari 26.2 | アクセシビリティツリーに記事タイトル以下の見出しレベル、ページ内リンクの名前と移動先、検索入力、画像の代替テキスト、プレビュー警告の見出しと内容、確定ボタンの名前が公開されることを確認した。A4 縦の標準印刷プレビューで表・コード・画像が表示され、短い列見出しが1行に収まり、検索とナビゲーションが除外された。画像で終わる原稿では、ブラウザのヘッダーとフッターだけのページが末尾に1枚出る場合があった。 |
| Safari + VoiceOver（macOS） | **合格**。2026-12-16 にユーザーが実機で、見出しの階層、目次の開閉状態と現在ページ、ページ内リンクの実行後の読み上げ位置、検索入力と検索ボタン、インポートのプレビュー警告と確定ボタンをすべて確認した。手動確認時の macOS・Safari の版番号は報告に含まれていない。NVDA 等の他の支援技術は未実施。 |

修正前は、ページ内目次のリンクを実行しても見出しへフォーカスが移らず、Markdown の節見出しが記事タイトルと同じレベルに並んでいた。本文見出しの階層を調整し、アンカーにフォーカスできるようにした。表には横スクロール領域を設け、ネイティブの表構造を保持した。Safari の印刷プレビューで長い値が隣の列を押し縮めたため、印刷時の列幅を揃え、表とコードの長い行を折り返した。

再実行には、上の手順で隔離サイトとサンプル ZIP を準備し、`npx playwright install chromium firefox webkit` の後、`npm run test:e2e -- --browser=all --workers=1` を使う。修正後は Playwright が9件、PHPUnit が22件、HTTP 統合が7件成功し、別サイト復元1件はスキップした。各コマンドの終了コードは0。Firefox と WebKit の Playwright は印刷時の表示を検証する。ブラウザ標準の印刷ダイアログは Safari で実測した。

### Issue #3 の権限表と公開経路（T-006・T-010・T-011）

「共通」はページ別 Capability の指定がない先頭・末尾の2ページ。ページ別に `publish_posts`、`manage_options`、`od_manual_fixture_access` を要求するページをその間に置く。専用サイトの準備スクリプトは、`manual-custom` の購読者アカウントにだけ `od_manual_fixture_access` を付与する。

| 利用者 | 全体が `edit_posts` | 全体が `read` | 全体が `od_manual_fixture_access` |
| --- | --- | --- | --- |
| 管理者 | 共通・投稿者資料・管理者限定資料 | 共通・投稿者資料・管理者限定資料 | 閲覧不可 |
| 編集者 | 共通・投稿者資料 | 共通・投稿者資料 | 閲覧不可 |
| 投稿者 | 共通・投稿者資料 | 共通・投稿者資料 | 閲覧不可 |
| 寄稿者 | 共通 | 共通 | 閲覧不可 |
| 購読者 | 閲覧不可 | 共通 | 閲覧不可 |
| カスタム Capability 付き購読者 | 閲覧不可 | 共通・特別資料 | 共通・特別資料 |
| 未ログイン | ログイン画面へ遷移 | ログイン画面へ遷移 | ログイン画面へ遷移 |

- 各組み合わせで本文の直接 URL、目次、前後リンク、検索結果の件数・抜粋を期待値と照合する。管理者は全体の閲覧条件を満たさない設定でも設定画面を開ける。カスタム Capability を持つ購読者の設定画面へのアクセスは拒否される。
- 未ログインと管理者で、REST の投稿・検索・メディアとルート一覧、通常フィード・検索フィード、サイトマップ、通常の投稿検索を確認する。マニュアルと同じ検索語を含む通常投稿を用意し、各公開経路で期待するデータを取得できる状態でマニュアルの露出を検査する。
- 投稿者資料と特別資料から同じ画像を参照する。設定変更後と、特別資料から参照を削除・復元する Markdown 更新後に、同じ画像 URL の応答を確認する。配信時は画像のバイト列、MIME、`nosniff`、拒否時は 404 と空の本文を検証し、両方で `private` と `no-store` を確認する。

2026-12-16 に `24050df` を起点とする Issue #3 の作業ツリーから開発版 `0.0.0` の配布 ZIP を作成し、別々の wp-env 環境に導入した。WordPress 7.2 と PHP 8.3.37、8.4.28（いずれも Web・CLI 同版）で `python3 -m unittest discover -v -s tests/Integration` は各3件、終了コード0。追加2件と既存の登録・設定シナリオ1件を含む。製品版候補での判定はリリース前の検証に含める。

### Issue #4 の ZIP 上限・保存失敗・期限切れ整理（T-007〜T-009）

- 単体テストでは小さな Markdown と PNG を使い、ZIP の入力サイズ、エントリ数、深度、Markdown と画像の個別サイズ、展開合計をそれぞれ上限ちょうどと上限超過で比較する。対応外の拡張子、画像と内容の不一致、曖昧なパスも拒否する。
- [HTTP 統合テスト](../tests/Integration/test_import_recovery.py) は重複名を含む ZIP を拒否し、それまでの公開内容を保持することを確認する。検証サイトの DB で期限だけを過去に設定し、期限切れプレビューの確定を拒否すること、`wp cron event run od_admin_manual_cleanup` で期限切れプレビューと旧版の全行を削除し、公開中のパッケージと期限内のプレビューを保持することを確認する。
- 保存テストでは検証サイトに一時的な DB トリガーを置き、2ファイル目の保存と公開先の更新を個別に失敗させる。保存エラーと再試行の案内、途中データの破棄、公開内容の保持、再試行での成功を確認する。別々の管理者から同じ公開版を基にした2件を並行確定し、片方だけが成功すること、敗れた側が新しいプレビューで再試行できること、書き出したファイル一式が確定結果と一致することも確認する。
- 実行には専用の `WP_ENV_HOME`、`WP_ENV_CONFIG` と、その設定に対応する `OD_MANUAL_TEST_URL` を使う。DB ユーザーにはテスト中だけ使うトリガーを作成・削除できる権限が必要。

2026-12-16 に `3c8a9fb` を起点とする作業ツリーから開発版 `0.0.0` の配布 ZIP を作り、別々の wp-env サイトに導入した。WordPress 7.2 と PHP 8.3.37、8.4.28（Web・CLI 同版）で HTTP 統合テストは各7件成功し、Issue #4 で追加した4件を含む。ローカル PHP 8.4.8 の PHPUnit は22件・138アサーション、WPCS と配布 ZIP の整合性検査も成功。製品版 `1.0.0` の候補ではリリース前に再実行する。

### Issue #5 の別サイト復元（F-011・F-016、T-009・T-013）

[別サイト復元の HTTP 統合テスト](../tests/Integration/test_cross_site_restore.py) は、移行元の管理画面から書き出した ZIP を、別のデータベースを持つ移行先の管理画面でプレビューして確定する。両サイトのエクスポートを入力データと照合し、入れ子のパス、未知の Front Matter を含む Markdown 原文、画像のバイト列を確認する。移行先の既存原稿が置き換わり、フラグメント付きリンクが移行先の URL と対応する見出しを指すことも確認する。

移行元の全体閲覧設定を `edit_posts`、移行先を `read` にする。移行先では購読者も共通ページを読める。ページ別 Capability が付与された購読者だけが、制限付きページとその画像を取得できる。

上記の `scripts/prepare-test-site.sh` を、新規の `WP_ENV_HOME`・`WP_ENV_CONFIG` と別々の空きポートを指定してそれぞれ実行する。両サイトのマニュアルと設定が更新されるため、検証専用サイトを使う。起動後、次のように移行元と移行先を指定する。移行先 URL の指定がない場合、このテストはスキップされる。

```bash
OD_MANUAL_TEST_URL=http://localhost:8894 OD_MANUAL_RESTORE_URL=http://localhost:8895 \
  python3 -m unittest discover -v -s tests/Integration -p test_cross_site_restore.py
```

2026-12-16 に `5861087` を起点とする作業ツリーから開発版 `0.0.0` の配布 ZIP を作り、WordPress 7.2 の独立した2サイトに導入した。PHP 8.3.37 と 8.4.28（Web・CLI 同版）の間で双方向の復元に成功した。PHP 8.3.37 を移行元にした HTTP 統合テストは全8件、逆方向の復元テストは1件で、いずれも終了コード0。製品版 `1.0.0` の候補ではリリース前に再実行する。

### Issue #6 の画像形式（F-006・F-008、T-005・T-006・T-008）

[検証用マニュアル](../tests/Fixtures/image-formats/image-formats.md) は、32 × 24 ピクセルの PNG、JPEG（`.jpg` と `.jpeg`）、GIF、WebP、AVIF を相対パスで参照する。[HTTP 統合テスト](../tests/Integration/test_manual.py) は、ZIP の確定後に各画像の MIME、バイト列、`nosniff`、`no-store` を照合する。未ログイン、参照元ページを閲覧できない編集者、マニュアル全体の閲覧権限を持たない購読者には、全画像で HTTP 404 が返ることを確認する。全拡張子について実形式の異なる画像を含む ZIP を拒否し、書き出した ZIP で直前の登録内容が保持されていることも確認する。

[Playwright](../tests/E2E/manual.spec.mjs) は、管理画面で ZIP をプレビュー・確定し、全画像の代替テキスト、表示、デコード後の寸法を確認する。既定の Chromium 検証に加え、`npx playwright install firefox webkit` の後、同じ検証サイトに対して `npm run test:e2e -- --browser=all --workers=1 -g '対応画像形式'` で3エンジンを確認できる。

2026-12-16 に `e0322ce` を起点とする作業ツリーから開発版 `0.0.0` の配布 ZIP を作り、WordPress 7.2 の隔離サイトへ導入した。PHP 8.3.37 と 8.4.28（Web・CLI 同版）で HTTP 統合は各7件成功し、別サイト復元1件は今回スキップした。Chromium の Playwright は両環境で各2件成功した。PHP 8.4.28 では画像形式のテストを Chromium 160.0.8195.19、Firefox 162.0、WebKit 27.2 で実行し、3件とも成功した。各コマンドの終了コードは0。検証した PHP とブラウザの組み合わせでは全形式を扱えた。

## 受け入れテスト

| ID | 機能ID | 手段と成功条件 | 1.0.0 |
| --- | --- | --- | --- |
| T-001 | F-001, F-002 | 単体・統合。拡張子2種、任意名、入れ子と対応構文一式を読み込み、文書数と表示を照合する。生 HTML・危険なリンク・短コード等が無効で、コードは文字列として残る。 | 必須 |
| T-002 | F-003 | 単体。Front Matter なし、壊れた YAML、未知キー、型不正、タイトル明示、H1 なし・複数・同名を確認する。決定順と警告・拒否を照合し、原文と未知キーを保持する。 | 必須 |
| T-003 | F-004, F-014 | 単体・E2E。0・正数・同順位・未指定・負数・小数・文字列・真偽値・null、カテゴリーなし・同順位・競合を含む文書で比較する。目次・一覧・前後移動が同じ順序となり、最初に閲覧可能なページを開く。無効な順序と競合の警告を確認する。 | 必須 |
| T-004 | F-005, F-014 | E2E。同名の入れ子ファイルを別ページとして開き、同一パッケージ再登録後も ID を確認する。存在しない ID の案内、見出しのない場合、H2/H3 の日本語と重複のアンカー、コード内の除外、先頭・末尾のリンクを確認する。 | 必須 |
| T-005 | F-006, F-008 | 統合・E2E。各画像形式、同階層・上位階層への相対参照、フラグメント、欠落先、ルート外参照、外部画像を含むフィクスチャを使う。画像・代替テキスト・内部リンクが機能し、欠落参照を警告し、不許可参照を取得しない。 | 必須 |
| T-006 | F-007, F-008, F-012, F-013, F-014 | 統合・E2E。管理者、編集者、投稿者、寄稿者、購読者、未ログインとページ別 Capability の組み合わせで確認する。目次・直接 URL・件数・抜粋・前後リンク・REST 等に非許可データが出ない。権限なし画像を拒否し、共有画像は閲覧可能な参照元がある場合のみ配信。認可後の MIME、`nosniff`、公開キャッシュ防止も確認する。 | 必須 |
| T-007 | F-001, F-009, F-010 | 統合・E2E。単体／複数 Markdown、直下型／単一ルート型 ZIP、ノイズファイル入り ZIP を登録する。確定前は状態不変で、件数・警告は反映内容と一致する。別ユーザー・期限切れのプレビューは確定できず、一時データの後処理を確認する。 | 必須 |
| T-008 | F-006, F-010 | 単体・統合。経路逸脱・重複・リンク・対象外形式や偽装画像を拒否する。小さく設定した上限付近の検証用データで、入力サイズ、展開サイズ、実読込量、ファイル数、単体容量、深度、実効上限の表示を確認する。外部のデータやファイルに書き込まない。 | 必須 |
| T-009 | F-009, F-010, F-011 | 統合。一式置換と相対パスによる追加・更新を区別し、再インポートで重複しない。保存失敗・並行確定後にも旧データまたは正常な更新結果が一式で読める。書き出した ZIP を別サイトに取り込み、原文・未知キー・階層・画像・リンクを照合する。 | 必須 |
| T-010 | F-007, F-011, F-012 | 統合・E2E。有効な Nonce だけで権限を得られず、権限だけでも Nonce の欠落・不正な状態変更を拒否する。管理者は設定を保存でき、閲覧設定変更後も設定に戻れる。一括削除は確認後のみ関連データに反映する。 | 必須 |
| T-011 | F-013 | 単体・統合・E2E。タイトル、本文、概要、カテゴリーごとに別の日本語検索語を使う。期待ページ・カテゴリー・安全な抜粋・リンクを確認し、非許可ページの件数と文言を出さない。 | 必須 |
| T-012 | F-005, F-012, F-014, F-015 | E2E・手動。デスクトップ、タブレット、スマートフォンで開閉・横幅・画面内ナビを確認する。キーボード、フォーカス、現在ページ、見出し構造、他画面への CSS 非波及、英語・日本語 UI、表示トグル、印刷プレビューと PDF 表示を確認する。 | 必須 |
| T-013 | F-007, F-008, F-016 | 統合・手動。設定・原文・画像入りの状態で更新、テーマ切替、無効化・再有効化を行い内容と認可を照合する。アンインストールは既定で保持、削除設定時のみ対象データを削除。他の投稿・オプションは残る。移行を実装した場合は旧構造からも確認する。 | 必須 |
| T-014 | F-016, F-017 | ZIP・統合。版を照合し、実行時の全ファイルが含まれ、開発用依存等がないことを確認する。新規サイトへ ZIP だけで導入し、管理画面から次版を検出・適用する経路を隔離環境で検証する。保存済みマニュアルと権限が維持される。 | 必須 |
| T-015 | F-002, F-007, F-015, F-016, F-017 | 互換性。実測した Core／PHP の組み合わせで、ブロック・クラシック・ハイブリッドテーマ、日英の表示、主要操作を確認する。`WP_DEBUG` の下でプラグイン由来の警告・エラーがない。Composer の監査と、同じライブラリを使うプラグインとの併用で競合を確認する。 | 必須 |
| T-016 | F-018 | 資料・E2E。使用手順とマニュアル形式を照合し、日本語サンプルを ZIP で任意インポートする。サンプルの表示、並び順、画像、テーブル、タスクリスト、目次、リンク、管理者専用ページを確認し、新規有効化で自動登録されないことを確認する。 | 必須 |
| T-017 | F-014, F-015 | 追加の手動確認。必須のキーボード・フォーカス確認に加え、複数のブラウザとスクリーンリーダーで読み進められることを確認する。 | 任意 |
| T-018 | F-019 | HTTP 統合・E2E。PDF・ZIP の登録、形式をまたぐ差し替え、削除、空状態とボタン表示を確認する。実バイト列・ファイル名・MIME・添付配信・キャッシュ抑止を照合する。未ログインと閲覧権限なしの直接取得、管理操作の権限不足と Nonce 欠落を拒否する。不正形式・上限超過・DB 保存失敗後に旧ファイルを取得でき、Markdown のインポート・エクスポート・削除と独立していることを確認する。Chromium で日英のボタン、印刷時の非表示、クリックでの PDF 取得を確認する。 | 必須 |

### Issue #21 の配布ファイル検証（T-018）

2026-12-22 に作業ツリーから梱包した ZIP を、WordPress 7.2 / PHP 8.3.38 と 7.2 / 8.4.29 の隔離サイトに導入した。両環境で [配布ファイルの HTTP 統合テスト](../tests/Integration/test_download.py)、[DB 保存失敗時の検証](../tests/Integration/test_import_recovery.py)、[Chromium のダウンロード操作](../tests/E2E/manual.spec.mjs) が成功した。既存の Markdown と画像の別サイト復元は PHP 8.3 側から 8.4 側への移行で確認した。

## 判定と引き継ぎ

- `PASS` は対象環境で期待値と実行証拠が揃った項目。0件実行や未実施を含めない。`FAIL` は必須の期待値未達、`BLOCKED` は必要な環境や事前条件が揃わない場合、`SKIPPED` は理由を記録した省略、`PLANNED` は今後の実施予定。
- INIT では資料のリンクと ID、コマンドの定義、Composer の設定、PHP 構文と WPCS を確認した。開発用 CLI で WordPress 7.2 と PHP 8.4.28 を実測した。過去の足場での ZIP・模擬更新は [保守資料](maintenance.md) に記録し、上表の製品検証の結果には使わない。
- 互換性保守に引き継ぐ際は、影響するテスト ID と必須項目を選び、対象版で新たに実行した結果を保守の実行記録に紐づける。

## MVP 開発版の実測

対象は `0.0.0` の MVP 作業ツリー。WordPress 7.2、PHP 8.4.28 の開発用隔離サイトと、WordPress 7.2、PHP 8.2.36 に ZIP で導入した隔離サイトを用いた。

| 実行 | 結果と関連テスト |
| --- | --- |
| PHP 構文、Composer 設定、`composer lint`、`composer audit --locked` | 静的確認は成功。Composer 監査で既知のアドバイザリは報告されなかった。 |
| `composer test` | 14件、60アサーション成功。T-001〜003、T-005、T-008 の単体条件。 |
| HTTP 統合テスト | 同じ1件のシナリオが PHP 8.4 と 8.2 で成功。ZIP プレビュー、Nonce とアカウントの境界、古いプレビューの拒否、Markdown 描画、日本語検索、保護画像、原文の往復、設定・削除を確認。T-001、T-003〜012 の一部を実測。 |
| Playwright / Chrome | 1シナリオを連続2回実行して成功。デスクトップ、幅768および390ピクセル、キーボードでの開閉とフォーカス、日本語 UI、印刷非表示項目、PDF を確認。T-012、T-016。 |
| WordPress のライフサイクル | Twenty Fourteen と Twenty Twenty-Five への切替、無効化・再有効化で有効パッケージと派生情報が一致。配布 ZIP を使ったアンインストールで、既定の保持と明示設定時のテーブル・設定の削除を確認。T-013、T-015 の一部。 |
| ZIP 導入と模擬更新 | ZIP の構成・整合性、PHP 8.2 での新規導入を確認。模擬 GitHub Release の `0.0.1` を WordPress の一括更新経路で適用し、有効状態、Markdown 原文、画像、設定、保存メタデータを照合した。T-014。 |

MVP 実測時点の未検証項目は、実際の GitHub Releases からの更新、ハイブリッドテーマ、他プラグインとの依存競合、スクリーンリーダーと複数ブラウザ、PNG 以外の画像全形式のブラウザ表示、実ホスティングでの最大サイズ・バックアップ運用。プレビュー期限経過後の WP-Cron による整理と、別サイトへのエクスポート ZIP 復元も未実測。製品版の配布 ZIP 名と公開判定は [保守資料](maintenance.md) を参照する。

## Issue #1 の互換性検証

2026-12-16、`c12cec7` を起点に PHP 下限を変更した開発版 `0.0.0` の作業ツリーで、F-017 と T-015 の実行環境・テーマ条件を検証した。下限と最新安定版はともに WordPress 7.2。最新安定版は WordPress 公式 API で同日 16:12 JST に確認した。[WordPress 公式 API](https://api.wordpress.org/core/version-check/1.7/) · [リリース一覧](https://wordpress.org/download/releases/)

| WordPress | PHP（Web / CLI） | 導入・ZIP 登録とエクスポート | HTTP 統合 / Playwright |
| --- | --- | --- | --- |
| 7.2 | 8.3.37 / 8.3.37（下限系列） | PASS | 各1件 PASS |
| 7.2 | 8.4.28 / 8.4.28（代表版） | PASS | 各1件 PASS |

- 公式の WordPress 7.2 ZIP と PHP 版を指定し、個別の `WP_ENV_HOME` とポートを持つ wp-env 環境を2つ起動した。ローカル梱包で生成した `od-admin-manual.zip` を `wp plugin install /tmp/od-admin-manual.zip --activate` で導入した。Core と PHP は `wp core version`、`wp eval`、Web リクエストで実測した。
- 両環境で Web 側の SAPI は `apache2handler`。拡張 `zip`、`mbstring`、`fileinfo` はすべて有効。MariaDB 12.3.4 で専用テーブルの InnoDB とセッションの `max_allowed_packet` 16 MiB を確認した。PHP の `upload_max_filesize` と `post_max_size`、WordPress の `wp_max_upload_size()` は各1 GiB。プラグインの ZIP 上限は20 MiB。登録と書き出しにはサンプルと HTTP 統合のフィクスチャを用いた。Docker での上限付近の検証は未実施。Local での追加結果を下に記録した。
- `composer validate --strict`、`php -l od-admin-manual.php`、`composer lint`、`composer test`、`composer audit --locked`、`bash scripts/package-release.sh 0.0.0`、`unzip -tq dist/od-admin-manual.zip` は終了コード0。単体テストは PHP 8.4.8 で14件・60アサーション。Composer 監査の報告は0件。PHP 8.3.0 の解決条件でロック済み依存の版は同一だった。
- 両環境で Twenty Twenty-Five 1.6 → Twenty Fourteen 4.6 → 検証用ハイブリッドテーマ → Twenty Twenty-Five の順に切り替えた。検証用テーマは Twenty Fourteen の子テーマに `theme.json` を追加したもの。WordPress API でテーマ方式を照合し、各切替後の閲覧、認可済み画像、アクティブなパッケージ ID、設定、エクスポート ZIP 内の全ファイルが一致した。プラグインの無効化・再有効化も成功し、`WP_DEBUG` 有効時の Web ログに PHP の警告・エラーは出なかった。
- PHP 8.3.37 の環境で、`wp eval-file` による模擬更新も1件成功した。0.0.1 の検出と適用後に、原本、画像、権限情報、設定が一致した。
- 実ホスティングでの導入、実効上限、想定する最大サイズでの ZIP 登録・書き出しは **BLOCKED**。専用の検証先がない。エックスサーバーと ConoHa WING の PHP 提供状況および導入先の確認手順は [保守資料](maintenance.md#ホスティング要件) に記録した。
- T-015 の他プラグインとの依存競合と、製品版候補一式での検証は別途実施する。今回の結果は Issue #1 の検証範囲に適用する。

### Local の構成での追加検証

2026-12-16 に既存の Local サイトで使われているサービスの版と上限設定を確認し、同じ実行ファイルを使った一時サイトで F-010・F-011・F-017（T-008・T-009・T-015 の一部）を検証した。一時サイトは公式 WordPress 7.2 ZIP と空の MySQL データディレクトリから構築し、配布 ZIP を WP-CLI で導入した。

| 項目 | 実測 |
| --- | --- |
| WordPress・Web サーバー | 7.2、nginx 1.26.1 |
| PHP | 8.5.13（PHP-FPM）、`zip`・`mbstring`・`fileinfo` 有効 |
| DB | MySQL 8.4.0、専用テーブルは InnoDB、セッションの `max_allowed_packet` は 1 GiB |
| リクエスト上限 | nginx の本文上限 1000 MiB、PHP の `post_max_size` 1000 MiB、`upload_max_filesize` と `wp_max_upload_size()` は 300 MiB、画面表示の ZIP 上限は 20 MiB |
| ZIP 登録と書き出し | 20,656,738 バイトの ZIP（各 10,328,143 バイトの PNG 2枚と Markdown）をプレビュー・確定し、閲覧を確認。21,137,473 バイトの ZIP は拒否され、直前のパッケージを保持。エクスポートした ZIP 内の全ファイルが入力とバイト単位で一致 |

HTTP 検証は終了コード0。Local 同梱の WP-CLI に PHP 8.5 の非推奨通知が出た。Web でのプラグイン処理には PHP の警告・エラーがなかった。ホスティング事業者上での導入と制限値の実測は引き続き未実施。

## Issue #8 の依存競合検証

2026-12-16 に `3e83f64` の開発版 `0.0.0` と修正後の作業ツリーで、F-017・T-015 の依存競合を確認した。WordPress は 7.2。PHP は開発ツリーで 8.3.37、配布 ZIP で 8.4.28（各 Web・CLI 同版）。両サイトを専用の wp-env と空の DB で用意した。

| 依存 | OD Admin Manual | 併用フィクスチャ |
| --- | --- | --- |
| CommonMark | 2.10.12 | 2.8.2 |
| Symfony YAML | 7.4.26 | 6.4.38 |
| GitHub 更新ライブラリ | 3.1.20 | 3.0.0 |
| Parsedown | 1.8.0 | 1.8.0 |

| 対象 | WordPress のプラグイン読み込み順 | Markdown と更新チェックの結果 |
| --- | --- | --- |
| 修正前の ZIP | 併用側 → OD Admin Manual | OD Admin Manual 側の共有クラスを採用。Front Matter と GFM を解析し、互換のある次版を検出、PHP 要件を満たさない次版を除外した。 |
| 修正前の ZIP | OD Admin Manual → 併用側 | 併用側の共有クラスを採用。YAML 6.4 の `PARSE_EXCEPTION_ON_ALIAS` 未定義で解析が停止した。互換のある次版に加え、PHP 要件を満たさない次版も更新候補に出た。 |
| 修正後の開発ツリーと ZIP | 両順序 | クラスの読み込み元は両プラグインそれぞれの同梱依存に一致。Front Matter、GFM、互換のある次版の検出と非互換版の除外を計4組で確認した。 |

PHPUnit は22件・138アサーションが成功。HTTP 統合は開発ツリーと配布 ZIP の各順序で7件が成功し、ページ・画像の認可、公開経路、登録・設定を含む。別サイトへの復元は今回の実行でスキップした。配布 ZIP の更新適用は既存の模擬リリース検証を使い、0.0.1 への置換と有効状態、原本、画像、設定、権限情報の維持を確認した。GitHub の応答とダウンロードはローカルで模擬した。

配布 ZIP は約 709 KB から約 730 KB になった。構成検査では493ファイル、ロック済みの本番依存12件だった。採用理由と分離の境界は [設計資料](architecture.md#composer-依存の分離) を参照する。

再実行する場合は、この章の版を使って開発ツリーと配布 ZIP を別々の隔離サイトに用意する。[併用フィクスチャ](../tests/Fixtures/dependency-peer/composer.json) を一時ディレクトリへコピーして `composer install` を実行し、各サイトの `wp-content/plugins/dependency-peer/` に配置する。両プラグインを有効にし、次のコマンドを各サイトで実行する。`script` にはコンテナ内にコピーまたはマウントした [検証スクリプト](../tests/Integration/verify-dependency-isolation.php) のパスを指定する。HTTP 統合と配布 ZIP の更新適用は [MVP のテスト実行](#mvp-のテスト実行) と同じ手順を使う。

```bash
config=/absolute/path/to/issue-8.wp-env.json
script=/var/www/html/wp-content/ci-fixtures/verify-dependency-isolation.php
npm run env:cli -- --config="$config" option update active_plugins \
  '["dependency-peer/dependency-peer.php","od-admin-manual/od-admin-manual.php"]' --format=json
npm run env:cli -- --config="$config" eval-file "$script"
npm run env:cli -- --config="$config" option update active_plugins \
  '["od-admin-manual/od-admin-manual.php","dependency-peer/dependency-peer.php"]' --format=json
npm run env:cli -- --config="$config" eval-file "$script"
```

## Issue #9 の配布と更新の検証

F-017・T-014 の検証では、新規サイト2つと更新用サイト1つを、個別の wp-env と DB で用意する。

1. [保守資料の梱包手順](maintenance.md#版管理と配布) で `dist/od-admin-manual-1.0.0.zip` を作成し、整合性・構成・依存を確認する。
2. 新規導入用の各サイトで、`scripts/prepare-test-site.sh dist/od-admin-manual-1.0.0.zip` を実行する。梱包済み ZIP からのインストール、有効化、管理画面の主要操作を確認する。
3. `gh release download 0.0.0 --repo Olein-jp/od-admin-manual --pattern od-admin-manual.zip --dir <一時ディレクトリ>` で旧版のアセットを取得し、更新用サイトの準備スクリプトにこの ZIP を渡す。再現時は [公開済みリリース](https://github.com/Olein-jp/od-admin-manual/releases/tag/0.0.0) と照合する。
4. `bash scripts/package-example.sh` を実行する。生成したサンプル ZIP と版付き製品 ZIP を更新用サイトの `wp-content/od-admin-manual-packages/` に、[verify-upgrade.php](../tests/Integration/verify-upgrade.php) を同サイトの WP-CLI から参照できる場所に配置する。`wp eval-file <検証スクリプトのパス> 1.0.0` を実行する。模擬 Release 応答に版付き ZIP を1件含め、選ばれた URL、更新後のヘッダーと有効状態、マニュアル原文・画像・権限情報と設定の一致を確認する。別の WordPress リクエストで新しい版が読み込まれることを確認する。

2026-12-16 に `1e2e243` を起点とする Issue #9 の作業ツリーで実施した。WordPress は 7.2（下限と、同日確認した最新安定版が一致）。`Tested up to` は実測どおり 7.2。新規導入は PHP 8.3.37 と 8.4.28、更新は PHP 8.3.37 で成功した（Web・CLI 同版）。[WordPress 公式バージョン API](https://api.wordpress.org/core/version-check/1.7/)

- ZIP の整合性と構成検査は成功。494 ファイル、ロック済み実行時依存12件で、開発依存は含まれない。ZIP の SHA-256 は `5f0f8a403b98b1cb69ced0cb2ddd4a34bfa4ce90aaaf478a1f683b96645bc31c`。
- 公開済み `0.0.0` から `1.0.0` の検出と適用に成功。マニュアル原文、画像、権限情報、有効状態、設定を維持し、更新後の別の CLI リクエストで `1.0.0` が読み込まれることを確認した。
- PHP 構文、WPCS、Composer 監査、PHPUnit（22件・138アサーション）は成功。不一致のタグ指定 `0.0.0` は梱包時に拒否した。
- 製品 ZIP を導入した両環境で、HTTP 統合テストは各8件、Chromium の Playwright は各3件成功。別サイトへの復元も双方向で確認した。
- リリースタグの付与・push と公開後の実アセットの確認は、製品候補の検証（Issue #10）と公開承認の後に実施する。

## Issue #10 の 1.0.0 リリース候補

2026-12-16 に `origin/main` の `4133dff70a2caac92dcec1d86b1ae1437909f346` を候補として検証した。候補のツリーは `a0f2af85e9928118228ed74a16d4ccd33423ed8e`。初回コミットは公開済みの `0.0.0` タグと同じ `25c4afe93e7f7f64e372b3d0b87d28a192f7862d`。初回製品版の対象は Phase 1〜3。候補の検証結果と公開後の確認を [Issue #10](https://github.com/Olein-jp/od-admin-manual/issues/10) で追跡する。

- WordPress のサポート下限と検証時の最新安定版はともに 7.2。3つの新規 wp-env に個別の DB、保存先、ポートを割り当て、WordPress 7.2 と PHP 8.3.37／8.4.28 を Web・CLI で実測した。更新サイトは PHP 8.3.37。[WordPress 公式バージョン API](https://api.wordpress.org/core/version-check/1.7/)
- Composer 設定の厳格検査、全追跡 PHP ファイルの構文、WPCS、Composer のロック済み依存の監査が成功。ローカル PHP 8.4.8 の PHPUnit は22件、138アサーション。候補コミットの [GitHub Actions](https://github.com/Olein-jp/od-admin-manual/actions/runs/49818818541) も成功した。
- `bash scripts/package-release.sh 1.0.0` で生成したローカル ZIP の SHA-256 は `117d5535f94276f4032768fcd6507ba3527405a18ec1ca2227168830388b4db3`。整合性、版、構成検査は成功。494ファイル、実行時依存12件。同 ZIP の新規導入と有効化を両 PHP 系列で確認した。ヘッダー、内部定数、`Stable tag`、変更履歴の版はすべて `1.0.0`。
- HTTP 統合は各8件成功。独立した DB を使う異なる PHP 系列のサイト間で双方向に ZIP を復元した。Playwright は PHP 8.3.37 の Chromium で3件、PHP 8.4.28 の Chromium・Firefox・WebKit で9件を実行した。
- 新規導入後にサンプルが登録されていないことを確認した。サンプル ZIP は `bash scripts/package-example.sh` で生成し、任意インポートを確認した。利用者向けの [使い方](user-guide.md)、[入力形式](manual-format.md)、[動作条件](maintenance.md#ホスティング要件)、[変更履歴](../CHANGELOG.md) を候補と照合した。

### 必須テストと候補の確認結果

| テスト ID | 機能 ID | 候補で確認した内容 |
| --- | --- | --- |
| T-001 | F-001・F-002 | 両拡張子、入れ子、描画構文、コードの文字列表示、生 HTML と不許可 URL の除外を単体・HTTP で確認。 |
| T-002 | F-003 | Front Matter、型、タイトルの決定、未知キーと原文の保持を単体・HTTP で確認。 |
| T-003 | F-004・F-014 | 単体で 0・無効値・同順位・カテゴリーの競合を確認。HTTP で初期表示、目次と前後リンク、権限に応じた並びを確認。 |
| T-004 | F-005・F-014 | 同名ファイルの別ページ、再登録後の ID、不明な ID、見出しのアンカー、前後リンクの端を HTTP で確認。 |
| T-005 | F-006・F-008 | 同階層・上位階層の相対参照とフラグメント、参照先の警告と外部画像の除外を確認。全画像形式を HTTP・Playwright で確認。 |
| T-006 | F-007・F-008・F-012〜F-014 | 役割別・ページ別の閲覧、検索、ナビゲーションと画像配信、公開サイトへの非露出を HTTP で確認。 |
| T-007 | F-001・F-009・F-010 | 単体・複数 Markdown、直下・単一ルート形式とノイズ除外、プレビューの反映前後、所有者、期限と整理を確認。 |
| T-008 | F-006・F-010 | ZIP の各上限、曖昧なパス、重複、偽装画像を単体・HTTP で検査。管理画面の実効上限は 20 MB。 |
| T-009 | F-009〜F-011 | 追加・置換と再登録、部分保存と公開の失敗、並行確定、別 DB への双方向復元を HTTP で確認。 |
| T-010 | F-007・F-011・F-012 | Nonce と権限の組み合わせ、設定画面へのアクセス、確認付き削除を HTTP で確認。 |
| T-011 | F-013 | タイトル、本文、概要、カテゴリーの日本語検索と、権限に応じた検索結果を HTTP で確認。 |
| T-012 | F-005・F-012・F-014・F-015 | 表示トグル、幅390・768・1360 px、画面内リンクのフォーカス、日英 UI、他画面への CSS 非波及、印刷と Chromium の PDF 生成を確認。 |
| T-013 | F-007・F-008・F-016 | 更新、テーマ切替、無効化・再有効化後も設定・原文・画像・認可を維持。アンインストール後の再導入で既定の保持を確認。明示削除はマニュアル用テーブルと設定を削除し、対照用の通常投稿・オプションを保持。 |
| T-014 | F-016・F-017 | 公開済み `0.0.0` から、模擬 GitHub 応答で `1.0.0` を検出。WP-CLI の検証と管理画面の更新処理で候補 ZIP を適用し、版・有効状態・原文・画像・権限と設定を確認。実際の公開アセットによる更新は公開承認後に実施。 |
| T-015 | F-002・F-007・F-015〜F-017 | Core・PHP の組み合わせ、日英の管理画面、Twenty Twenty-Five・Twenty Fourteen・`theme.json` 付き子テーマで主要操作を確認。依存競合用プラグインと両方の読込順を検証。Docker の Web ログに PHP の警告・エラーは出なかった。 |
| T-016 | F-018 | 資料、新規有効化時の空状態、日本語サンプルのインポート、目次・画像・表・タスクリスト・リンク・管理者専用ページを確認。 |

実ホスティング上でのサーバー上限・契約先固有の動作確認は専用環境がなく未実施。任意の T-017 は候補でブラウザテストを実行し、VoiceOver の実機再確認は未実施。

### 1.0.0 公開後の確認

2026-12-16、承認後にタグ `1.0.0` を候補コミット `4133dff70a2caac92dcec1d86b1ae1437909f346` に設定した。リリースジョブは成功し、最新リリースのアセットは `od-admin-manual-1.0.0.zip` の1件。公開 ZIP の SHA-256 は `031cd73b5255d4b70bd89e8c12999cc3646c60553b82297d0b470720486dbf69` で、GitHub API の値と一致。構成検査は494ファイル、実行時依存12件で成功した。ローカル ZIP と内容が異なるのは Composer 生成ファイル2件。オートロード表の行末空白と、PHP 要件を満たさない場合のエラー処理が異なり、PHP の下限はどちらも 8.3.0。[リリースジョブ](https://github.com/Olein-jp/od-admin-manual/actions/runs/49822915792) · [公開リリース](https://github.com/Olein-jp/od-admin-manual/releases/tag/1.0.0)

| 検証 | 結果 |
| --- | --- |
| 公開 ZIP の新規導入（T-014・T-015） | **PASS**。WordPress 7.2 / PHP 8.4.28 の新規サイトでインストールと有効化に成功。登録・閲覧・画像・書き出し・設定の HTTP 統合テスト1件も成功。 |
| 有効な `0.0.0` からの「今すぐ更新」（T-014） | **FAIL**。WordPress 7.2 / PHP 8.3.37 で実際の GitHub Releases から更新を検出し、公開 ZIP に置換した。直後の更新チェックで、同一リクエスト中に動作していた旧版のアップデーターが、置換済みの `vendor/` から `Requester` を読み込もうとして PHP の致命的エラーになった。別リクエストでは `1.0.0` が有効で、原文・画像・設定・管理者専用ページと画像の認可を維持した。 |
| 無効化してから公開 ZIP で置き換え（T-013・T-014） | **PASS**。同じデータを持つ `0.0.0` を無効化し、管理画面から公開 ZIP をアップロードして置き換え、再有効化した。公開 ZIP の適用と、原文・画像・設定・認可の維持を確認した。 |

通常の更新操作に残るエラーは [Issue #10](https://github.com/Olein-jp/od-admin-manual/issues/10) で追跡する。旧版利用者向けの置き換え手順を [公開リリースの注記](https://github.com/Olein-jp/od-admin-manual/releases/tag/1.0.0) に記載した。

## 1.0.1 の更新回帰検証

`0.0.0` のオートローダーは更新リクエストの終了時まで動作する。1.0.1 の配布 ZIP では、その間に必要となる `Requester.php` を旧パスにも同梱する。構成検査は、旧パスの1ファイルとロック済み依存の原本が一致し、他の未分離の依存が混入しないことを確認する。通常起動時は分離済みの依存を使う。

[管理画面更新の検証スクリプト](../tests/Integration/verify_admin_update.py) を使い、独立した WordPress 7.2 のサイトで公開済み `0.0.0`（PHP 8.3.37）と `1.0.0`（PHP 8.4.28）を、模擬 GitHub 応答から候補 ZIP に更新した。両方で「今すぐ更新」の成功応答、1.0.1 の有効状態、原文・画像・設定・認可の維持を確認した（F-016・F-017、T-013・T-014）。

公開後の再検証では、旧版と架空のマニュアルを登録できる隔離サイトを準備し、公開中の版を指定して実行する。

```bash
bash scripts/package-example.sh
OD_MANUAL_TEST_URL=http://localhost:<専用ポート> \
  python3 tests/Integration/verify_admin_update.py 0.0.0 1.0.1 dist/od-admin-manual-example.zip
```

公開後、WordPress 7.2 の隔離サイトで、GitHub Releases の公開 ZIP を使って次の更新を確認した。いずれも「今すぐ更新」が成功し、別リクエストで 1.0.1 が有効であることを確認した。エクスポートした Markdown と画像は入力とバイト単位で一致し、閲覧設定とページ・画像の認可も維持された。

| 更新元 | PHP（Web / CLI） | 結果 |
| --- | --- | --- |
| 0.0.0 | 8.3.37 / 8.3.37 | PASS |
| 1.0.0 | 8.4.28 / 8.4.28 | PASS |

タグ `1.0.1` のコミットは `8c94f4364bd920e10fb59053c8df29e69776392b`。公開アセットは版付き ZIP 1件で、SHA-256 は `2e11fe1283d98f06e0df81bd2ebfaeda56953a5062af5414575e2df48684e18b`。ZIP の整合性・構成検査（495ファイル、実行時依存12件）と GitHub API のダイジェスト照合は成功。[候補の CI](https://github.com/Olein-jp/od-admin-manual/actions/runs/49824632643) · [リリースジョブ](https://github.com/Olein-jp/od-admin-manual/actions/runs/49825370321) · [公開リリース](https://github.com/Olein-jp/od-admin-manual/releases/tag/1.0.1)
