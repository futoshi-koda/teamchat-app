# チームチャットアプリ

## 何のアプリか

20人ほどの会社で使う、社内向けのチャットアプリです。話題ごとの「チャンネル」で会話し、あとから検索できます。案件によっては、特定の人だけが入れる「プライベートチャンネル」も作れます。

- 作り: Laravel 10 / PHP 8.1 以上 / MySQL 8.4。標準の Laravel MVC（Model・Blade・Controller）で、画面の状態は URL で持ちます（SPA ではありません）
- JavaScript は、文字数の表示の補助にだけ使います。Vite・npm は使いません
- 開発は Laravel Sail（Docker）前提です。ホストに PHP は要りません
- クライアントの要求は `docs/spec.md`、設計書は `docs/design/`、画面の見本は `mockup/` にあります。「中身の地図」を見てください

## できること

詳しくは `docs/design/features.md`（機能 F-01〜F-28）にあります。

| 分類 | できること |
|:--|:--|
| アカウント | 新規登録（招待・承認なし）／ログイン（失敗は、メールアドレスとIPの組ごとに1分5回まで）／ログアウト |
| チャンネル | 一覧・作成・編集・削除。公開（ログインした人なら誰でも見られて書ける）とプライベート（作成者と追加された人だけ）。編集と削除は作成者だけ。削除は、チャンネル名を入力して確定する |
| メンバー管理 | プライベートチャンネルの作成者が、メンバーを追加・削除する。追加は、表示名かメールアドレスに完全一致する1人を指定する |
| メッセージ | 投稿（1,000文字まで）・自分のメッセージの編集（「編集済み」が付く）・削除（「このメッセージは削除されました」の枠が残る）。日付ごとの区切り付きで古い順に並び、最新の50件から表示する |
| スレッド | メッセージへの返信（1段まで）。チャンネル画面の右側のパネルで読み書きする。「返信N件」から開く |
| 検索 | メッセージと返信の本文を、部分一致で探す。空白で区切ると AND。自分が見られるチャンネルの内容だけが出る。結果の行を押すと、そのメッセージの位置へ移る |
| 公開API | ログイン不要で、公開チャンネルの一覧と、そのメッセージの一覧を読める（読み取り専用の2本） |

作らないもの（通知・DM・ファイル添付・リアクション・既読管理・管理者機能・パスワード再設定など）は、`docs/design/features.md` の2章にあります。

## 動かす

必要なもの: Git と Docker。

> ⚠️ **先に、80番ポートと3306番ポートを使っている別のアプリを止めてください。** 動かしたままだと、手順3で `Bind for 0.0.0.0:80 failed: port is already allocated` と言われて起動しません。そのアプリのフォルダで `./vendor/bin/sail stop` を実行してから始めます。

**1. clone して、ライブラリを取ってくる**

```bash
git clone https://github.com/futoshi-koda/teamchat-app.git
cd teamchat-app

docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
    laravelsail/php82-composer:latest \
    composer install
```

`vendor/` は Git に入っていないので、ここで作ります。これが終わるまで `./vendor/bin/sail` は使えません。

**2. 環境変数のファイルを作る**

```bash
cp .env.example .env
```

**3. コンテナを起動する**

```bash
./vendor/bin/sail up -d
```

**そのあと30秒ほど待ってください。** コンテナが `Up` になっても、データベースはまだ立ち上がっている途中です。`./vendor/bin/sail ps` で `mysql` が `Up (healthy)` になれば、確実に繋がります。

**4. アプリケーションキーを作る**

```bash
./vendor/bin/sail artisan key:generate
```

**5. テーブルを作って、初期データを入れる**

```bash
./vendor/bin/sail artisan migrate --seed
```

手順3のあと待たずに進むと、ここで `SQLSTATE[HY000] [2002] Connection refused` と出ます。そのときは、少し待って同じコマンドをもう一度打てば通ります。

<http://localhost> を開いてログイン画面が出れば、準備完了です。

**止める・やり直す**

```bash
./vendor/bin/sail stop                           # 止めるだけ（データは残る）
./vendor/bin/sail down -v                        # 止めて、データベースの中身ごと消す（次は手順3から）
./vendor/bin/sail artisan migrate:fresh --seed   # データを初期状態に作り直す（何度でも同じ状態に戻る）
```

## ログインする

初期データに、次の3人が入っています（パスワードは3人とも `password`）。

| 表示名 | メールアドレス |
|:--|:--|
| 佐藤 太郎 | `sato@example.com` |
| 鈴木 花子 | `suzuki@example.com` |
| 高橋 健 | `takahashi@example.com` |

初期データのチャンネルは4つです。

| チャンネル | 種類 | 作成者 | 見られる人 |
|:--|:--|:--|:--|
| 全体連絡 | 公開 | 鈴木 花子 | 全員 |
| 開発 | 公開 | 佐藤 太郎 | 全員 |
| 雑談 | 公開 | 高橋 健 | 全員 |
| 採用プロジェクト | プライベート | 佐藤 太郎 | 佐藤 太郎・鈴木 花子（高橋 健は見られない） |

メッセージの日時は、2026年8月12日〜17日です。返信付き・編集済み・削除済みのメッセージも入っています。新規登録の画面（`/register`）から、自分のアカウントを作ることもできます。

## ひととおり触ってみる

画面の操作は、2つのブラウザ（または通常のウィンドウとシークレットウィンドウ）に分けると、2人ぶんを同時に見られます。

**1. 佐藤 太郎でログインして、チャンネルを見る**
ログインすると、チャンネル一覧（`/channels`）に移ります。4つのチャンネルが並び、「採用プロジェクト」には鍵の印が付いています。左のサイドバーからも移動できます。

**2. 「開発」を開いて、スレッドを読む**
一番下（最新）が見える位置で開きます。次の3つを探してみてください。
- 高橋 健 09:20 のメッセージに付いた「編集済み」
- 高橋 健 10:05 の「このメッセージは削除されました」の枠（返信は3件残っています）
- 鈴木 花子 09:12 のメッセージ（「9月リリースの日程…」）の「返信2件」

「返信N件」を押すと、画面の右側にスレッドのパネルが開きます。パネルの下の欄から、返信を書けます。

**3. メッセージを書く・直す・消す**
下の投稿欄に書いて「送信」を押します（Enter は改行です）。空のまま送る、1,000文字を超えるとエラーになり、入力した本文は残ります。自分のメッセージにマウスを載せると、「編集」「削除」が出ます。編集して保存すると「編集済み」が付きます。削除は、確認で「削除する」を押すと、「このメッセージは削除されました」の枠だけが残ります。他の人のメッセージには、これらは出ません。

**4. 検索する**
上部バーの検索欄に `リリース` と入れます。佐藤 太郎では **3件**（全体連絡・開発・採用プロジェクト）出ます。結果の行を押すと、そのメッセージの位置へ移ります（返信ならスレッドが開きます）。

**5. プライベートチャンネルを作って、メンバーを入れる**
「チャンネルを作る」から、公開範囲を「プライベート」にして作ります。作った人は自動でメンバーになります。チャンネル一覧の「メンバー」から、`takahashi@example.com`（または表示名の `高橋 健`）を追加します。公開範囲は、作ったあとに変えられません。

**6. 高橋 健に切り替えて、見え方の違いを確かめる**
ログアウトして、高橋 健でログインします。
- 「採用プロジェクト」は一覧にもサイドバーにも出ません。`/channels/4` を直接開いても、存在しないURLと同じ404画面になります
- 同じ `リリース` の検索は **2件**です（採用プロジェクトの1件は出ません）
- 手順5で追加されていれば、作ったプライベートチャンネルが見えます。外されると、その時点で見えなくなります

**7. 公開APIを呼ぶ**
次の「公開API」を見てください。ログインしていなくても読めます。

## 公開API

ログイン不要で、読み取りだけの2本です（`GET` 以外は405）。常に JSON で返します。プライベートチャンネルは、名前も含めて一切出ません。1分に60回まで（IPアドレスごと）で、ブラウザからの直接呼び出し（CORS）は許可していません。

| URL | 内容 |
|:--|:--|
| `GET /api/channels` | 公開チャンネルの一覧（`id`・`name`・`description`・`creator_name`・`created_at`） |
| `GET /api/channels/{id}/messages` | 指定した公開チャンネルの、メッセージの一覧。返信と削除されたメッセージは含めない。古い順で1ページ50件。`?page=` でページを指定する（`id`・`body`・`author_name`・`created_at`・`is_edited`・`reply_count`、と `meta`） |

```bash
curl http://localhost/api/channels
curl http://localhost/api/channels/2/messages
curl "http://localhost/api/channels/2/messages?page=2"
curl http://localhost/api/channels/4/messages   # プライベートは、存在しないIDと同じ404
```

日時は `2026-08-17T09:12:00+09:00` の形（日本時間）です。エラーの形（404・405・422・429）は `docs/design/permissions-api.md` の3章にあります。

## テストと整形

どちらも Sail の中で動かします。テストは、開発用とは別の `testing` データベースを使うので、手元のデータには触れません。

```bash
./vendor/bin/sail test                                  # 全テスト
./vendor/bin/sail test --filter=LoginTest               # クラス名・メソッド名で絞る
./vendor/bin/sail test tests/Feature/SearchTest.php     # ファイルを指定する
./vendor/bin/sail test --group=slow                     # 重いテスト（10万件を入れる検索の性能テスト）
./vendor/bin/sail bin pint                              # 整形（laravel/pint）
```

- `slow` のテストは、既定の実行から外してあります。PR を出す前に1回回します
- テストは `tests/Feature/` に、機能ごとのクラスで置いてあります。何を確かめるかは `docs/design/acceptance.md` の「テスト観点」（TP-N-MM）に対応します
- テストの書き方の決まりは `.claude/rules/testing.md` にあります

## 中身の地図

```
teamchat-app/
├── docs/
│   ├── spec.md              クライアントの要求（変えない）
│   ├── acceptance-report.md 全体の受け入れの報告（設計書と実物の突き合わせ）
│   └── design/              設計書（実装の正。決めが変わったらコードより先に直す）
├── mockup/                  画面の見本（静的HTML。index.html から全画面へ）
├── app/
│   ├── Http/Controllers/    画面と公開APIの Controller（Auth/ に登録・ログイン）
│   ├── Http/Requests/       入力チェック（メッセージは日本語）
│   ├── Models/              User・Channel・Message
│   ├── Policies/            作成者専用・本人専用の操作の権限
│   ├── Support/             URL の組み立て・文字の扱い・検索の補助
│   └── Exceptions/Handler.php  例外の返し方（画面は404画面、公開APIは JSON）
├── routes/
│   ├── web.php              画面のルート
│   └── api.php              公開APIの2本
├── resources/views/         Blade（layouts・auth・channels・search・errors）
├── public/css/app.css       CSS（直接読み込む）
├── database/
│   ├── migrations/          users・channels・channel_user・messages
│   ├── seeders/             初期データ（DatabaseSeeder）
│   └── factories/           UserFactory・ChannelFactory・MessageFactory
├── tests/Feature/           機能ごとのテスト
└── CLAUDE.md                AI（Claude Code）向けの作業の決まり
```

設計書は `docs/design/` に7つあります。決めには ID が付いていて、互いに参照し合っています（理由を知りたいときは、ID を grep してたどります）。

| ファイル | 中身 |
|:--|:--|
| `features.md` | 機能 F-xx と、作らないもの |
| `questions.md` | 確認事項 Q-xx・クライアントの回答 R-xx・自分で決めたこと |
| `screens.md` | 画面 SC-xx・画面項目・入力チェックとメッセージ |
| `data.md` | ER図・テーブル定義・CRUD表 |
| `permissions-api.md` | 権限マトリクス・ルーティング一覧・公開API |
| `behavior.md` | 状態遷移・シーケンス図・例外方針 |
| `acceptance.md` | 受け入れ条件とテスト観点 |

最初に読む順番のおすすめは、`mockup/index.html`（画面を見る）→ `docs/spec.md`（何を頼まれたか）→ `docs/design/features.md`（何を作ったか）→ `docs/design/permissions-api.md`（誰が何をできるか）です。
