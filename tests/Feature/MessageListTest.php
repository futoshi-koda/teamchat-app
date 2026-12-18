<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * チャンネル画面のメッセージ一覧（SC-05 / F-15）のテスト。
 * docs/design/acceptance.md AC-4-1、TP-4-01〜05・TP-4-14・TP-4-17・TP-4-19、screens.md SC-05・SD-04・SD-15、permissions-api.md 2-1・PA-03・PA-09。
 */
class MessageListTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->channel = Channel::factory()->create(['name' => '開発']);
    }

    private function open(array $query = [])
    {
        return $this->actingAs($this->user)->get(route('channels.show', ['channel' => $this->channel] + $query));
    }

    private function write(string $body, ?Carbon $at = null, ?User $author = null): Message
    {
        return Message::factory()->create([
            'channel_id' => $this->channel->id,
            'user_id' => ($author ?? $this->user)->id,
            'body' => $body,
            'created_at' => $at ?? now(),
        ]);
    }

    /** TP-4-01: 古い順に並び、日時は日本時間の `2026/08/17 14:32` の形 */
    public function test_古い順に並び_日時は日本時間の形で出る(): void
    {
        $this->write('二番目の本文', Carbon::create(2026, 8, 17, 14, 32));
        $this->write('一番目の本文', Carbon::create(2026, 8, 17, 9, 12));

        $this->open()
            ->assertOk()
            ->assertSeeInOrder(['一番目の本文', '二番目の本文'])
            ->assertSee('2026/08/17 09:12')
            ->assertSee('2026/08/17 14:32');
    }

    /** TP-4-01・TP-4-17: 開くと一番下の位置（#latest）が画面にあり、サイドバーの入口は #latest 付き */
    public function test_一番下の位置の目印があり_サイドバーの入口は_latest付き(): void
    {
        $this->open()
            ->assertSee('id="latest"', false)
            ->assertSee(route('channels.show', $this->channel).'#latest', false);
    }

    /** TP-4-01: 同じ時刻なら、IDの古い順 */
    public function test_同じ時刻はidの古い順(): void
    {
        $at = Carbon::create(2026, 8, 17, 9, 0);
        $this->write('先に書いた', $at);
        $this->write('あとに書いた', $at);

        $this->open()->assertSeeInOrder(['先に書いた', 'あとに書いた']);
    }

    /** TP-4-02: 日付の区切りは日本時間の0時で変わる */
    public function test_日付の区切りは_日本時間の0時で変わる(): void
    {
        $this->write('二十三時五十九分', Carbon::create(2026, 8, 17, 23, 59));
        $this->write('零時ちょうど', Carbon::create(2026, 8, 18, 0, 0));

        $response = $this->open();

        $response->assertSeeInOrder(['2026年8月17日（月）', '二十三時五十九分', '2026年8月18日（火）', '零時ちょうど']);
        $this->assertSame(2, substr_count($response->getContent(), 'class="day-sep"'));
    }

    /** TP-4-02: 同じ日のメッセージは区切りが1つだけ */
    public function test_同じ日なら区切りは1つだけ(): void
    {
        $this->write('朝', Carbon::create(2026, 8, 17, 9, 0));
        $this->write('夜', Carbon::create(2026, 8, 17, 21, 0));

        $this->assertSame(1, substr_count($this->open()->getContent(), 'class="day-sep"'));
    }

    /** TP-4-03: 50件ちょうどでは「さらに古い」が出ず、51件で出る */
    public function test_50件ちょうどでは古いメッセージのリンクが出ず_51件で出る(): void
    {
        foreach (range(1, 50) as $i) {
            $this->write("本文{$i}", Carbon::create(2026, 8, 17, 9, 0)->addMinutes($i));
        }

        $this->open()->assertDontSee('さらに古いメッセージを見る');

        $this->write('本文0', Carbon::create(2026, 8, 17, 8, 0));

        $this->open()->assertSee('さらに古いメッセージを見る')->assertDontSee('本文0<', false);
    }

    /** TP-4-03・TP-4-17: 押すと pages が1つ増え、押す前の先頭だったメッセージの #m{ID} へ。前の50件が上に加わる */
    public function test_さらに古いメッセージを見ると_前の50件が加わり_先頭だったメッセージの位置へ向かう(): void
    {
        $messages = collect(range(1, 120))->map(
            fn ($i) => $this->write("本文{$i}。", Carbon::create(2026, 8, 17, 0, 0)->addMinutes($i))
        );
        $firstShown = $messages[70]; // 最新の50件は 71〜120番目（添字 70〜119）

        $first = $this->open();
        $first->assertSee('本文71。')->assertSee('本文120。')->assertDontSee('本文70。')
            ->assertSee(route('channels.show', ['channel' => $this->channel, 'pages' => 2]).'#m'.$firstShown->id, false);

        $second = $this->open(['pages' => 2]);
        $second->assertSee('本文21。')->assertSee('本文120。')->assertDontSee('本文20。')
            ->assertSee(route('channels.show', ['channel' => $this->channel, 'pages' => 3]).'#m'.$messages[20]->id, false);

        // 3ページ目で120件すべて。これより前はないのでリンクは出ない
        $this->open(['pages' => 3])->assertSee('本文1。')->assertDontSee('さらに古いメッセージを見る');
    }

    /** TP-4-04: 不正な pages・edit・delete はエラーにならず通常の表示 */
    public function test_不正なパラメータはエラーにならず通常の表示になる(): void
    {
        $mine = $this->write('自分の本文');
        $others = $this->write('他人の本文', author: User::factory()->create());
        $deleted = Message::factory()->deleted()->create(['channel_id' => $this->channel->id, 'user_id' => $this->user->id]);

        foreach (['0', '-1', 'abc', '1abc', '1.5', '99999999999999999999', ''] as $bad) {
            $this->open(['pages' => $bad])->assertOk()->assertSee('自分の本文');
        }

        foreach ([['edit', '0'], ['edit', 'abc'], ['edit', '99999'], ['edit', $others->id], ['edit', $deleted->id],
            ['delete', '0'], ['delete', 'abc'], ['delete', '99999'], ['delete', $others->id], ['delete', $deleted->id]] as [$key, $value]) {
            $this->open([$key => $value])->assertOk()
                ->assertSee('自分の本文')
                ->assertDontSee('name="body" id="edit-body', false)
                ->assertDontSee('このメッセージを削除しますか？');
        }
        $this->assertNotNull($mine);
    }

    /** TP-4-04: edit が自分のメッセージなら編集中に、delete なら削除の確認になる。両方なら edit だけ */
    public function test_editとdeleteは自分のメッセージで有効で_両方なら_editだけ(): void
    {
        $mine = $this->write('自分の本文');

        $this->open(['edit' => $mine->id])->assertSee('id="edit-body-'.$mine->id.'"', false)->assertDontSee('このメッセージを削除しますか？');
        $this->open(['delete' => $mine->id])->assertSee('このメッセージを削除しますか？ 元に戻せません。')->assertDontSee('id="edit-body-', false);
        $this->open(['edit' => $mine->id, 'delete' => $mine->id])->assertSee('id="edit-body-'.$mine->id.'"', false)->assertDontSee('このメッセージを削除しますか？');
    }

    /** TP-4-04: 画面に出ていない（古いページにある）メッセージの edit は無視される */
    public function test_画面に出ていないメッセージのeditは無視される(): void
    {
        $old = $this->write('とても古い本文', Carbon::create(2026, 1, 1));
        foreach (range(1, 50) as $i) {
            $this->write("新しい{$i}", Carbon::create(2026, 8, 17, 9, 0)->addMinutes($i));
        }

        $this->open(['edit' => $old->id])->assertOk()->assertDontSee('id="edit-body-', false);
    }

    /** TP-4-05: プレーンテキスト。記号は文字のまま、改行はそのまま（CSS の pre-line）で出る */
    public function test_本文は文字のまま出る(): void
    {
        $this->write("1行目 <b>太字</b> & <script>alert(1)</script>\n2行目");

        $response = $this->open();

        $response->assertSee('&lt;b&gt;太字&lt;/b&gt; &amp; &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee("\n2行目", false);
    }

    /** TP-4-01: 本文の前後に余計な空白を出さない（pre-line で行が増えないように） */
    public function test_本文のまわりに余計な空白を出さない(): void
    {
        $this->write('ぴったり');

        $this->open()->assertSee('<div class="msg__body">ぴったり</div>', false);
    }

    /** TP-4-09: 編集済みの印が本文の末尾に出る。編集していなければ出ない */
    public function test_編集済みの印は編集したものだけに出る(): void
    {
        $this->write('そのまま');
        $this->write('直した');
        Message::where('body', '直した')->update(['is_edited' => true]);

        $response = $this->open();

        $this->assertSame(1, substr_count($response->getContent(), 'class="msg__edited"'));
        $response->assertSee('直した<span class="msg__edited">編集済み</span>', false);
    }

    /** TP-4-14: 削除済みの枠に、投稿者名・日時・返信件数（削除された返信も数える）が残り、本文は出ない */
    public function test_削除済みの枠に_投稿者名と日時と返信件数が残る(): void
    {
        $author = User::factory()->create(['name' => '高橋 健']);
        $deleted = Message::factory()->deleted()->create([
            'channel_id' => $this->channel->id,
            'user_id' => $author->id,
            'created_at' => Carbon::create(2026, 8, 17, 10, 5),
        ]);
        Message::factory()->replyTo($deleted)->create(['body' => '生きている返信']);
        Message::factory()->replyTo($deleted)->deleted()->create();

        $this->open()
            ->assertSee('このメッセージは削除されました')
            ->assertSee('高橋 健')
            ->assertSee('2026/08/17 10:05')
            ->assertSee('返信2件')
            ->assertDontSee('生きている返信');
    }

    /** TP-4-14: 返信が0件なら「返信N件」は出ない。返信の行はチャンネルの一覧に並ばない */
    public function test_返信がなければ件数は出ず_返信の行は並ばない(): void
    {
        $parent = $this->write('元');
        $this->open()->assertDontSee('返信0件')->assertDontSee('thread-link', false);

        Message::factory()->replyTo($parent)->create(['body' => 'スレッドの中身']);

        $this->open()->assertSee('返信1件')->assertDontSee('スレッドの中身');
    }

    /** SD-27・TP-5-13: 「返信N件」はスレッドを開くリンク（thread と #m{ID}）。ホバーの「返信」も同じ行き先 */
    public function test_返信_n件は_スレッドを開くリンクで_ホバーの返信も同じ行き先(): void
    {
        $parent = $this->write('元');
        Message::factory()->replyTo($parent)->create();
        $url = e(route('channels.show', ['channel' => $this->channel, 'thread' => $parent->id]).'#m'.$parent->id);

        $this->open()
            ->assertSee('<a class="thread-link" href="'.$url.'">', false)
            ->assertSee('title="返信" aria-label="返信" href="'.$url.'"', false);
    }

    /** TP-4-19: アバターの文字は先頭2文字、地色は id を4で割った余り（同じ人はどの行でも同じ） */
    public function test_アバターは先頭2文字で_地色はidを4で割った余りで決まる(): void
    {
        $users = collect([1, 2, 3, 4, 5])->map(
            fn ($id) => User::factory()->create(['id' => $id + 100, 'name' => "利用者{$id}です"])
        );
        // id 101〜105 → 余り 1,2,3,0,1
        foreach ($users as $user) {
            $this->write("{$user->name}の本文", author: $user);
        }
        $this->write('もう一度', author: $users[1]);

        $response = $this->open();

        $response->assertSee('<span class="avatar ">利用</span>', false)
            ->assertSee('<span class="avatar avatar--b">利用</span>', false)
            ->assertSee('<span class="avatar avatar--c">利用</span>', false)
            ->assertSee('<span class="avatar avatar--d">利用</span>', false);
        // id 102（余り2）は2回出て、どちらも avatar--b
        $this->assertSame(2, substr_count($response->getContent(), '<span class="avatar avatar--b">'));
    }

    /** TP-4-17: ホバーの「編集」「削除」の入口は、対象の #m{ID} が付き、pages を保つ */
    public function test_ホバーの編集と削除の入口は_位置と画面の状態を保つ(): void
    {
        foreach (range(1, 51) as $i) {
            $last = $this->write("本文{$i}。", Carbon::create(2026, 8, 17, 9, 0)->addMinutes($i));
        }

        $this->open(['pages' => 2])
            ->assertSee(e(route('channels.show', ['channel' => $this->channel, 'pages' => 2, 'edit' => $last->id]).'#m'.$last->id), false)
            ->assertSee(e(route('channels.show', ['channel' => $this->channel, 'pages' => 2, 'delete' => $last->id]).'#m'.$last->id), false);
    }

    /** TP-4-10: ホバーの「編集」「削除」は自分のメッセージだけに出る（削除済みには出ない）。「返信」は削除済みを含む全行に出る（SD-09） */
    public function test_ホバーの操作は自分の削除されていないメッセージだけに出る(): void
    {
        $this->write('他人の', author: User::factory()->create());
        $this->open()->assertDontSee('title="編集"', false)->assertDontSee('title="削除"', false);

        $this->write('自分の');
        Message::factory()->deleted()->create(['channel_id' => $this->channel->id, 'user_id' => $this->user->id]);

        $content = $this->open()->getContent();
        $this->assertSame(1, substr_count($content, 'title="編集"'));
        $this->assertSame(1, substr_count($content, 'title="削除"'));
        $this->assertSame(3, substr_count($content, 'title="返信"'));
    }

    /** F-15・TP-3 の先取り: 見られないプライベートの一覧は 404（本文は出ない） */
    public function test_見られないプライベートのメッセージは出ない(): void
    {
        $private = Channel::factory()->private()->create();
        Message::factory()->create(['channel_id' => $private->id, 'body' => '秘密の本文']);

        $this->actingAs($this->user)->get(route('channels.show', $private))->assertNotFound()->assertDontSee('秘密の本文');
    }

    /** 今までどおり: 他のチャンネルのメッセージは混ざらない */
    public function test_ほかのチャンネルのメッセージは混ざらない(): void
    {
        $other = Channel::factory()->create();
        Message::factory()->create(['channel_id' => $other->id, 'body' => 'よそのチャンネル']);
        $this->write('このチャンネル');

        $this->open()->assertSee('このチャンネル')->assertDontSee('よそのチャンネル');
    }
}
