<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * 初期データ（シーダー）のテスト。
 * docs/design/acceptance.md TP-1-18・TP-1-19、data.md DD-11、questions.md Q-42、spec.md 5-4。
 */
class SeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    /** TP-1-18: ID と、仕様 5-4 のアカウント */
    public function test_アカウント3つが_i_dと内容のとおりに入る(): void
    {
        $users = User::orderBy('id')->get();

        $this->assertSame(
            [
                [1, '佐藤 太郎', 'sato@example.com'],
                [2, '鈴木 花子', 'suzuki@example.com'],
                [3, '高橋 健', 'takahashi@example.com'],
            ],
            $users->map(fn (User $u) => [$u->id, $u->name, $u->email])->all(),
        );

        foreach ($users as $user) {
            $this->assertTrue(Hash::check('password', $user->password));
        }
    }

    public function test_初期のアカウントでログインできる(): void
    {
        $this->from(route('login'))
            ->post(route('login'), ['email' => 'takahashi@example.com', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));

        $this->assertAuthenticatedAs(User::find(3));
    }

    /** TP-1-18 */
    public function test_チャンネル4つが_i_dと種類と作成者のとおりに入る(): void
    {
        $channels = Channel::orderBy('id')->get();

        $this->assertSame(
            [
                [1, '全体連絡', 'public', 2, '全員に共有したいこと'],
                [2, '開発', 'public', 1, '開発に関する相談と報告'],
                [3, '雑談', 'public', 3, 'なんでもどうぞ'],
                [4, '採用プロジェクト', 'private', 1, '採用まわりの進行'],
            ],
            $channels->map(fn (Channel $c) => [$c->id, $c->name, $c->visibility, $c->created_by, $c->description])->all(),
        );
    }

    /** TP-1-18・DD-03: メンバーの行は、採用プロジェクトの佐藤 太郎・鈴木 花子だけ */
    public function test_メンバーの行は_採用プロジェクトの2人だけ(): void
    {
        $this->assertSame(
            [['channel_id' => 4, 'user_id' => 1], ['channel_id' => 4, 'user_id' => 2]],
            DB::table('channel_user')->orderBy('user_id')->get()->map(fn ($r) => (array) $r)->all(),
        );
    }

    /** TP-1-18: 日時はモックのまま */
    public function test_モックの日時のメッセージが入っている(): void
    {
        $at = fn (int $channelId, string $bodyStart) => Message::where('channel_id', $channelId)
            ->where('body', 'like', $bodyStart.'%')->firstOrFail()->created_at->format('Y/m/d H:i');

        $this->assertSame('2026/08/17 09:12', $at(2, 'おはようございます。9月リリース'));
        $this->assertSame('2026/08/17 09:20', $at(2, '承知しました。検索まわり'));
        $this->assertSame('2026/08/17 14:32', $at(2, 'ありがとうございます。前回と同じ様式'));
        $this->assertSame('2026/08/14 17:05', $at(1, '9月リリースの社内向け'));
        $this->assertSame('2026/08/12 11:20', $at(4, '面談の日程調整'));
    }

    /** TP-1-19: 「リリース」を含むのはモックの3件だけ、「議事録」は0件 */
    public function test_リリースを含むのはモックの3件だけで_議事録は0件(): void
    {
        $hits = Message::where('body', 'like', '%リリース%')->orderBy('created_at')->get();

        $this->assertSame(
            [[4, '2026/08/12 11:20'], [1, '2026/08/14 17:05'], [2, '2026/08/17 09:12']],
            $hits->map(fn (Message $m) => [$m->channel_id, $m->created_at->format('Y/m/d H:i')])->all(),
        );

        $this->assertSame(0, Message::where('body', 'like', '%議事録%')->count());
    }

    /** TP-1-19: 返信付きが2件以上で、うち1件は返信3件以上 */
    public function test_返信付きが2件以上で_うち1件は返信3件以上(): void
    {
        $replyCounts = Message::withTrashed()->whereNull('parent_id')->withCount(['replies' => fn ($q) => $q->withTrashed()])
            ->get()->pluck('replies_count')->filter(fn ($n) => $n > 0);

        $this->assertGreaterThanOrEqual(2, $replyCounts->count());
        $this->assertGreaterThanOrEqual(1, $replyCounts->filter(fn ($n) => $n >= 3)->count());
    }

    /** TP-1-19 */
    public function test_編集済みが1件以上ある(): void
    {
        $this->assertGreaterThanOrEqual(1, Message::where('is_edited', true)->count());
    }

    /** TP-1-19・DD-01: 削除済みは本文 NULL（CHECK 制約のため、本文のある削除済みは入らない） */
    public function test_削除済みが1件以上あり_本文は_nul_lで_返信は残っている(): void
    {
        $deleted = Message::onlyTrashed()->get();

        $this->assertGreaterThanOrEqual(1, $deleted->count());
        foreach ($deleted as $message) {
            $this->assertNull($message->body);
        }

        // モックの見本: 開発の高橋 健 10:05。返信3件は本文つきで残る
        $mock = $deleted->firstWhere('channel_id', 2);
        $this->assertSame('2026/08/17 10:05', $mock->created_at->format('Y/m/d H:i'));
        $this->assertSame(3, Message::where('parent_id', $mock->id)->count());
    }

    /** TP-1-19: 公開の3チャンネルは各10件前後（返信は別に数える）。プライベートにも数件 */
    public function test_公開の3チャンネルは各10件前後で_プライベートにも数件ある(): void
    {
        foreach ([1, 2, 3] as $channelId) {
            $count = Message::withTrashed()->where('channel_id', $channelId)->whereNull('parent_id')->count();
            $this->assertGreaterThanOrEqual(9, $count, "チャンネル{$channelId}");
            $this->assertLessThanOrEqual(11, $count, "チャンネル{$channelId}");
        }

        $private = Message::where('channel_id', 4)->count();
        $this->assertGreaterThanOrEqual(3, $private);
        $this->assertLessThanOrEqual(6, $private);
    }

    /** TP-1-19・仕様 5-4: 書いた人と日時がばらけている */
    public function test_書いた人が3人にばらけている(): void
    {
        foreach ([1, 2, 3] as $channelId) {
            $this->assertSame(
                3,
                Message::where('channel_id', $channelId)->distinct()->count('user_id'),
                "チャンネル{$channelId}",
            );
        }
    }

    /** 返信は元メッセージと同じチャンネル、1段まで（R-08・data.md 2-5） */
    public function test_返信は元メッセージと同じチャンネルで_1段までになっている(): void
    {
        $replies = Message::withTrashed()->whereNotNull('parent_id')->with(['parent' => fn ($q) => $q->withTrashed()])->get();

        $this->assertGreaterThan(0, $replies->count());
        foreach ($replies as $reply) {
            $this->assertSame($reply->parent->channel_id, $reply->channel_id);
            $this->assertNull($reply->parent->parent_id);
        }
    }

    /** DD-11: 実在の連絡先を入れない（example.com だけ） */
    public function test_メールアドレスはexample_comだけ(): void
    {
        foreach (User::pluck('email') as $email) {
            $this->assertStringEndsWith('@example.com', $email);
        }
    }
}
