実施日: 2026-12-21

# 全体の受け入れ 報告

7つの実装単位（認証・チャンネル・メンバー管理・メッセージ・スレッド・検索・公開API）がすべて `main` にマージされた状態（`69e5460`、PR #20 まで）で、設計書と実物を突き合わせた。

## 0. 前提（確かめたときの状態）

| 項目 | 値 |
|:--|:--|
| ブランチ | `main`（`origin/main` と同じ）から切った `chore/handover` |
| 起点のコミット | `69e5460` Merge pull request #20 from futoshi-koda/feat/10-public-api |
| コンテナ | `teamchat-app-laravel.test-1`（`sail-8.5/app`）、`teamchat-app-mysql-1`（`mysql:8.4`、healthy） |
| 初期データ | `sail artisan migrate:fresh --seed` で入れ直した。マイグレーション4本・シーダーとも完了 |

## 1. 突き合わせの結果

突き合わせたのは次の3つ。

- `docs/design/features.md` 1章（機能一覧 F-01〜F-28）
- `docs/design/data.md` 4章（CRUD表）
- 「ここには何も無い」と書いてあるところ（`data.md` 2-6・DD-07・DD-10）と、「今回作らないもの」（`features.md` 2章）

突き合わせた相手は、コード（ルート・Controller・Policy・FormRequest・Model・マイグレーション・画面）と、シード直後の実DBの中身。

### 1-1. 機能一覧（F-01〜F-28）

| 判定 | 内容 |
|:--|:--|
| 一致 | F-01〜F-28 の内容は、実物と合っていた（1-4 のズレ #7・#9 を除く） |
| ズレ | 2件（#7、#9） |

確かめた値:

- ルートは26本（`route:list --except-vendor`）。どれも機能一覧のどれかに当たり、一覧にない機能はなかった。
- 画面の文言は、機能一覧に書いたとおりに画面のテンプレートにあった（「チャンネル一覧を見る」「チャンネルがありません」「作成者は外せません」「さらに古いメッセージを見る」「編集済み」「このメッセージは削除されました」「このメッセージを削除しますか」「返信N件」「の検索結果」「に一致するメッセージはありません」「公開範囲はあとから変更できません」）。
- 公開API の項目（F-24・F-25）は、チャンネルが `id`・`name`・`description`・`creator_name`・`created_at`、メッセージが `id`・`body`・`author_name`・`created_at`・`is_edited`・`reply_count` だった。返信件数は、削除されていない返信だけを数える（`withCount('replies')`）。
- 初期データ（F-28）:

| 条件 | 確かめた値 |
|:--|:--|
| ユーザー | 3人。ID 1＝佐藤 太郎（sato@example.com）、2＝鈴木 花子（suzuki@example.com）、3＝高橋 健（takahashi@example.com） |
| チャンネル | 4つ。ID 1＝全体連絡（公開・作成者2）、2＝開発（公開・作成者1）、3＝雑談（公開・作成者3）、4＝採用プロジェクト（プライベート・作成者1） |
| メッセージ | 40件（削除済みを含む） |
| 「リリース」を含む | 3件 |
| 「議事録」を含む | 0件 |
| 編集済み | 1件 |
| 削除済み | 1件 |
| 返信が付いたメッセージ | 3件（ID 3＝返信1件、ID 14＝返信2件、ID 19＝返信3件） |
| 日時の範囲 | 2026-08-12 09:30:00 〜 2026-08-17 14:32:00 |

### 1-2. CRUD表（`data.md` 4章）

| 判定 | 内容 |
|:--|:--|
| 一致 | ズレ #1〜#6 以外の行は、コードの読み書きと合っていた |
| ズレ | 6件（#1〜#6。どれも書き漏れで、動作のズレではない） |

確かめた値:

- F-02 ログインの `users` は R だけ。`Auth::attempt` に remember を渡していないので、`remember_token` は書かれない。
- F-03 ログアウト・F-04 ログイン必須は、どの表にも触らない（セッションはファイル）。
- F-11 の削除は、`channels` を消すと、`messages`・`channel_user` が外部キーの連鎖（CASCADE）で一緒に消える。
- F-18 の削除は `Message::softDeleteWithBody()` の1回の更新で、`body = NULL` と `deleted_at` を同時に入れる。DB の CHECK 制約 `messages_body_deleted_check` がある。

### 1-3. 「何も無い」と書いてあるところ・作らないもの

| 判定 | 内容 |
|:--|:--|
| 一致 | 「何も無い」の記述（2-6・DD-07・DD-10）はすべて一致。作らないもの29件（2-1 が7件・2-2 が10件・2-3 が12件）は、どれも作られていなかった |
| ズレ | 1件（#10。動くものはないが、標準のファイルが残っている） |

確かめた値:

| 記述 | 確かめた値 |
|:--|:--|
| 作られる表は4つと `migrations` だけ | 実DB の表は `channel_user`・`channels`・`messages`・`migrations`・`users` の5つ |
| 標準の不要な3つのマイグレーションを消す | `database/migrations/` は4本だけ。`Sanctum::ignoreMigrations()` も `AppServiceProvider::register()` にある |
| `messages` に `updated_at` を持たない | マイグレーションに `updated_at` がない。Model は `UPDATED_AT = null` |
| `email_verified_at`・`remember_token` は使わない | 全ユーザーで NULL（`remember_token` が NULL でないもの 0件、`email_verified_at` が NULL でないもの 0件） |
| `channel_user` はプライベートだけ | 行は `(4, 1)`・`(4, 2)` の2つだけ（採用プロジェクトの佐藤 太郎・鈴木 花子） |
| セッション・キャッシュはファイル、キューは sync | `.env.example` が `SESSION_DRIVER=file`・`CACHE_DRIVER=file`・`QUEUE_CONNECTION=sync`。`.env` は読む権限がなく、確かめていない |
| 書き込み・変更ができるAPIは作らない | `routes/api.php` は GET の2本だけ。`/api/user` はない |
| CORS の許可を設定しない | `config/cors.php` の `allowed_origins` は `[]` |
| 公開範囲は作成後に変えない | 編集フォームの欄は `name`・`description` だけ。`update` も2つだけを保存する |
| 返信への返信は作らない | `MessagePolicy::reply` が返信を 404 にする。画面でも、返信には「返信」ボタンを出さない |
| 通知・ブロードキャスト | `app/Notifications`・`app/Mail`・`app/Events`・`app/Jobs` はない。`BroadcastServiceProvider` は `config/app.php` でコメントアウトされている |
| JavaScript は文字数の表示だけ・二重押しの防止は作らない | `<script>` は3か所（`register.blade.php`、`_count-script.blade.php`、`_message-count-script.blade.php`）で、どれも文字数の表示だけ。送信ボタンの無効化と Enter での送信はない |
| パスワードの再設定・表示名とパスワードの変更・退出・作成者の交代・復元 | どのルートもない |

### 1-4. 見つかったズレと、どちらに合わせたか

| # | 場所 | ズレ | 合わせた先 | 状態 |
|:--|:--|:--|:--|:--|
| 1 | CRUD表 F-07 チャンネル作成 | 名前の重複判定で `channel_user` を R しているのに、表は C だけ | 実物（設計書を直した） | 済 |
| 2 | CRUD表 F-10 チャンネル編集 | URL の解決と名前の重複判定で `channel_user` を R しているのに、表は空欄 | 実物（設計書を直した） | 済 |
| 3 | CRUD表 F-11 チャンネル削除 | URL の解決で `channel_user` を R しているのに、表は D（連鎖）だけ | 実物（設計書を直した） | 済 |
| 4 | CRUD表 F-14 メンバーを外す | `{user}` の解決で `users` を R、URL の解決で `channel_user` を R しているのに、表は `channel_user` の D だけ | 実物（設計書を直した） | 済 |
| 5 | CRUD表 F-22 検索 | 結果の行から移る先（`/messages/{message}`）は削除済みも読むのに、備考は「削除済みを除く」だけ | 実物（設計書を直した） | 済 |
| 6 | CRUD表の前書き | F-20 スレッド表示を「表を触らない」として省いていたが、実際は返信を、削除済みも含めて読んでいる | 実物（F-20 の行を足した） | 済 |
| 7 | `features.md` F-05 サイドバー | 0件のときに「チャンネルがありません」を出すこと（SD-25）が書かれていなかった | 実物（設計書を直した） | 済 |
| 8 | `features.md` 25行目、`questions.md` 30行目・Q-36・Q-39 | 「Q-36・Q-39 は実装の前に確認する（確認待ち）」のまま、公開API は実装・マージ済み | 実物（クライアントに確認済みで、想定どおりでよいとの回答。設計書を確認済みに直した） | 済 |
| 9 | `features.md` F-16「改行はそのまま表示する」 | 本文は CSS の `white-space: pre-line` で出していて、改行は残るが、続けた空白・タブは1つに詰まる。設計書に空白の扱いが書かれていない | 実物（決めとして SD-30 に書いた） | 済 |
| 10 | `features.md` 2-2「文字数の表示以外の JavaScript」 | 標準の `resources/js/app.js`・`bootstrap.js`（axios を読み込む）が残っている。レイアウトに `@vite` がないので読み込まれていない | 実物（読み込んでいない Vite の一式を消し、使わないと設計書に書いた） | 済 |

\#1〜#7 は、コードは変えずに `docs/design/data.md` 4章と `docs/design/features.md` F-05 を直した。

\#8 は、`features.md` 25行目、`questions.md` 30行目・Q-36・Q-39、`permissions-api.md` OP-P1、`acceptance.md` AT-04 を、確認済みに直した。OP-P1 には、項目名と日時の書式について社内ポータル側の都合を聞くことが残っている。

\#9 は、`screens.md` に SD-30 を足し、`features.md` F-16 から SD-30 を指すようにした。表示は変えていない。

\#10 は、調べると JS ファイル2つだけでなく、Vite の一式がまるごと使われていなかった（どのレイアウトにも `@vite` がなく、CSS は `public/css/app.css` を直接読む。`resources/css/app.css` は0バイト、`node_modules` もない）。`resources/js/app.js`・`resources/js/bootstrap.js`・`resources/css/app.css`・`vite.config.js`・`package.json` を消し、`features.md` 2-2 に Vite を使わないことを書いた。CLAUDE.md のコマンド一覧から `sail npm run dev` を消し、Vite・npm を使わないことを書き足した。消したあとのテストと整形の結果は 2章。

### 1-5. 範囲外の気づき（今回の3つの突き合わせの外）

- `GET sanctum/csrf-cookie` のルートがある。Sanctum がパッケージから自動で登録するもので、`route:list --except-vendor` には出ず、`permissions-api.md` 2-2 のルーティング一覧にも載っていない。中身は CSRF クッキーを返すだけ。
- `_ignition/*` のルートもあるが、開発時（`APP_DEBUG`）だけのものなので数えていない。

## 2. テストと整形の結果

| 実行したもの | 結果 |
|:--|:--|
| `./vendor/bin/sail test` | 381 passed（2155 assertions）、23.61s |
| `./vendor/bin/sail test --group=slow` | 1 passed（7 assertions）、5.60s。`SearchPerformanceTest`「メッセージが10万件あっても 検索の応答は1秒以内」5.54s |
| `./vendor/bin/sail bin pint --test` | passed（直すべき箇所なし） |

\#10 で Vite の一式を消したあとに、もう一度回した結果:

| 実行したもの | 結果 |
|:--|:--|
| `./vendor/bin/sail test` | 381 passed（2155 assertions）、23.17s |
| `./vendor/bin/sail test --group=slow` | 1 passed（7 assertions）、4.99s |
| `./vendor/bin/sail bin pint --test` | passed |
| `curl` で `http://localhost/login`・`/register` | どちらも 200 |

テストは `testing` DB で動くので、初期データを入れ直した開発用の DB には触れていない。

## 3. 引き渡しの状態

| 項目 | 状態 |
|:--|:--|
| 実装 | 7単位すべて `main` にマージ済み（最後は PR #20） |
| ブランチ | `chore/handover`。設計書の修正（#1〜#10。`data.md`・`features.md`・`questions.md`・`screens.md`・`permissions-api.md`・`acceptance.md`）、CLAUDE.md の修正、Vite の一式の削除（5ファイル）と、この報告がコミットされていない |
| コンテナ | 起動中 |
| 開発用の DB | `migrate:fresh --seed` 直後の初期データ（1-1 の値） |
| 画面での受け入れ（UAT） | 未実施。Playwright MCP がつながらなかった（接続のタイムアウト） |
| セキュリティレビュー | `/security-review` を `main` で実行したが、差分がなく対象がなかった。マージ済みのコードは見ていない |
| 残っていること | OP-P1 の項目名・日時の書式を社内ポータル側に聞く。1-5 の `sanctum/csrf-cookie` の扱いを決める。画面での受け入れ |
