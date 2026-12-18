<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * スレッドのパネル（SC-06 / F-20・F-21）と、「返信N件」「返信」の入口のテスト。
 * docs/design/acceptance.md AC-5-1〜5-4、TP-5-03・05〜09・12・13、screens.md SC-05 No.14・15、SC-06、SD-09・SD-10・SD-22、
 * permissions-api.md 2-1（thread・位置の規則）・PA-03・PA-09、questions.md R-06・Q-29。
 */
class ThreadPanelTest extends TestCase
{
    use RefreshDatabase;

    private const PANEL = '<aside class="thread">';

    private User $user;

    private Channel $channel;

    private Message $parent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->channel = Channel::factory()->create(['name' => '開発']);
        $this->parent = $this->write('元のメッセージ');
    }

    private function write(string $body, ?User $author = null, ?Carbon $at = null): Message
    {
        return Message::factory()->create([
            'channel_id' => $this->channel->id,
            'user_id' => ($author ?? User::factory()->create())->id,
            'body' => $body,
            'created_at' => $at ?? now(),
        ]);
    }

    private function replyTo(Message $parent, string $body, ?User $author = null, ?Carbon $at = null): Message
    {
        return Message::factory()->replyTo($parent)->create([
            'user_id' => ($author ?? User::factory()->create())->id,
            'body' => $body,
            'created_at' => $at ?? now(),
        ]);
    }

    private function open(array $query = [], ?Channel $channel = null)
    {
        return $this->actingAs($this->user)->get(route('channels.show', ['channel' => $channel ?? $this->channel] + $query));
    }

    private function openThread(?Message $parent = null, array $query = [])
    {
        return $this->open(['thread' => ($parent ?? $this->parent)->id] + $query);
    }

    /** AC-5-1・SD-10: スレッドを開くと、見出し・元メッセージ・「返信N件」・返信の一覧・返信欄が出る。返信は古いものが上 */
    public function test_パネルに元メッセージと返信件数と返信と返信欄が出る(): void
    {
        $this->replyTo($this->parent, 'あとの返信', at: Carbon::create(2026, 8, 17, 11, 0));
        $this->replyTo($this->parent, '先の返信', at: Carbon::create(2026, 8, 17, 10, 0));

        $this->openThread()
            ->assertOk()
            ->assertSee(self::PANEL, false)
            ->assertSee('スレッド')
            ->assertSee('<div class="thread__count">返信2件</div>', false)
            ->assertSee('placeholder="返信を送る"', false)
            ->assertSeeInOrder(['元のメッセージ', '返信2件', '先の返信', 'あとの返信']);
    }

    /** SC-06: スレッドを開いていないときは、パネルも返信欄も出ない */
    public function test_スレッドを開かなければパネルは出ない(): void
    {
        $this->replyTo($this->parent, '返信');

        $this->open()->assertDontSee(self::PANEL, false)->assertDontSee('返信を送る');
    }

    /** SD-10: 元メッセージは、ホバー操作も「返信N件」のリンクも出さず、一覧の行と id が重ならない */
    public function test_パネルの元メッセージにはホバー操作もリンクも出ず_idも重ならない(): void
    {
        $this->parent->update(['user_id' => $this->user->id]);
        $this->replyTo($this->parent, '返信');

        $content = $this->openThread()->getContent();

        $this->assertSame(1, substr_count($content, 'id="m'.$this->parent->id.'"'));
        // 一覧の行にだけ「返信」「編集」「削除」と「返信1件」のリンクがある
        $this->assertSame(1, substr_count($content, 'title="返信"'));
        $this->assertSame(1, substr_count($content, 'title="編集"'));
        $this->assertSame(1, substr_count($content, 'class="thread-link"'));
    }

    /** AC-5-2・TP-5-03: パネルの返信には「返信」が出ず、自分の返信にだけ「編集」「削除」が出る */
    public function test_パネルの返信に返信ボタンはなく_自分の返信にだけ編集と削除が出る(): void
    {
        $this->replyTo($this->parent, '自分の返信', $this->user);
        $this->replyTo($this->parent, '他人の返信');

        $panel = $this->panelHtml($this->openThread()->getContent());

        $this->assertStringNotContainsString('title="返信"', $panel);
        $this->assertSame(1, substr_count($panel, 'title="編集"'));
        $this->assertSame(1, substr_count($panel, 'title="削除"'));
        // パネルの中は、元メッセージ1件＋返信2件
        $this->assertSame(3, substr_count($panel, 'class="msg__time"'));
    }

    /** TP-5-05・Q-29: 削除した返信は枠で残り、一覧の「返信N件」にも、パネルの件数にも数える */
    public function test_削除した返信は枠で残り_件数に数える(): void
    {
        $this->replyTo($this->parent, '生きている返信');
        Message::factory()->replyTo($this->parent)->deleted()->create();

        $this->open()->assertSee('返信2件');
        $this->openThread()
            ->assertSee('<div class="thread__count">返信2件</div>', false)
            ->assertSee('生きている返信')
            ->assertSee('このメッセージは削除されました');
    }

    /** TP-5-07・SD-10: 返信が0件のとき、パネルは「返信0件」。チャンネル本体には「返信N件」のリンクが出ない */
    public function test_返信0件なら_パネルは返信0件で_本体にはリンクが出ない(): void
    {
        $this->open()->assertDontSee('thread-link', false)->assertDontSee('返信0件');

        $this->openThread()->assertSee('<div class="thread__count">返信0件</div>', false)->assertSee('placeholder="返信を送る"', false);
    }

    /** AC-5-3・TP-5-06: 削除済みの元メッセージ（返信3件）のスレッドは、枠・返信の本文・返信欄が出る。「返信」ボタンも一覧に出る（SD-09） */
    public function test_削除済みの元メッセージでもスレッドが開き_返信が読めて返信欄が出る(): void
    {
        $deleted = Message::factory()->deleted()->create(['channel_id' => $this->channel->id]);
        foreach (['一つ目', '二つ目', '三つ目'] as $body) {
            $this->replyTo($deleted, $body.'の返信');
        }

        $response = $this->openThread($deleted)
            ->assertSee(self::PANEL, false)
            ->assertSee('返信3件')
            ->assertSeeInOrder(['このメッセージは削除されました', '返信3件', '一つ目の返信', '二つ目の返信', '三つ目の返信'])
            ->assertSee('placeholder="返信を送る"', false);

        // 一覧の削除済みの行にも「返信N件」のリンクと、ホバーの「返信」がある
        $url = e(route('channels.show', ['channel' => $this->channel, 'thread' => $deleted->id]).'#m'.$deleted->id);
        $response->assertSee('<a class="thread-link" href="'.$url.'">', false)
            ->assertSee('title="返信" aria-label="返信" href="'.$url.'"', false);
    }

    /** TP-5-08・PA-03: thread が不正なら、エラーにせずパネルなしで出す */
    public function test_不正なthreadはパネルなしで出る(): void
    {
        $reply = $this->replyTo($this->parent, '返信');
        $other = Message::factory()->create(['channel_id' => Channel::factory()->create()->id]);

        foreach ([99999, $reply->id, $other->id, 'abc', '0', '-1', '1.5', ''] as $value) {
            $this->open(['thread' => $value])->assertOk()->assertDontSee(self::PANEL, false);
        }
        $this->open(['thread' => [1, 2]])->assertOk()->assertDontSee(self::PANEL, false);
    }

    /** TP-5-09: 見られないプライベートチャンネルのスレッドのURLは404。メンバーなら開く */
    public function test_見られないチャンネルのスレッドは404(): void
    {
        $private = Channel::factory()->private()->create();
        $secret = Message::factory()->create(['channel_id' => $private->id, 'body' => '秘密']);

        $this->open(['thread' => $secret->id], $private)->assertNotFound()->assertDontSee('秘密');

        $private->members()->attach($this->user->id);
        $this->open(['thread' => $secret->id], $private)->assertOk()->assertSee(self::PANEL, false);
    }

    /** TP-5-12・SD-22: 返信は全件が並ぶ（ページ分けしない）。100件でも、すべて出る */
    public function test_返信は100件でも全件が並ぶ(): void
    {
        $author = User::factory()->create();
        $base = Carbon::create(2026, 8, 17, 9, 0);
        foreach (range(1, 100) as $i) {
            $this->replyTo($this->parent, "返信その{$i}です", $author, $base->copy()->addMinutes($i));
        }

        $response = $this->openThread()->assertSee('<div class="thread__count">返信100件</div>', false);
        foreach ([1, 50, 51, 100] as $i) {
            $response->assertSee("返信その{$i}です");
        }
        // パネルの中の本文は、元メッセージ1件＋返信100件
        $this->assertSame(101, substr_count($this->panelHtml($response->getContent()), 'class="msg__body"'));
    }

    /** permissions-api.md 2-1: thread は、pages の範囲の外にある元メッセージでも開く */
    public function test_pagesの範囲の外の元メッセージでもスレッドが開く(): void
    {
        $this->replyTo($this->parent, '古いスレッドの返信');
        foreach (range(1, 51) as $i) {
            $this->write("新しい本文{$i}。", at: now()->addMinutes($i));
        }

        $this->open()->assertDontSee('id="m'.$this->parent->id.'"', false);
        $response = $this->openThread()->assertSee(self::PANEL, false)->assertSee('古いスレッドの返信');

        // 一覧に元メッセージがないので、閉じる・返信の戻り先の #m{ID} の行き先として、パネルの元メッセージに id を付ける
        $this->assertSame(1, substr_count($response->getContent(), 'id="m'.$this->parent->id.'"'));
    }

    /** TP-5-13: 「返信N件」・ホバーの「返信」は thread と #m{ID}。pages を保つ。閉じるは thread を外して #m{元ID} */
    public function test_入口と閉じるの戻り先は_threadと位置_閉じるはthreadを外す(): void
    {
        $this->replyTo($this->parent, '返信');
        // 元メッセージが2ページ目に入るよう、新しい51件を足す（最新50件の外に元がある）
        foreach (range(1, 49) as $i) {
            $this->write("新しい本文{$i}。", at: now()->addMinutes($i));
        }

        $open = e(route('channels.show', ['channel' => $this->channel, 'pages' => 2, 'thread' => $this->parent->id]).'#m'.$this->parent->id);
        $this->open(['pages' => 2])
            ->assertSee('<a class="thread-link" href="'.$open.'">', false)
            ->assertSee('title="返信" aria-label="返信" href="'.$open.'"', false);

        $close = e(route('channels.show', ['channel' => $this->channel, 'pages' => 2]).'#m'.$this->parent->id);
        $this->openThread(null, ['pages' => 2])
            ->assertSee('title="閉じる" aria-label="閉じる" href="'.$close.'"', false);

        $this->openThread()
            ->assertSee('title="閉じる" aria-label="閉じる" href="'.e(route('channels.show', $this->channel).'#m'.$this->parent->id).'"', false);
    }

    /** TP-5-13: パネルの返信欄は、pages を隠し項目で渡す（pages が 2 以上のときだけ） */
    public function test_返信欄はpagesを隠し項目で渡す(): void
    {
        $this->openThread()->assertDontSee('name="pages"', false);
        $this->openThread(null, ['pages' => 2])->assertSee('<input type="hidden" name="pages" value="2">', false);
    }

    /** TP-5-13: パネルの返信の「編集」「削除」は、thread を保ち、#m{元ID} へ戻る位置になる。編集中・削除の確認も出る */
    public function test_パネルの返信の編集中と削除の確認が出て_threadを保つ(): void
    {
        $mine = $this->replyTo($this->parent, '直したい返信', $this->user);
        $url = fn (string $key) => e(route('channels.show', ['channel' => $this->channel, 'thread' => $this->parent->id, $key => $mine->id]).'#m'.$this->parent->id);

        $this->openThread()
            ->assertSee('href="'.$url('edit').'"', false)
            ->assertSee('href="'.$url('delete').'"', false);

        $this->openThread(null, ['edit' => $mine->id])
            ->assertSee('aria-label="メッセージを編集"', false)
            ->assertSee('<input type="hidden" name="thread" value="'.$this->parent->id.'">', false)
            ->assertSee('直したい返信');

        $this->openThread(null, ['delete' => $mine->id])
            ->assertSee('このメッセージを削除しますか？ 元に戻せません。')
            ->assertSee('<input type="hidden" name="thread" value="'.$this->parent->id.'">', false);
    }

    /** PA-03: 他人の返信・thread なしの返信の edit・delete は、無視して通常の表示にする */
    public function test_他人の返信とスレッドなしの返信のeditとdeleteは無視される(): void
    {
        $theirs = $this->replyTo($this->parent, '他人の返信');
        $mine = $this->replyTo($this->parent, '自分の返信', $this->user);

        $this->openThread(null, ['edit' => $theirs->id])->assertDontSee('aria-label="メッセージを編集"', false);
        $this->openThread(null, ['delete' => $theirs->id])->assertDontSee('削除しますか', false);
        // 返信は thread と一緒に指定したときだけ有効
        $this->open(['edit' => $mine->id])->assertDontSee('aria-label="メッセージを編集"', false);
        // パネルの元メッセージを edit に指定しても、パネルの中は編集中にならない（一覧の行が編集中になる）
        $this->parent->update(['user_id' => $this->user->id]);
        $this->assertSame(1, substr_count($this->openThread(null, ['edit' => $this->parent->id])->getContent(), 'aria-label="メッセージを編集"'));
    }

    /** AC-5-4・TP-5-05: パネルの自分の返信を削除すると枠になり、元メッセージの「返信N件」は減らない */
    public function test_返信を削除すると枠になり_返信件数は減らない(): void
    {
        $mine = $this->replyTo($this->parent, '消す返信', $this->user);
        $this->replyTo($this->parent, '残る返信');
        $this->open()->assertSee('返信2件');

        $this->actingAs($this->user)->delete(route('messages.destroy', $mine), ['thread' => $this->parent->id])
            ->assertRedirect(route('channels.show', ['channel' => $this->channel, 'thread' => $this->parent->id]).'#m'.$this->parent->id);

        $this->open()->assertSee('返信2件');
        $this->openThread()
            ->assertSee('<div class="thread__count">返信2件</div>', false)
            ->assertSee('このメッセージは削除されました')
            ->assertDontSee('消す返信')
            ->assertSee('残る返信');
    }

    /** 返信はチャンネル本体の流れ（一覧）には混ざらず、サイドバーなどの共通部品は今までどおり出る */
    public function test_パネルを開いても_共通部品と投稿欄は今までどおり出る(): void
    {
        $this->replyTo($this->parent, '返信の本文');

        $this->openThread()
            ->assertSee('app__body app__body--thread', false)
            ->assertSee('#開発 にメッセージを送る')
            ->assertSee('チャンネル一覧を見る');

        $this->open()->assertDontSee('app__body--thread', false);
    }

    /** パネルの部分だけを取り出す（元メッセージ・返信・返信欄） */
    private function panelHtml(string $html): string
    {
        $start = strpos($html, self::PANEL);
        $this->assertNotFalse($start, 'パネルが出ていない');

        return substr($html, $start, strpos($html, '</aside>', $start) - $start);
    }
}
