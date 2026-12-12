<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 初期データ（docs/spec.md 5-4、docs/design/data.md DD-11、questions.md Q-42）。
 *
 * 値は直書きで固定する（乱数・Factory に頼らない）。`migrate:fresh --seed` で、何度でも同じ状態に戻る。
 * 日時はモックのまま（日本時間）。ID は、ユーザー 佐藤＝1・鈴木＝2・高橋＝3、
 * チャンネル 全体連絡＝1・開発＝2・雑談＝3・採用プロジェクト＝4。
 */
class DatabaseSeeder extends Seeder
{
    private const SATO = 1;

    private const SUZUKI = 2;

    private const TAKAHASHI = 3;

    public function run(): void
    {
        $this->seedUsers();
        $this->seedChannels();
        $this->seedGeneral();
        $this->seedDevelopment();
        $this->seedChat();
        $this->seedRecruiting();
    }

    private function seedUsers(): void
    {
        // パスワードは、シーダーの中でハッシュにする
        $password = Hash::make('password');
        $at = '2026-08-12 08:50:00';

        DB::table('users')->insert([
            ['id' => self::SATO, 'name' => '佐藤 太郎', 'email' => 'sato@example.com', 'password' => $password, 'created_at' => $at, 'updated_at' => $at],
            ['id' => self::SUZUKI, 'name' => '鈴木 花子', 'email' => 'suzuki@example.com', 'password' => $password, 'created_at' => $at, 'updated_at' => $at],
            ['id' => self::TAKAHASHI, 'name' => '高橋 健', 'email' => 'takahashi@example.com', 'password' => $password, 'created_at' => $at, 'updated_at' => $at],
        ]);
    }

    private function seedChannels(): void
    {
        $channels = [
            [1, '全体連絡', '全員に共有したいこと', 'public', self::SUZUKI, '2026-08-12 09:00:00'],
            [2, '開発', '開発に関する相談と報告', 'public', self::SATO, '2026-08-12 09:05:00'],
            [3, '雑談', 'なんでもどうぞ', 'public', self::TAKAHASHI, '2026-08-12 09:10:00'],
            [4, '採用プロジェクト', '採用まわりの進行', 'private', self::SATO, '2026-08-12 09:15:00'],
        ];

        foreach ($channels as [$id, $name, $description, $visibility, $createdBy, $at]) {
            DB::table('channels')->insert([
                'id' => $id,
                'name' => $name,
                'description' => $description,
                'visibility' => $visibility,
                'created_by' => $createdBy,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }

        // メンバーの行は、プライベートの採用プロジェクトだけ（DD-03）
        DB::table('channel_user')->insert([
            ['channel_id' => 4, 'user_id' => self::SATO],
            ['channel_id' => 4, 'user_id' => self::SUZUKI],
        ]);
    }

    /** 全体連絡（公開）: メッセージ10件・返信1件（返信は別に数える） */
    private function seedGeneral(): void
    {
        $this->post(1, self::SUZUKI, '2026-08-12 09:30:00', '全体連絡のチャンネルを作りました。会社全体に関わるお知らせは、ここに書いてください。');
        $this->post(1, self::SATO, '2026-08-12 09:41:00', '了解です。開発のほうは別のチャンネルで進めます。');
        $calendar = $this->post(1, self::TAKAHASHI, '2026-08-12 10:15:00', '共有カレンダーの使い方が変わると聞きましたが、案内はありますか。');
        $this->post(1, self::SUZUKI, '2026-08-12 10:22:00', '来週の月曜に、画面つきの手順書を出します。それまでは今までどおりで大丈夫です。', parent: $calendar);
        $this->post(1, self::SATO, '2026-08-13 09:05:00', '今週の金曜は、会議室の予約が混み合いそうです。早めに押さえておいてください。');
        $this->post(1, self::SUZUKI, '2026-08-13 14:10:00', '共有フォルダの整理を進めています。使っていない古いフォルダは、今週中に別の場所へ移します。');
        $this->post(1, self::TAKAHASHI, '2026-08-13 14:30:00', '移す前に一覧をもらえますか。確認したいフォルダがあります。');
        $this->post(1, self::SUZUKI, '2026-08-14 10:00:00', '一覧を共有しました。残したいものがあれば、今日中に教えてください。');
        $this->post(1, self::TAKAHASHI, '2026-08-14 11:30:00', 'ありがとうございます。確認して、明日までに返事します。');
        // 検索「リリース」の見本（モックの3件のうちの1件）
        $this->post(1, self::SATO, '2026-08-14 17:05:00', '9月リリースの社内向け案内文を、来週あたまに共有します。');
        $this->post(1, self::SUZUKI, '2026-08-14 17:20:00', 'ありがとうございます。楽しみにしています。');
    }

    /** 開発（公開）: モックの8件に2件足した10件。返信付き2件（返信2件・返信3件）、編集済み1件、削除済み1件 */
    private function seedDevelopment(): void
    {
        $this->post(2, self::SATO, '2026-08-14 16:30:00', '週明けにテスト環境のデータを入れ替えます。作業中は一時的に画面が開けなくなります。');
        $this->post(2, self::TAKAHASHI, '2026-08-14 16:45:00', '了解です。月曜の午前は避けて作業します。');

        // 検索「リリース」の見本（モックの3件のうちの1件）。返信2件
        $schedule = $this->post(2, self::SUZUKI, '2026-08-17 09:12:00', 'おはようございます。9月リリースの日程を今週中に確定させたいです。金曜の夕方までに、残っているタスクを各自共有してもらえますか。');
        $this->post(2, self::SATO, '2026-08-17 09:25:00', '承知しました。金曜の夕方までに、私の分を共有します。', parent: $schedule);
        $this->post(2, self::TAKAHASHI, '2026-08-17 09:40:00', '私も金曜までにまとめます。', parent: $schedule);

        // 編集済み
        $this->post(2, self::TAKAHASHI, '2026-08-17 09:20:00', '承知しました。検索まわりの実装は木曜に終わる見込みです。', edited: true);
        $this->post(2, self::SATO, '2026-08-17 09:31:00', 'ありがとうございます。私はチャンネル管理画面のレビューを今日中に返します。');

        // 削除済み（本文は NULL、返信3件は残る）
        $deleted = $this->post(2, self::TAKAHASHI, '2026-08-17 10:05:00', null, deleted: true);
        $this->post(2, self::SATO, '2026-08-17 10:12:00', 'こちらの環境でも同じ症状が出ました。ログインだけ失敗して、他の画面は問題ありません。', parent: $deleted);
        $this->post(2, self::SUZUKI, '2026-08-17 10:48:00', '原因が分かりました。ステージングの設定ファイルの参照先が古いままでした。更新しておきます。', parent: $deleted);
        $this->post(2, self::TAKAHASHI, '2026-08-17 11:02:00', '更新を確認しました。ログインできています。ありがとうございます。', parent: $deleted);

        $this->post(2, self::SUZUKI, '2026-08-17 10:48:00', 'ステージング環境でログインに失敗する件、原因が分かりました。設定ファイルの参照先が古いままでした。夕方までに直します。');
        $this->post(2, self::SATO, '2026-08-17 11:15:00', '助かりました。手順書のほうも合わせて直しておきます。');
        $this->post(2, self::TAKAHASHI, '2026-08-17 13:40:00', '見積もりの件、来週の打ち合わせまでに数字を揃えておきます。必要な資料があれば教えてください。');
        $this->post(2, self::SATO, '2026-08-17 14:32:00', 'ありがとうございます。前回と同じ様式で大丈夫です。こちらでも先週分の実績をまとめておきます。');
    }

    /** 雑談（公開）: 10件 */
    private function seedChat(): void
    {
        $this->post(3, self::TAKAHASHI, '2026-08-12 12:10:00', 'お昼、近くの定食屋に行ってきました。日替わりが思ったより量が多くて驚きました。');
        $this->post(3, self::SUZUKI, '2026-08-12 12:25:00', 'あのお店、ご飯が大盛りになるんですよね。午後は眠くなります。');
        $this->post(3, self::SATO, '2026-08-12 12:40:00', 'わかります。私は食べたあとに散歩して、眠気を飛ばしています。');
        $this->post(3, self::TAKAHASHI, '2026-08-13 18:30:00', '今日は早めに上がれたので、帰りに本屋へ寄りました。技術書の棚が広くなっていました。');
        $this->post(3, self::SATO, '2026-08-13 18:42:00', 'いい本があったら教えてください。');
        $this->post(3, self::SUZUKI, '2026-08-14 09:15:00', 'おはようございます。昨日の夜は雨がすごかったですね。みなさん無事に帰れましたか。');
        $this->post(3, self::TAKAHASHI, '2026-08-14 09:28:00', '傘が役に立たないくらいでした。駅から走りました。');
        $this->post(3, self::SATO, '2026-08-17 12:05:00', '来週のお昼、みんなでカレーを食べに行きませんか。');
        $this->post(3, self::SUZUKI, '2026-08-17 12:12:00', 'いいですね。辛さは控えめだと嬉しいです。');
        $this->post(3, self::TAKAHASHI, '2026-08-17 12:20:00', 'では木曜に行きましょう。お店は私が探しておきます。');
    }

    /** 採用プロジェクト（プライベート）: 4件 */
    private function seedRecruiting(): void
    {
        $this->post(4, self::SATO, '2026-08-12 11:05:00', '採用プロジェクトのチャンネルを作りました。候補者の情報はこのチャンネルの中だけで扱います。');
        // 検索「リリース」の見本（モックの3件のうちの1件）。メンバーでない人の検索結果には出ない
        $this->post(4, self::SUZUKI, '2026-08-12 11:20:00', '面談の日程調整、リリース週は避けてもらえると助かります。');
        $this->post(4, self::SATO, '2026-08-12 11:32:00', 'わかりました。9月の第2週以降で候補日を出します。');
        $this->post(4, self::SUZUKI, '2026-08-14 15:40:00', '面談の質問項目の案を作りました。明日までに見てもらえますか。');
    }

    /**
     * メッセージ（返信）を1件入れて、IDを返す。
     *
     * 削除済みは、body = NULL と deleted_at を同時に入れる（CHECK 制約。data.md 2-4）。
     */
    private function post(
        int $channelId,
        int $userId,
        string $at,
        ?string $body,
        ?int $parent = null,
        bool $edited = false,
        bool $deleted = false,
    ): int {
        return DB::table('messages')->insertGetId([
            'channel_id' => $channelId,
            'parent_id' => $parent,
            'user_id' => $userId,
            'body' => $deleted ? null : $body,
            'is_edited' => $edited,
            'created_at' => $at,
            'deleted_at' => $deleted ? $at : null,
        ]);
    }
}
