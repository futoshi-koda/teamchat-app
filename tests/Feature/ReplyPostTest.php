<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 返信の投稿（SC-06 の返信欄 / F-19）のテスト。返信の編集・削除の権限もここで押さえる（DD-02、Q-29）。
 * docs/design/acceptance.md AC-5-1・AC-5-3、TP-5-01〜04・06・09〜11・13、screens.md 4-3、permissions-api.md 2-1・2-3・PA-09・PA-13・PA-14、questions.md R-06・R-08。
 */
class ReplyPostTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE_EMPTY = 'メッセージを入力してください';

    private const MESSAGE_TOO_LONG = 'メッセージは1,000文字以内で入力してください';

    private User $user;

    private Channel $channel;

    private Message $parent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->channel = Channel::factory()->create(['name' => '開発']);
        $this->parent = Message::factory()->create([
            'channel_id' => $this->channel->id,
            'user_id' => User::factory()->create()->id,
            'body' => '元のメッセージ',
        ]);
    }

    private function reply(string $body, array $extra = [], ?Message $to = null)
    {
        return $this->actingAs($this->user)->post(route('replies.store', $to ?? $this->parent), ['body' => $body] + $extra);
    }

    private function threadUrl(array $query = [], ?Message $parent = null): string
    {
        $parent ??= $this->parent;

        return route('channels.show', ['channel' => $this->channel] + $query + ['thread' => $parent->id]).'#m'.$parent->id;
    }

    /** TP-5-01・AC-5-1: 返信が保存され、スレッドを開いたまま元メッセージの位置へ戻る */
    public function test_返信を投稿すると保存され_スレッドを開いたまま戻る(): void
    {
        $this->reply('了解です')->assertRedirect($this->threadUrl())->assertSessionHasNoErrors();

        $reply = Message::where('parent_id', $this->parent->id)->firstOrFail();
        $this->assertSame($this->channel->id, $reply->channel_id);
        $this->assertSame($this->user->id, $reply->user_id);
        $this->assertSame('了解です', $reply->body);
        $this->assertFalse($reply->is_edited);
        $this->assertNull($reply->deleted_at);
    }

    /** TP-5-01・AC-5-1: 返信はパネルに出て、チャンネル本体の流れには混ざらず、元メッセージの「返信N件」が1つ増える */
    public function test_返信はパネルに出て_本体には混ざらず_件数が増える(): void
    {
        $this->reply('一つ目の返信');
        $this->actingAs($this->user)->get(route('channels.show', $this->channel))->assertSee('返信1件')->assertDontSee('一つ目の返信');

        $this->reply('二つ目の返信');
        $this->actingAs($this->user)->get(route('channels.show', ['channel' => $this->channel, 'thread' => $this->parent->id]))
            ->assertSee('返信2件')
            ->assertSeeInOrder(['一つ目の返信', '二つ目の返信']);
    }

    /** TP-5-02: 空・空白だけは、メッセージと同じ文言のエラー。返信は増えない。エラーは返信欄の下（エラーバッグ reply） */
    public function test_空と空白だけの返信はエラー(): void
    {
        foreach (['', "  \n　 "] as $body) {
            $this->reply($body)
                ->assertRedirect($this->threadUrl())
                ->assertSessionHasErrors(['body' => self::MESSAGE_EMPTY], null, 'reply');
        }

        $this->assertSame(0, Message::where('parent_id', $this->parent->id)->count());
    }

    /** TP-5-02: 1,000文字ちょうどは送れて、1,001文字はエラー（改行は LF にそろえて数える） */
    public function test_1000文字ちょうどは送れて_1001文字はエラー(): void
    {
        $this->reply(str_repeat('あ', 1000))->assertSessionHasNoErrors();
        $this->assertSame(1, Message::where('parent_id', $this->parent->id)->count());

        $this->reply(str_repeat('あ', 1001))
            ->assertSessionHasErrors(['body' => self::MESSAGE_TOO_LONG], null, 'reply');
        $this->assertSame(1, Message::where('parent_id', $this->parent->id)->count());

        // 改行 CRLF を1文字として数える（999文字＋CRLF＝1,000文字）
        $this->reply(str_repeat('あ', 499)."\r\n".str_repeat('い', 500))->assertSessionHasNoErrors();
    }

    /** TP-5-02: エラーのとき、入力値は返信欄に残り、エラーは返信欄の下に出る（スレッドは開いたまま） */
    public function test_エラーのとき_入力値は返信欄に残りエラーは返信欄の下に出る(): void
    {
        $this->actingAs($this->user)
            ->from($this->threadUrl())
            ->followingRedirects()
            ->post(route('replies.store', $this->parent), ['body' => str_repeat('あ', 1001)])
            ->assertSee('<aside class="thread">', false)
            ->assertSee(self::MESSAGE_TOO_LONG)
            ->assertSee('1,001 / 1,000 文字');
    }

    /** TP-5-03: 返信への返信は受け付けない。404（PA-14）で、本文が空でも入力エラーでなく404 */
    public function test_返信への返信は404(): void
    {
        $reply = Message::factory()->replyTo($this->parent)->create();

        $this->reply('返信への返信', [], $reply)->assertNotFound();
        $this->reply('', [], $reply)->assertNotFound();

        $this->assertSame(1, Message::where('parent_id', '!=', null)->count());
    }

    /** TP-5-06・AC-5-3: 元メッセージが削除済みでも、返信を続けられる */
    public function test_削除済みの元メッセージにも返信できる(): void
    {
        $deleted = Message::factory()->deleted()->create(['channel_id' => $this->channel->id]);
        Message::factory()->replyTo($deleted)->create();

        $this->reply('続きです', [], $deleted)->assertRedirect($this->threadUrl([], $deleted));

        $this->assertSame(2, Message::where('parent_id', $deleted->id)->count());
        $this->assertNotNull($deleted->fresh()->deleted_at, '元の行は変わらない');
    }

    /** TP-5-06: 返信が0件の削除済みメッセージにも、返信を付けられる */
    public function test_返信0件の削除済みメッセージにも返信できる(): void
    {
        $deleted = Message::factory()->deleted()->create(['channel_id' => $this->channel->id]);

        $this->reply('最初の返信', [], $deleted)->assertSessionHasNoErrors();

        $this->assertSame(1, Message::where('parent_id', $deleted->id)->count());
    }

    /** TP-5-09: 見られないプライベートチャンネルのメッセージへの返信は404（外された人も同じ） */
    public function test_見られないチャンネルへの返信は404(): void
    {
        $private = Channel::factory()->private()->create();
        $secret = Message::factory()->create(['channel_id' => $private->id]);

        $this->reply('入れてください', [], $secret)->assertNotFound();
        $this->reply('', [], $secret)->assertNotFound();
        $this->assertSame(0, Message::where('parent_id', $secret->id)->count());

        // メンバーなら送れる
        $private->members()->attach($this->user->id);
        $this->reply('入れました', [], $secret)->assertSessionHasNoErrors();
        $this->assertSame(1, Message::where('parent_id', $secret->id)->count());
    }

    /** TP-5-09: 存在しないメッセージ・数字でないIDも404。未ログインはログイン画面へ */
    public function test_存在しないメッセージは404_未ログインはログイン画面へ(): void
    {
        $this->actingAs($this->user)->post('/messages/99999/replies', ['body' => 'x'])->assertNotFound();
        $this->actingAs($this->user)->post('/messages/abc/replies', ['body' => 'x'])->assertNotFound();

        auth()->logout();
        $this->post(route('replies.store', $this->parent), ['body' => 'x'])->assertRedirect(route('login'));
        $this->assertSame(0, Message::where('parent_id', $this->parent->id)->count());
    }

    /** TP-5-10: 返信のチャンネルは元メッセージと同じ。リクエストで別のチャンネルを指定しても使われない */
    public function test_返信のチャンネルは元メッセージから写し_リクエストの指定は使わない(): void
    {
        $other = Channel::factory()->create();

        $this->reply('別のチャンネルにしたい', ['channel_id' => $other->id, 'parent_id' => 99999, 'user_id' => 99999]);

        $reply = Message::where('body', '別のチャンネルにしたい')->firstOrFail();
        $this->assertSame($this->channel->id, $reply->channel_id);
        $this->assertSame($this->parent->id, $reply->parent_id);
        $this->assertSame($this->user->id, $reply->user_id);
        $this->assertSame(0, Message::where('channel_id', $other->id)->count());
    }

    /** TP-5-13: 返信の投稿の戻り先は pages・thread を保ち、#m{元ID}。不正な pages は付けない */
    public function test_戻り先はpagesとthreadを保つ(): void
    {
        $this->reply('二ページ目から', ['pages' => '3'])->assertRedirect($this->threadUrl(['pages' => 3]));
        $this->reply('不正', ['pages' => 'abc'])->assertRedirect($this->threadUrl());
        $this->reply('外へ', ['pages' => 'https://evil.example/'])->assertRedirect($this->threadUrl());
    }

    /** TP-5-13: 入力エラーの戻り先も、pages・thread を保ち、#m{元ID}（状態は操作を始めた画面のまま） */
    public function test_入力エラーの戻り先もpagesとthreadを保つ(): void
    {
        $this->reply('', ['pages' => '2'])
            ->assertRedirect($this->threadUrl(['pages' => 2]))
            ->assertSessionHasErrors('body', null, 'reply');
    }

    /** TP-5-04: 他人の返信は、編集も削除もできない（元メッセージの投稿者でも、チャンネルの作成者でも）。404 */
    public function test_他人の返信は元メッセージの投稿者でも作成者でも直せない(): void
    {
        $writer = User::factory()->create();
        $reply = Message::factory()->replyTo($this->parent)->create(['user_id' => $writer->id, 'body' => '他人の返信']);

        $parentAuthor = $this->parent->user;
        $creator = $this->channel->creator;

        foreach ([$this->user, $parentAuthor, $creator] as $actor) {
            $this->actingAs($actor)->patch(route('messages.update', $reply), ['body' => '書き換え'])->assertNotFound();
            $this->actingAs($actor)->delete(route('messages.destroy', $reply))->assertNotFound();
        }

        $reply->refresh();
        $this->assertSame('他人の返信', $reply->body);
        $this->assertNull($reply->deleted_at);
    }

    /** TP-5-04・TP-5-05: 自分の返信は編集・削除できる。削除は枠で残る */
    public function test_自分の返信は編集と削除ができる(): void
    {
        $reply = Message::factory()->replyTo($this->parent)->create(['user_id' => $this->user->id, 'body' => '最初']);

        $this->actingAs($this->user)->patch(route('messages.update', $reply), ['body' => '直した', 'thread' => $this->parent->id])
            ->assertRedirect($this->threadUrl());
        $this->assertSame('直した', $reply->fresh()->body);
        $this->assertTrue($reply->fresh()->is_edited);

        $this->actingAs($this->user)->delete(route('messages.destroy', $reply), ['thread' => $this->parent->id])
            ->assertRedirect($this->threadUrl());
        $reply->refresh();
        $this->assertNull($reply->body);
        $this->assertNotNull($reply->deleted_at);
    }

    /** TP-5-11: 元メッセージを削除しても、返信の行と本文は変わらない */
    public function test_元メッセージを削除しても_返信の行と本文は変わらない(): void
    {
        $reply = Message::factory()->replyTo($this->parent)->create(['body' => '残る返信']);

        $this->actingAs($this->parent->user)->delete(route('messages.destroy', $this->parent))->assertRedirect();

        $this->assertNotNull($this->parent->fresh()->deleted_at);
        $this->assertSame('残る返信', $reply->fresh()->body);
        $this->assertNull($reply->fresh()->deleted_at);
        $this->assertSame($this->parent->id, $reply->fresh()->parent_id);
    }
}
