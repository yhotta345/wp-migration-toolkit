# WP Migration Toolkit

[![CI](https://github.com/yhotta345/wp-migration-toolkit/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/yhotta345/wp-migration-toolkit/actions/workflows/ci.yml)

[English](README.md) | 日本語

WordPressのコンテンツを監査し、安全なサイト移行を支援するWP-CLIツールキットです。

> WP Migration Toolkitは独立したプロジェクトです。WordPress Foundation、WordPress.org、WP-CLIプロジェクトとは提携しておらず、承認や支援も受けていません。

WP Migration Toolkitは、投稿に保存された未加工の `post_content` を読み取り、テーマ変更、プラグインの廃止、ドメイン移行、サイトリニューアルで対処が必要になるショートコード、Gutenbergブロック、URL参照を報告するWP-CLIパッケージです。v0.1.0は**監査（Audit）のみ**を提供し、コンテンツは一切変更しません。

## 開発背景・解決する課題

移行作業の前には、次のような疑問に答える必要があります。

- 旧テーマや廃止したプラグインのショートコードが、まだ本文に残っていないか
- 保存済みのブロックのうち、新しいサイトで登録されていないものはどれか
- クラシックエディタ形式とブロック形式のコンテンツがどの程度混在しているか
- 旧ドメインを参照しているリンクや画像がどこに残っているか
- 影響を受ける投稿は何件で、どの投稿か

数千件の投稿を手作業で確認するのは現実的ではありません。また、`wp search-replace` や `wp post list` はショートコードやブロックの構造を解釈しません。本ツールはWordPress自身のパーサーでコンテンツを解析し、投稿数と出現回数を区別して報告します。これにより、作業に着手する前に影響範囲を把握できます。

## 主な機能

- `wp migration audit`：コンテンツ形式、ショートコード、ブロック、外部URLを1回の走査で集計。投稿単位の詳細出力にも対応
- `wp migration shortcodes scan`：ショートコードのタグと登録状態。未登録タグ、特定タグでの絞り込み
- `wp migration blocks scan`：ネストを含むブロック名と登録状態。名前空間、ブロック名での絞り込み
- `wp migration urls scan`：リンク、画像、埋め込み、メディアが参照するホスト。内部/外部の分類と、ドメイン、種別、外部のみでの絞り込み
- table、CSV、JSONでの出力。`--details` による投稿単位の出力
- 大規模サイト向けのバッチ処理（IDベースのキーページネーション）
- 読み取り専用：本ツール自身はデータベースやファイルへの書き込み、HTTPリクエストを行いません

## 動作要件

| コンポーネント | 対応目標 | 本リポジトリで検証したバージョン |
|---|---|---|
| PHP | 8.1以上 | 8.1.32、8.1.34、8.3.37、8.5.13 |
| WordPress | 6.6以上 | 6.6.2、7.1.5 |
| WP-CLI | 2.11以上 | 2.11.0、3.0.1 |
| データベース | 利用中のWordPressが対応するMySQLまたはMariaDB | MySQL 8.4.13 |

検証済みの組み合わせ（Docker環境。[開発環境の構築手順](#開発環境の構築手順)を参照）は、PHP 8.1.32 + WordPress 6.6.2 + WP-CLI 2.11.0、PHP 8.3.37 + WordPress 7.1.5 + WP-CLI 3.0.1、PHP 8.5.13 + WordPress 7.1.5 + WP-CLI 3.0.1 の3つです。同じWordPressとWP-CLIの3つの組み合わせは、GitHub Actions（Ubuntu 24.04、PHP 8.1.34・8.3.37・8.5.13、MySQL 8.4.13）でもテストが成功しています（[テストの実行方法](#テストの実行方法)を参照）。その他の組み合わせ、MariaDB、マルチサイト環境は未検証です。

## インストール方法

本ツールはWordPressプラグインではなく、WP-CLIパッケージとして配布します。WordPressサイト側には何もインストールされません。

GitHubから（`main` ブランチを `dev-main` としてインストールします。認証情報は不要です）：

```bash
wp package install https://github.com/yhotta345/wp-migration-toolkit.git
```

このURLからのインストールは、GitHubの認証情報を使わない新規のDocker環境で、PHP 8.1.32 + WordPress 6.6.2 + WP-CLI 2.11.0、PHP 8.3.37 + WordPress 7.1.5 + WP-CLI 3.0.1 の2つの組み合わせで検証済みです。Gitは不要です（ComposerがGitHubのアーカイブからダウンロードします）。

ローカルのチェックアウトから：

```bash
wp package install /path/to/wp-migration-toolkit
```

インストールの確認：

```bash
wp package list
wp help migration
```

アンインストール：

```bash
wp package uninstall yhotta345/wp-migration-toolkit
```

パッケージが要求するのはPHPのみです。インストール時にWP-CLI本体や他のComposer依存関係は導入されません。

## クイックスタート

まずステージング環境で実行してください（[読み取り専用について](#読み取り専用について)を参照）。

```bash
# 公開済みの投稿・固定ページ・公開カスタム投稿タイプの概要
wp migration audit

# 登録されていないショートコード
wp migration shortcodes scan --unregistered

# サーバー側に登録されていないブロック
wp migration blocks scan --unregistered

# 旧ドメインへの参照を投稿単位で表示
wp migration urls scan --domain=old.example.com --details

# 投稿単位のレポートを表計算ソフト用に出力
wp migration audit --details --format=csv > audit.csv
```

## コマンド一覧

| コマンド | 用途 |
|---|---|
| `wp migration audit` | コンテンツ形式、ショートコード、ブロック、外部URLの概要（投稿数） |
| `wp migration shortcodes scan` | ショートコードのタグ別の投稿数・出現回数 |
| `wp migration blocks scan` | ブロック名別の投稿数・出現回数 |
| `wp migration urls scan` | 参照先ホスト別の投稿数・出現回数 |

各コマンドのオプションは `wp help` で確認できます。

```bash
wp help migration
wp help migration audit
wp help migration shortcodes scan
wp help migration blocks scan
wp help migration urls scan
```

## 各コマンドの使用例

### `wp migration audit`

```bash
wp migration audit
wp migration audit --post_type=post,page
wp migration audit --post_status=publish,draft
wp migration audit --post_id=123,456
wp migration audit --batch-size=100
wp migration audit --format=json
wp migration audit --details --format=csv > audit.csv
```

集計値の定義です。値はすべて**投稿数**で、出現回数ではありません。

| 指標 | 定義 |
|---|---|
| `total_posts` | 調査した投稿数 |
| `empty_content_posts` | `post_content` が空、または空白文字のみ |
| `classic_only_posts` | 空ではなく、ブロック区切り（`<!-- wp:`）を含まない |
| `block_content_posts` | ブロック区切りを1つ以上含む。クラシック形式とブロック形式が混在する投稿もここに含める |
| `posts_with_shortcodes` | ショートコード（登録済み・未登録を問わない）を1つ以上含む |
| `posts_with_unregistered_shortcode_candidates` | 未登録ショートコード候補を1つ以上含む |
| `posts_with_unregistered_blocks` | サーバー側で登録されていないブロックを1つ以上含む |
| `posts_with_external_urls` | サイトのホストと異なるホストのURLを1つ以上含む |

`empty_content_posts + classic_only_posts + block_content_posts = total_posts` が成り立ちます。

`--details` を指定すると、集計の代わりに投稿ごとに1行を出力します。項目は `post_id`、`post_type`、`post_title`、`post_status`、`content_format`（`empty`、`classic`、`block`）、`shortcode_occurrences`、`unregistered_shortcode_occurrences`、`block_occurrences`、`unregistered_block_occurrences`、`url_occurrences`、`external_url_occurrences` です。

### `wp migration shortcodes scan`

```bash
wp migration shortcodes scan
wp migration shortcodes scan --unregistered
wp migration shortcodes scan --tag=old_button
wp migration shortcodes scan --tag=old_button --details
```

集計出力の項目は `tag`、`posts`、`occurrences`、`registered` です。詳細出力の項目は `post_id`、`post_type`、`post_title`、`post_status`、`tag`、`occurrences`、`registered` です。

### `wp migration blocks scan`

```bash
wp migration blocks scan
wp migration blocks scan --unregistered
wp migration blocks scan --namespace=legacy-theme
wp migration blocks scan --block=legacy-theme/box
wp migration blocks scan --unregistered --details
```

集計出力の項目は `block`、`namespace`、`posts`、`occurrences`、`registered` です。詳細出力の項目は `post_id`、`post_type`、`post_title`、`post_status`、`block`、`occurrences`、`registered` です。

### `wp migration urls scan`

```bash
wp migration urls scan
wp migration urls scan --external
wp migration urls scan --domain=old.example.com
wp migration urls scan --type=image
wp migration urls scan --domain=old.example.com --details
```

集計出力の項目は `host`、`posts`、`occurrences`、`internal` です。詳細出力の項目は `post_id`、`post_type`、`post_title`、`post_status`、`url`、`host`、`type`、`attribute`、`occurrences`、`internal` です。

## 共通オプション

| オプション | 内容 | デフォルト |
|---|---|---|
| `--post_type=<types>` | カンマ区切りの投稿タイプ | WordPress内部用を除く公開投稿タイプ |
| `--post_status=<statuses>` | カンマ区切りの投稿ステータス | `publish` |
| `--post_id=<ids>` | カンマ区切りの投稿ID | 指定なし |
| `--format=<format>` | `table`、`csv`、`json` | `table` |
| `--batch-size=<number>` | 1回のクエリで取得する投稿数（1〜1000） | `200` |
| `--details` | 集計の代わりに投稿単位で出力 | なし |

対象の選択ルールは次のとおりです。

- **デフォルトの投稿タイプ**は、`public => true` で登録された投稿タイプから、WordPress内部用の投稿タイプを除いたものです。標準のインストールでは `post` と `page`、および公開カスタム投稿タイプが対象になります。
- **WordPress内部用の投稿タイプ**は、`post` と `page` 以外の組み込み投稿タイプです（`attachment`、`revision`、`nav_menu_item`、`wp_block`、`wp_template`、`wp_template_part`、`wp_navigation` など）。明示的に指定してもエラーになります。
- **非公開のカスタム投稿タイプ**はデフォルトでは対象外ですが、`--post_type` で明示的に指定すれば調査できます。
- `trash`、`auto-draft`、`inherit` は調査対象外で、指定するとエラーになります。
- `--post_type`、`--post_status`、`--post_id` はAND条件で組み合わされます。たとえば下書きを `--post_id` で指定する場合は、`--post_status` に `draft` を含める必要があります。指定したIDのうち調査されなかったものは、STDERRに警告として表示されます。

入力値の検証：未登録の投稿タイプやステータス、正の整数でない投稿ID、未対応の出力形式、1〜1000の範囲外のバッチサイズ、`post,,page` のような空の要素、フラグへの値の指定（`--details=yes`）、未対応のオプションは、いずれも具体的なエラーメッセージを表示し、終了コード1で終了します。

## コマンド固有のオプション

| コマンド | オプション | 内容 |
|---|---|---|
| `shortcodes scan` | `--unregistered` | 登録されていないタグのみ |
| `shortcodes scan` | `--tag=<tag>` | 指定したタグのみ（完全一致、大文字・小文字を区別） |
| `blocks scan` | `--unregistered` | サーバー側で登録されていないブロックのみ |
| `blocks scan` | `--namespace=<namespace>` | 指定した名前空間のブロックのみ（例：`legacy-theme`） |
| `blocks scan` | `--block=<name>` | 指定したブロックのみ（例：`legacy-theme/box`） |
| `urls scan` | `--domain=<host>` | 指定したホストのみ。大文字・小文字を区別しない完全一致で、サブドメインは含まない |
| `urls scan` | `--external` | サイトのホスト以外のみ |
| `urls scan` | `--type=<type>` | `link`、`image`、`embed`、`media` |

## 出力例

以下は、開発環境（サイトのホストは `localhost`）で架空のテストデータ [`tests/Fixtures/small-posts.php`](tests/Fixtures/small-posts.php) に対して実行した実際の出力です。

```text
$ wp migration audit
+----------------------------------------------+-------+
| metric                                       | value |
+----------------------------------------------+-------+
| total_posts                                  | 9     |
| empty_content_posts                          | 2     |
| classic_only_posts                           | 3     |
| block_content_posts                          | 4     |
| posts_with_shortcodes                        | 3     |
| posts_with_unregistered_shortcode_candidates | 2     |
| posts_with_unregistered_blocks               | 1     |
| posts_with_external_urls                     | 3     |
+----------------------------------------------+-------+
```

```text
$ wp migration shortcodes scan
+-------------+-------+-------------+------------+
| tag         | posts | occurrences | registered |
+-------------+-------+-------------+------------+
| old_button  | 2     | 2           | false      |
| old_tab     | 1     | 2           | false      |
| old_gallery | 1     | 1           | false      |
| old_tabs    | 1     | 1           | false      |
| wmt_button  | 1     | 1           | true       |
| wmt_note    | 1     | 1           | true       |
+-------------+-------+-------------+------------+
```

```text
$ wp migration blocks scan --unregistered
+------------------+--------------+-------+-------------+------------+
| block            | namespace    | posts | occurrences | registered |
+------------------+--------------+-------+-------------+------------+
| legacy-theme/box | legacy-theme | 1     | 2           | false      |
+------------------+--------------+-------+-------------+------------+
```

```text
$ wp migration urls scan
+---------------------+-------+-------------+----------+
| host                | posts | occurrences | internal |
+---------------------+-------+-------------+----------+
| old.example.com     | 3     | 8           | false    |
| localhost           | 3     | 5           | true     |
| media.example.net   | 1     | 2           | false    |
| www.example.org     | 1     | 2           | false    |
| cdn.example.net     | 1     | 1           | false    |
| private.example.net | 1     | 1           | false    |
| res.example.net     | 1     | 1           | false    |
| sub.old.example.com | 1     | 1           | false    |
| video.example.com   | 1     | 1           | false    |
+---------------------+-------+-------------+----------+
```

投稿単位のCSV出力です。2件目のタイトルは `=` で始まるため、先頭に `'` が付与されています（[出力ルール](#出力ルール)を参照）。

```text
$ wp migration shortcodes scan --tag=old_button --details --format=csv
post_id,post_type,post_title,post_status,tag,occurrences,registered
4,post,"Fixture: shortcodes",publish,old_button,1,false
12,post,"'=HYPERLINK(""https://attacker.example.com"",""click"")",publish,old_button,1,false
```

```text
$ wp migration audit --details --format=csv --post_id=4,5,6
post_id,post_type,post_title,post_status,content_format,shortcode_occurrences,unregistered_shortcode_occurrences,block_occurrences,unregistered_block_occurrences,url_occurrences,external_url_occurrences
4,post,"Fixture: shortcodes",publish,classic,6,5,0,0,0,0
5,page,"Fixture: nested blocks",publish,block,0,0,12,2,2,1
6,post,"Fixture: URL references",publish,classic,0,0,0,0,18,15
```

JSONでは、整数と真偽値をJSONの型のまま出力します。

```text
$ wp migration blocks scan --unregistered --details --format=json
[{"post_id":5,"post_type":"page","post_title":"Fixture: nested blocks","post_status":"publish","block":"legacy-theme\/box","occurrences":2,"registered":false}]
```

STDOUTが端末でない場合（パイプやファイルへのリダイレクト）、WP-CLIは `table` 形式を罫線なしのタブ区切りで出力します。機械処理には `--format=csv` または `--format=json` を使用してください。

### 出力ルール

- 項目名は英語のsnake_caseです。件数は整数です。
- 集計出力は出現回数の降順、同数の場合は識別子の昇順で並びます。詳細出力は投稿IDの昇順、次に識別子の昇順です。同じデータからは常に同じ出力が得られます。
- **JSON**：真偽値は `true`/`false`、件数は数値で、値は加工しません。0件の場合は `[]` を出力します。
- **CSV**：真偽値は `true`/`false` です。引用符、カンマ、改行はWP-CLIのCSV出力処理で適切に引用されます。0件でもヘッダー行を出力します。`=`、`+`、`-`、`@`、タブ、復帰文字で始まる文字列には、表計算ソフトが数式として評価しないよう先頭に `'` を付与します（CSVインジェクション対策）。この処理はCSV出力にのみ適用します。
- **table**：真偽値は `true`/`false` です。値に含まれる制御文字（ANSIエスケープシーケンス、タブ、改行、Unicodeの双方向制御文字など）は、`\x1B` や `\u202E` のような可視の表記に置き換えます。これにより、投稿タイトルやURLによって端末の表示や表の体裁が変更されることを防ぎます。JSONは制御文字を自身でエスケープし、CSVは値を変更しません。
- STDOUTにはレポートのみを出力します。警告（一致しなかった `--post_id` など）とエラーはSTDERRに出力するため、パイプ処理が正しく動作します。

```bash
wp migration audit --format=json | jq .
wp migration shortcodes scan --format=csv > shortcodes.csv
wp migration blocks scan --unregistered --format=json > blocks.json
```

- 終了コード `0`：調査が完了した場合です。未登録のブロックやショートコード候補が見つかった場合も含みます。終了コード `1`：引数エラー、データベースエラー、解析処理の失敗です。
- レポートは、対象の投稿をすべて調査し終えてから出力します。途中のバッチでデータベースエラーが発生するなど、調査が途中で失敗した場合は、STDOUTには何も出力しません。エラーはSTDERRに出力し、終了コードは `1` になります。クエリの失敗を「投稿がもうない」として扱うことはありません。

## 実務での利用シーン

- **テーマ変更**：切り替える前に、旧テーマのショートコードやブロック（`--namespace=old-theme`）と、それを使っている投稿を洗い出す
- **プラグインの廃止**：ページビルダーやフォームプラグインのショートコードがまだ使われているか、どこで使われているかを確認する（`--tag=... --details`）
- **ドメイン移行・HTTPS化**：旧ホストを参照しているリンクや画像を探す（`urls scan --domain=old.example.com --details`）
- **リニューアルの計画**：クラシック形式とブロック形式の比率や、手作業が必要な投稿数を見積もる
- **移行の前後**：各工程のJSON出力を保存して件数を比較する（比較機能そのものは将来のバージョンで予定）

## 読み取り専用について

本ツール自身はデータ更新処理を行いません。

- 投稿の取得には `SELECT` クエリのみを使用し、投稿、投稿メタデータ、オプションなどのデータを追加・更新・削除しません。
- テーマ、プラグイン、ファイルを変更しません。外部へのデータ送信やHTTPリクエストも行いません（URLは分類するだけで、アクセスしません）。
- ショートコードの実行、ブロックのレンダリング、`the_content` フィルターの適用は行いません。解析対象は、データベースに保存されている未加工の `post_content` です。

ただし、通常のWP-CLIコマンドと同様に、コマンドの実行時にはWordPress本体、有効なテーマ、プラグインが読み込まれます。WordPressの起動中に他のコードが行う処理（たとえばプラグインが `init` でオプションを書き込むなど）は、本ツールでは制御できません。そのため、次の点に注意してください。

- まずステージング環境やローカルの複製で実行し、その結果を確認してから本番環境で実行してください。
- `--skip-plugins` や `--skip-themes` を使うと読み込まれるコードを減らせます。ただし、スキップしたプラグインやテーマが登録するショートコードやブロックは「未登録」として報告されます。

統合テストでは、全コマンドの実行前後で全投稿と投稿メタデータのチェックサムを比較しています。また、コマンド実行中のすべてのデータベースクエリを記録し、本ツールのコードに由来する書き込みクエリがないことを確認しています。

**監査レポートには機密情報が含まれる可能性があります。** 投稿タイトル、非公開の下書きや非公開投稿（それらのステータスを指定した場合）、社内のホスト名などが出力に含まれることがあります。レポートの保管・共有には注意し、公開リポジトリにコミットしないでください。

## スキャン対象と対象外

対象：

- 投稿、固定ページ、公開カスタム投稿タイプの `post_content`（明示的に指定した非公開カスタム投稿タイプを含む）
- 指定した投稿ステータス（デフォルトは `publish`）
- マルチサイト環境では、WP-CLIの `--url` で指定した単一サイト（未検証）

対象外：

- 添付ファイルの投稿レコード、リビジョン、ゴミ箱、自動下書き
- カスタムフィールド（投稿メタデータ）、オプション、ウィジェット、ナビゲーションメニュー
- テーマファイル、プラグインファイル、独自データベーステーブル
- CSS内、JavaScript内、ショートコード属性内のURL、およびブロックのJSON属性内にのみ存在するURL
- レンダリング時に動的に生成されるHTML（ショートコードの出力、動的ブロック）
- `core/block` が参照する同期パターンの内容（参照そのものは集計します）
- 外部URLのリンク切れ調査
- マルチサイトの全サイトを横断する調査

### 検出の基準

**ショートコード**：WordPressのショートコード構文で解析します。具体的には、候補タグ名を指定して `get_shortcode_regex()` を使用します（デフォルトでは登録済みタグにしか一致しないため）。囲み型ショートコードは1回として数え、終了タグを別に数えることはありません。自己完結型や属性付きの形式に対応し、異なるタグの囲み型ショートコードの内側にネストしたショートコードも数えます。エスケープされたショートコード（`[[tag]]`）、HTMLコメント内、`pre`、`code`、`script`、`style`、`textarea` 要素内の記述は数えません（Gutenbergのコードブロックと整形済みテキストブロックも対象外になります）。`registered` は、コマンドを実行したWordPress環境で登録されているショートコードに基づきます。

**ブロック**：`parse_blocks()` で解析し、ネストしたブロック（`innerBlocks`）を深さに関係なく数えます。フリーフォーム（クラシック）コンテンツ（ブロック名が `null`）はブロックとして扱いません。`registered` は、現在の環境で `WP_Block_Type_Registry` によりサーバー側で登録されていることを意味します。

**URL**：`WP_HTML_Tag_Processor` で次の属性から読み取ります。

| HTML要素 | 属性 | 分類 |
|---|---|---|
| `a` | `href` | link |
| `img` | `src`、`srcset` | image |
| `iframe` | `src` | embed |
| `video` | `src` | media |
| `video` | `poster` | image |
| `audio` | `src` | media |
| `source` | `src`、`srcset` | media |

- `http`、`https`、プロトコル相対（`//host/...`）のURLは、URLに含まれるホストを使用します。ルート相対（`/path`）とパス相対（`img/a.jpg`）のURLは内部参照として扱い、サイトのホストに集計します。相対URLを絶対URLへ解決することはしません。
- **内部参照**とは、ホストが `home_url()` のホストと一致することを指します（大文字・小文字を区別しない比較）。ポート番号は無視します。`www.` を含め、サブドメインは別のホストとして扱います。
- 属性内のHTMLエンティティはデコードします（`&amp;` → `&`）。
- `mailto:`、`tel:`、`javascript:`、`data:`、`blob:` などHTTP以外のすべてのスキーム、フラグメントのみの参照（`#top`）、空の値、ホストを解析できない `http(s)` URL（`http://` など）は対象外です。
- `srcset` の候補はHTML標準と同じ規則で分割します。URLは空白文字まで続くため、URL内のカンマ（画像CDNでよく使われます）はURLの一部として保持します。記述子（`2x`、`300w` など）の妥当性は検証しません。
- **プライバシー**：`--details` 出力の `url` 列からは、ユーザー情報（`user:password@`）、クエリ文字列、フラグメントを除去します。これらには認証情報、署名付きURLのパラメータ、アクセストークンが含まれる可能性があるためです。ホストと件数は除去前の完全なURLから算出するため、件数には影響しません。クエリ文字列だけが異なるURLは、件数を合算した1行の詳細行になります。URLの**パスはそのまま表示**します。パスにも機密情報（非公開ファイル名、パスに埋め込まれた署名トークン、社内システム名など）が含まれる可能性があるため、`--details` の出力は機密情報として扱ってください。エラーや警告に、本文から検出したURLが含まれることはありません。
- スラッシュとバックスラッシュの任意の組み合わせ2文字で始まる参照（`\\host/`、`/\host/`）は、ブラウザと同様にプロトコル相対URLとして扱います。

## 既知の制約

- **未登録ショートコードは「候補」です。** `[Click here]` のような角括弧付きの文字列と未登録ショートコードを確実に見分けることはできません。未登録タグについては、Markdownリンク（`[text](url)`）と、タグ名の直後が空白・`/`・`]` 以外の文字列（`[Note: ...]`）を除外する2つのヒューリスティックを適用しています。数字で始まるタグ（`[1]`）は対象外です。
- 検出できるショートコードのタグ名は、ASCII英字で始まり、英数字・`_`・`-` で構成されるものです。それ以外の文字を含む登録済みタグは検出されません。
- 同じショートコードを自身の内側にネストする記述（`[box][box][/box][/box]`）はWordPress自体が対応していません。本ツールは、WordPressの対応付けと同じ解釈で報告します。
- `pre`／`code` 要素の除外は、未加工のコンテンツに対するパターンマッチで行っています。閉じられていない要素は除外されません。
- JavaScript側でのみ登録されたブロックは未登録として報告されます。また、登録済みであっても、そのブロックが妥当であることやエディタで正しく表示されることは保証されません。ブロックの妥当性検証は対象外です。
- 途中で失敗した調査が不完全なレポートを出力しないよう、結果の行はすべての出力形式で調査完了までメモリ上に保持します。`--details` ではメモリ使用量が検出件数に応じて増えます（行に含まれるのは短い項目のみで、投稿本文は含みません）。
- 不正なHTMLは `WP_HTML_Tag_Processor` の解釈に従って読み取ります。末尾の閉じられていないタグなど、解析できない箇所に達した場合、その投稿の残りのHTMLはURL検出の対象外になります。
- `www.example.com/page` のようにスキームのないURLは、定義上パス相対URLになるため、内部参照として報告されます。
- 投稿タイトルは保存されている未加工の値です（`the_title` フィルターは適用しません）。
- マルチサイト環境は未検証です。

## 大規模サイトでの利用上の注意

- 投稿は `--batch-size` 件（デフォルト200件、上限1000件）ずつ、主キーによるキーページネーション（`WHERE ID > last_id ORDER BY ID LIMIT n`）で取得します。後半のページになっても各クエリの速度は変わらず、1回の実行で同じ投稿IDを2回読み取ることはありません。
- 調査は一貫したスナップショットではありません。監査の実行中に投稿が追加・更新・削除されると、異なる時点の状態が混在する可能性があります。バッチの読み取り後に更新された投稿は更新前の状態で報告され、読み取り前に削除された投稿は含まれず、実行中に追加された投稿は含まれる場合と含まれない場合があります。正確な結果が必要な場合は、サイトの複製や編集作業のない時間帯に監査してください。
- 取得する列は `ID`、`post_type`、`post_status`、`post_title`、`post_content` のみです。`WP_Post` オブジェクトは生成せず、メタデータやタームのキャッシュも先読みしません。
- `audit` は各投稿を一度だけ取得し、すべてのスキャナーに渡します。
- 本文のためのメモリ使用量は、投稿の総数ではなくバッチサイズに比例します（メモリ上に置く `post_content` は1バッチ分のみ）。これに加えて、結果の行を調査完了まで保持します。`--details` では検出件数に応じて増えます。

`WP_Query` ではなく `$wpdb` を使用する理由は3つあります。1つ目に、`WP_Query` は `pre_get_posts` などのクエリフィルターを実行するため、多言語化プラグインや会員制プラグインなどによって取得される投稿が変わる可能性があります。2つ目に、キーページネーションに対応していません。3つ目に、監査には不要な `WP_Post` オブジェクトやキャッシュを生成します。本ツールは `$wpdb->posts` に対して、プリペアドステートメントによる `SELECT` 文のみを発行します。

### 計測結果

計測環境は開発環境です（Apple M4搭載MacのDocker Desktop、Dockerに10 CPU・8 GBメモリを割り当て、PHP 8.3.37、WordPress 7.1.5、WP-CLI 3.0.1、MySQL 8.4.13）。対象は6,011件の投稿（`scripts/seed.php perf` で生成した架空の投稿6,000件と小規模テストデータ）で、ステータスは `publish,draft` です。処理時間とピークメモリは、`scripts/benchmark.php` によるプロセス内実行3回の中央値です。ピークメモリは、WordPressとWP-CLIがすでに使用しているメモリからの増加分です。

| シナリオ | 出力行数 | 処理時間（秒） | ピークメモリ（MiB） |
|---|---|---|---|
| `audit --batch-size=50` | 8 | 0.16 | 0.2 |
| `audit --batch-size=200` | 8 | 0.13 | 0.6 |
| `audit --batch-size=1000` | 8 | 0.13 | 2.7 |
| `audit --details` | 6,011 | 0.14 | 14.2 |
| `shortcodes scan` | 6 | 0.02 | 0.6 |
| `blocks scan` | 12 | 0.04 | 0.6 |
| `urls scan` | 9 | 0.09 | 0.6 |
| `urls scan --details` | 10,522 | 0.11 | 23.5 |

`--details` では、すべての結果行を調査完了まで保持するため、ピークメモリは行数に応じて増えます（今回の計測では1行あたり約2〜2.5 KiB）。

別プロセスとして実行した場合、`wp migration audit --post_status=publish,draft --format=json` の実行時間は0.24〜0.46秒、最大常駐メモリは約80 MBでした。これは `wp eval "1;"`（WordPressとWP-CLIの起動のみ）と同程度です。生成した投稿は短い（1件あたり約1 KB）ため、本文が長くプラグインの多い実際のサイトでは、より時間がかかります。大規模な本番データベースで実行する前に、ステージング環境で計測してください。

## 開発環境の構築手順

必要なもの：Docker（Docker Compose v2）。PHP、Composer、WP-CLIはコンテナ内で実行します。

```bash
cp .env.example .env
./scripts/setup.sh
```

`setup.sh` は再実行できます。実行内容は次のとおりです。

1. WP-CLIイメージ（公式の `wordpress:cli` イメージにComposerとgitを追加）をビルドし、MySQLとWordPressを起動する
2. WordPressが未インストールであれば `http://localhost:8080` にインストールする
3. Composerの開発用依存関係を（Dockerボリュームに）インストールする
4. このリポジトリを `wp package install /workspace` でWP-CLIパッケージとしてインストールする
5. 架空のテスト用投稿を投入する（`scripts/seed.php small`）

コマンドの実行：

```bash
docker compose run --rm wpcli wp migration audit
docker compose run --rm wpcli wp help migration
```

パイプやリダイレクトを使う場合は、TTYによってSTDOUTとSTDERRが混ざらないよう `-T` を指定してください。

```bash
docker compose run --rm -T wpcli wp migration audit --format=json | jq .
```

サービスとデータ：

| サービス | イメージ | 備考 |
|---|---|---|
| `db` | `mysql:8.4.13` | ホストには公開しない |
| `wordpress` | `wordpress:7.1.5-php8.3-apache` | `127.0.0.1:${WP_PORT}`（デフォルト8080）にのみ公開 |
| `wpcli` | `docker/wpcli/Dockerfile` からビルド（`wordpress:cli-3.0.1-php8.3`） | uid/gid 33（WordPressイメージの `www-data`）で実行 |

- データは名前付きボリューム（`db_data`、`wordpress_data`、`vendor`、`wpcli_home`）に保存されます。`docker compose down` ではボリュームは残ります。`docker compose --profile cli down -v` を実行すると、このプロジェクトのボリュームがすべて削除されます（`--profile cli` を付けない場合、`wpcli` だけが使うボリュームは残ります）。
- `.env.example` の認証情報は、使い捨てのローカル環境専用です。
- `tests/Fixtures/mu-plugins/wmt-dev-fixtures.php` はmust-useプラグインとしてマウントされます。テストデータで使う架空の投稿タイプ、ショートコード、ブロックを登録するもので、パッケージには含まれません。
- イメージのバージョンとポート番号は `.env` で設定します。最低対応バージョンなどで別の環境を並行して動かす場合は、`COMPOSE_PROJECT_NAME` と `WP_PORT` を変えた別のenvファイルを使用します。

```bash
sed -e 's/^COMPOSE_PROJECT_NAME=.*/COMPOSE_PROJECT_NAME=wp-migration-toolkit-min/' \
    -e 's/^WP_PORT=.*/WP_PORT=8081/' \
    -e 's/^WORDPRESS_IMAGE_TAG=.*/WORDPRESS_IMAGE_TAG=6.6.2-php8.1-apache/' \
    -e 's/^WPCLI_IMAGE_TAG=.*/WPCLI_IMAGE_TAG=cli-2.11.0-php8.1/' .env.example > .env.min
ENV_FILE=.env.min ./scripts/setup.sh
docker compose --env-file .env.min run --rm --workdir /workspace wpcli composer test
```

テストデータ（すべて架空のデータで、予約済みドメイン `example.com`、`example.org`、`example.net` のみを使用）：

```bash
# テストとREADMEの出力例で使う小規模データ
docker compose run --rm wpcli wp eval-file /workspace/scripts/seed.php small

# パフォーマンス計測用の6,000件のデータとベンチマーク
docker compose run --rm wpcli wp eval-file /workspace/scripts/seed.php perf 6000
docker compose run --rm wpcli wp eval-file /workspace/scripts/benchmark.php

# テストデータの削除（seed.phpが作成した投稿のみを削除）
docker compose run --rm wpcli wp eval-file /workspace/scripts/seed.php reset perf
```

## テストの実行方法

```bash
docker compose run --rm --workdir /workspace wpcli composer lint              # PHPCS（WordPress Coding Standards + PHPCompatibilityWP）
docker compose run --rm --workdir /workspace wpcli composer test              # 単体テスト + 統合テスト
docker compose run --rm --workdir /workspace wpcli composer test:unit
docker compose run --rm --workdir /workspace wpcli composer test:integration
docker compose run --rm --workdir /workspace wpcli composer lint:fix          # PHPCBF
```

- **単体テスト**（`tests/Unit`）はスキャナーとサポートクラスをテストします。スキャナーはWordPress自身のパーサーを使うため、WordPress本体を読み込みます。ただし、登録状態の判定は差し替えて実行し、テストデータは必要としません。
- **統合テスト**（`tests/Integration`）は、`wp package install` でパッケージを導入した実際の `wp` コマンドを、投入済みのテストデータに対して実行します。確認する項目は、コマンド登録とヘルプ、絞り込み、投稿数と出現回数の正確性、バッチ処理、全出力形式、0件時の出力、不正な引数、CSVインジェクション対策、読み取り専用の検証です。
- Docker外で実行する場合は、`WP_ROOT` にテスト用mu-pluginとテストデータを導入したWordPressのパスを、`WP_CLI_BIN` にWP-CLIの実行ファイルを指定してください。手順は [`.github/workflows/ci.yml`](.github/workflows/ci.yml) を参照してください。

GitHub Actionsのワークフローは、pushとプルリクエストのたびに、PHP 8.3でPHPCSを実行します。テストは、PHP 8.1 + WordPress 6.6.2 + WP-CLI 2.11.0、PHP 8.3 + WordPress 7.1.5 + WP-CLI 3.0.1、PHP 8.5 + WordPress 7.1.5 + WP-CLI 3.0.1 の各組み合わせで、単体テストと統合テストを実行します。2026-12-03（コミット `0294d81`）の実行では4つのジョブがすべて成功しました。`main` の最新の実行結果は冒頭のバッジに表示されます。

## ロードマップ

将来のバージョン番号と機能は暫定的な計画であり、リリースを保証するものではありません。

- **v0.1.0**：投稿コンテンツ監査、ショートコード調査、ブロック調査、URL参照調査（本リリース）
- **v0.2.0**：カスタムフィールド、HTMLクラス、テーマ依存関係の調査
- **v0.3.0**：変換ルールの定義、Dry Run、差分出力
- **v0.4.0**：コンテンツ変換、バックアップ、ロールバック
- **v0.5.0**：移行前後の比較・検証
- **v1.0.0**：安定版

設計については [docs/architecture.md](docs/architecture.md) を参照してください。

## ライセンス

GPL-2.0-or-later。[LICENSE](LICENSE) を参照してください。
