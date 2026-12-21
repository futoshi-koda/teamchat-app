# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 現状

「チームチャットアプリ」（社内向けチャット。Laravel 10 / PHP ^8.1 / MySQL 8.4）の開発用リポジトリ。**機能は、`acceptance.md` の7単位（認証・チャンネル・メンバー管理・メッセージ・スレッド・検索・公開API）がすべて実装済み**（公開API は `routes/api.php` の2本。例外の返し方は `Handler`、PA-15）。どこまで進んだかは、GitHub のイシュー（1単位＝1件）の状態で見る。作るべきものは `docs/` と `mockup/` に書いてある。ドキュメントとコミットメッセージは日本語。

## コマンド

開発は Laravel Sail（Docker）前提。ホストに PHP は要らない。

```bash
./vendor/bin/sail up -d                # 起動（MySQL が healthy になるまで約30秒待つ）
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan migrate:fresh --seed   # 初期データ込みで作り直す（Seeder は仕様 5-4 の内容で作る）
./vendor/bin/sail test                 # 全テスト（phpunit。DB は `testing`）
./vendor/bin/sail test --filter=ExampleTest      # 1つだけ実行（`sail artisan test --filter=...` でも同じ）
./vendor/bin/sail bin pint             # 整形（laravel/pint）
./vendor/bin/sail test tests/Feature/ExampleTest.php   # ファイル指定
./vendor/bin/sail stop                 # 止める（`down -v` は DB の中身も消す）
```

- テストは `phpunit.xml` で `DB_DATABASE=testing` を使う。`testing` DB は Sail の MySQL コンテナ初回起動時に自動作成される（`compose.yaml`）。
- 初回起動直後の `migrate` で「Connection refused」が出たら MySQL の起動待ちなので、少し待って再実行する。
- `compose.yaml` は PHP 8.5 のランタイムを使う（`composer.json` は `^8.1`）。
- Vite・npm は使わない（`package.json` はない）。CSS は `public/css/app.css` を直接読み込み、JavaScript は画面のテンプレートに直接書く（`features.md` 2-2）。

## 設計書が正（実装前に読む）

実装は `docs/design/` の設計書に従う。**決めが変わったら、コードより先に設計書を直す**（`docs/design/README.md`）。`docs/spec.md`（クライアントの要求）は変えない。疑問は `docs/design/questions.md` の確認事項へ。画面の見た目は `mockup/`（静的HTML、`mockup/design-guide.md` が色・字・状態の決まり）が正で、ピクセル一致は不要。

| ファイル | 中身 |
|:--|:--|
| `features.md` | 機能 F-xx と、作らないもの |
| `questions.md` | 確認事項 Q-xx・クライアント回答 R-xx・自分で決めたこと |
| `screens.md` | 画面 SC-xx・画面項目・入力チェック・画面設計の決定 SD-xx |
| `data.md` | ER図・テーブル定義・CRUD表・決定 DD-xx |
| `permissions-api.md` | 権限マトリクス・ルーティング一覧・公開API・決定 PA-xx |
| `behavior.md` | 状態遷移・シーケンス図・例外方針・決定 BH-xx |
| `acceptance.md` | 受け入れ条件とテスト観点 TP-x-xx |

設計書内の ID（F-/Q-/R-/SD-/DD-/PA-/BH-）は互いに参照し合っている。理由を知りたい決めは、ID を grep して根拠をたどる。図は Mermaid で Markdown 内に書く。

## アーキテクチャ（複数ファイルを読まないと見えない決まり）

- **作りは標準の Laravel MVC**（Model・Blade・Controller）。クラス図は作らない。JavaScript は使わなくても動く作りで、文字数の表示の補助だけに使う。二重押しの防止は作らない。検証は必ずサーバー側。
- **画面の状態は URL で表す**（SPA ではない）。チャンネル画面 `/channels/{channel}` のスレッド・編集中・削除確認・ページ送りは、クエリ `thread` `edit` `delete` `pages` とフラグメント `#m{ID}` `#latest` で持つ。操作後の戻り先ルール（位置の規則）は `permissions-api.md` 2-1。不正なパラメータはエラーにせず通常表示にする。
- **「見られるチャンネル」の判定は1か所**（公開、または `channel_user` に自分がいる）。画面・検索・URL解決・名前の重複判定がすべて同じ定義を使う（`data.md` 3-1）。見られない／存在しない／権限のない操作はすべて**同じ404画面**（SC-10）にする（PA-01）。作成者専用・本人専用の操作は Policy に置き、**呼ぶのはルートの `can:` ミドルウェア**（Controller の `authorize()` や FormRequest の `authorize()` では呼ばない。入力チェックより先に権限を確かめるため。PA-13）。
- **データ**: `users` / `channels` / `channel_user` / `messages`。返信は `messages` の同じ表で `parent_id` を持つ（1段まで、元と同じチャンネル）。`channel_user` は**プライベートチャンネルだけ**に行を持つ（作成者は作成時に入り、外せない）。メッセージは SoftDeletes で、削除済みは本文 NULL の枠として残す。編集は `is_edited` のみ（`updated_at` なし）。削除済みを含める読み出しは画面だけで、検索と公開APIは除く（`data.md` 3-2）。
- **公開API**（`/api/` 以下、ログイン状態を見ない読み取り専用）は2本だけ: 公開チャンネル一覧と、そのメッセージ一覧。プライベートの情報は名前も含めて一切返さない。常に JSON（`Accept` がなくても）、項目名は snake_case、日時は `+09:00` つき ISO 8601、不正・非公開・存在しないIDは同一の404。標準の `routes/api.php` の `/api/user`（`auth:sanctum`）は消し、`config/cors.php` の `allowed_origins` は空にする（`permissions-api.md` 3章）。
- **標準設定の変更が前提**: タイムゾーンを `Asia/Tokyo`、`RouteServiceProvider::HOME` を `/channels` にする。ログイン失敗は「メールアドレス（trim・小文字化）＋IP」の組で1分5回まで（PA-08）。`email_verified_at` と `remember_token` は使わない。
- **文字の扱い**: 改行は受信時に LF へ正規化 → 前後の空白を除く → Unicode コードポイントで文字数判定。上限（表示名30・チャンネル名50・説明200・本文1,000）は設定1か所に置く。`messages.body` と `users.name` は `utf8mb4_bin`、検索は両辺を小文字にした `LIKE`（`%` `_` はただの文字）（DD-05, DD-09, SD-20）。
- **入力チェックのメッセージは日本語**で書く（文言は `screens.md` の入力チェックとメッセージの表に合わせる）。ただし公開 API（`/api/`）の 422 は Laravel 標準の英語のまま（PA-16 ③）。
- ファクトリは `UserFactory`・`ChannelFactory`・`MessageFactory` の3つ（`database/factories/`）。`ChannelFactory` は既定が公開で、プライベートは `private()`（作成者をメンバーに入れるのは画面の作成処理の仕事なので、テストでは `members()->attach()` で足す）。`MessageFactory` は返信が `replyTo($parent)`、削除済みが `deleted()`（本文 NULL と `deleted_at` を同時に入れる）。
- **初期データ**は仕様 5-4 で固定（佐藤 太郎／鈴木 花子／高橋 健、パスワード `password`、チャンネル4つ、返信・編集済み・削除済みを含むメッセージ）。

## 守ってほしい書き方（書く前に読む）

実装を始めると、手近な書き方に流されて破られやすい決めごとの在りか。**中身と理由はここに写さない**。該当する行の在りかを、書く前に読む。レビュー（`pr-review-report`）は差分が届いてから走るので、ここは書く前に効かせるためのもの。

| 決めごと | 在りか |
|:--|:--|
| 見られるチャンネルの判定と、見られない・権限のないときの応答、Policy を呼ぶ場所 | `data.md` 3-1、`permissions-api.md` 1-4・1-5、PA-01・PA-13 |
| 削除済みメッセージの読み出し（どこで含め、どこで除くか） | `data.md` 3-2、BH-02、PA-11 |
| メッセージの削除の処理（本文の扱い） | `data.md` 2-4・2-5、DD-01 |
| ログと例外（何を書かない・何を外へ出さない） | `behavior.md` 3-1・E-16・E-18、BH-06 |
| 失敗したときの動き（二重削除・同時登録・セッション切れ・ログイン失敗など） | `behavior.md` 3-2 |
| 公開 API の項目・エラー・回数制限 | `permissions-api.md` 3 章、PA-06・PA-12・PA-15・PA-16 |
| 文字数・改行・パスワードの数え方と照合 | `screens.md` 4-1、SD-20・SD-23、`data.md` DD-05・DD-09 |
| 入力エラーの文言と、エラーにしないもの | `screens.md` 4-2・4-3・4-4 |
| 画面の状態（URL のパラメータ）と、操作後の戻り先の位置 | `permissions-api.md` 2-1、PA-03・PA-09 |
| JavaScript を使ってよい範囲・二重押しの防止 | `questions.md` Q-22、`screens.md` SD-19、`behavior.md` BH-05 |
| 作らないもの・モックにない部品や文言 | `features.md` 2 章、`screens.md` SD-06・SD-14 |
| 標準のまま使わないもの・標準から変えるもの | `data.md` 2-6・DD-06・DD-07・DD-10、`permissions-api.md` 3-6・PA-02 |

## 作業の進め方

### ブランチとプルリクエスト

実装は `acceptance.md` の7単位（認証・チャンネル・メンバー管理・メッセージ・スレッド・検索・公開API）に分け、**1単位＝イシュー1件＝ブランチ1本＝PR1本**にする。

#### ブランチの名前

英小文字とハイフンだけで書く。形は、イシューに紐づくかどうかで決める。

| 場面 | 形 | 例 |
|:--|:--|:--|
| 実装単位（イシューに紐づく） | `feat/<イシュー番号>-<英語の短い名前>` | `feat/4-authentication` |
| イシューに紐づかない直し | `<種類>/<英語の短い名前>`（イシュー番号は付けない） | `docs/javascript-scope-and-harness`、`chore/add-claude-harness` |

- 種類は、直す対象で決める。**設計書・CLAUDE.md・`docs/` だけの修正は `docs`**、**`.claude/`（rules・skills・settings.json）など開発の道具の修正は `chore`**。コミットメッセージの先頭（`docs:`・`chore:`・`feat:`）と同じ種類を使う。

#### PR を出す・マージする

PR を出すとき、マージしてブランチを消すときは、**`open-pr` スキル**を使う。出す前の点検、PR 本文の型（実装単位・設計書との関係・テスト結果・受け入れ条件の突き合わせ）、マージ後のブランチ削除は、そちらに書いてある。
