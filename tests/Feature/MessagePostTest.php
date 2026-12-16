<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * メッセージの投稿（SC-05 の投稿欄 / F-16）のテスト。
 * docs/design/acceptance.md AC-4-2、TP-4-06〜08・TP-4-17・TP-4-18、screens.md 4-1〜4-3・SD-20、permissions-api.md 2-1・PA-09・PA-13、behavior.md E-09。
 */
class MessagePostTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE_EMPTY = 'メッセージを入力してください';

    private const MESSAGE_TOO_LONG = 'メッセージは1,000文字以内で入力してください';

    private User $user;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->channel = Channel::factory()->create(['name' => '開発']);
    }

    private function send(string $body, ?Channel $channel = null)
    {
        return $this->actingAs($this->user)->post(route('messages.store', $channel ?? $this->channel), ['body' => $body]);
    }

    /** TP-4-17: 投稿すると保存され、pages を外して #latest へ戻る */
    public function test_投稿すると保存され_チャンネルの最新の位置へ戻る(): void
    {
        $this->send('こんにちは')
            ->assertRedirect(route('channels.show', $this->channel).'#latest')
            ->assertSessionHasNoErrors();

        $message = Message::firstOrFail();
        $this->assertSame($this->channel->id, $message->channel_id);
        $this->assertSame($this->user->id, $message->user_id);
        $this->assertSame('こんにちは', $message->body);
        $this->assertNull($message->parent_id);
        $this->assertFalse($message->is_edited);
        $this->assertNotNull($message->created_at);
    }

    /** TP-4-17: 古いページを見ていても、投稿のあとは pages を外して最新へ */
    public function test_pagesつきの画面から投稿しても_戻り先にpagesは付かない(): void
    {
        $this->actingAs($this->user)
            ->from(route('channels.show', ['channel' => $this->channel, 'pages' => 3]))
            ->post(route('messages.store', $this->channel), ['body' => '最新へ', 'pages' => 3])
            ->assertRedirect(route('channels.show', $this->channel).'#latest');
    }

    /** AC-4-2: 投稿したメッセージが画面に出る */
    public function test_投稿したメッセージが画面に出る(): void
    {
        $this->send('見えるはず');

        $this->actingAs($this->user)->get(route('channels.show', $this->channel))->assertSee('見えるはず');
    }

    /** TP-4-06: 1,000文字ちょうどは送れる */
    public function test_1000文字ちょうどは送れる(): void
    {
        $this->send(str_repeat('あ', 1000))->assertSessionHasNoErrors();

        $this->assertSame(1000, mb_strlen(Message::firstOrFail()->body));
    }

    /** TP-4-06: 1,001文字はエラーで保存されず、入れた本文は残り、エラーは投稿欄の下に出る */
    public function test_1001文字はエラーになり_入れた本文は残る(): void
    {
        $body = str_repeat('あ', 1001);

        $this->send($body)
            ->assertRedirect(route('channels.show', $this->channel).'#latest')
            ->assertSessionHasErrors(['body' => self::MESSAGE_TOO_LONG], null, 'post');
        $this->assertSame(0, Message::count());

        $page = $this->actingAs($this->user)->get(route('channels.show', $this->channel));
        $page->assertSee(self::MESSAGE_TOO_LONG)->assertSee($body)->assertSee('1,001 / 1,000 文字');
        $page->assertSee('class="count is-over"', false);
    }

    /** TP-4-07: 空・空白だけ（半角・全角・タブ・改行）は投稿できない */
    public function test_空と空白だけは投稿できない(): void
    {
        foreach (['', '   ', '　　', "\t", "\n", " \t　\n\r\n "] as $blank) {
            $this->send($blank)->assertSessionHasErrors(['body' => self::MESSAGE_EMPTY], null, 'post');
        }

        $this->assertSame(0, Message::count());
    }

    /** TP-4-07: 本文が送られてこなくても同じエラー */
    public function test_本文が無くても同じエラーになる(): void
    {
        $this->actingAs($this->user)->post(route('messages.store', $this->channel))
            ->assertSessionHasErrors(['body' => self::MESSAGE_EMPTY], null, 'post');
    }

    /** TP-4-18: CRLF は LF にそろえ、前後の空白を除いて保存する */
    public function test_改行はlfにそろえ_前後の空白は除いて保存される(): void
    {
        $this->send("  1行目\r\n2行目\r3行目 \n")->assertSessionHasNoErrors();

        $this->assertSame("1行目\n2行目\n3行目", Message::firstOrFail()->body);
    }

    /** TP-4-18: 改行込みで1,000文字ちょうどは送れ（CRLF でも改行は1文字）、1,001文字はエラー */
    public function test_改行込みの文字数は改行を1文字と数える(): void
    {
        // 「あ」998文字 + CRLF 1つ(=1文字) + 「い」1文字 = 1,000文字
        $this->send(str_repeat('あ', 998)."\r\n".'い')->assertSessionHasNoErrors();
        $this->assertSame(1000, mb_strlen(Message::firstOrFail()->body));

        $this->send(str_repeat('あ', 999)."\r\n".'い')->assertSessionHasErrors(['body' => self::MESSAGE_TOO_LONG], null, 'post');
        $this->assertSame(1, Message::count());
    }

    /** TP-4-18: ふつうの絵文字は1文字（1,000個で通り、1,001個でエラー） */
    public function test_絵文字は1文字と数える(): void
    {
        $this->send(str_repeat('😀', 1000))->assertSessionHasNoErrors();
        $this->assertSame(str_repeat('😀', 1000), Message::firstOrFail()->body);

        $this->send(str_repeat('😀', 1001))->assertSessionHasErrors(['body' => self::MESSAGE_TOO_LONG], null, 'post');
    }

    /** TP-4-18: 画面の文字数表示は、開いた時点でサーバーが同じ数え方で入れる */
    public function test_画面の文字数表示の初期値は0(): void
    {
        $this->actingAs($this->user)->get(route('channels.show', $this->channel))->assertSee('0 / 1,000 文字');
    }

    /** TP-4-08: 送信は「送信」ボタンだけ（フォームの POST）。JavaScript なしで投稿できる作りで、投稿欄は textarea */
    public function test_投稿欄はtextareaとフォームの送信ボタンだけで動く(): void
    {
        $page = $this->actingAs($this->user)->get(route('channels.show', $this->channel));

        $page->assertSee('action="'.route('messages.store', $this->channel).'"', false)
            ->assertSee('<textarea class="composer__ta" name="body"', false)
            ->assertSee('placeholder="#開発 にメッセージを送る"', false)
            ->assertSee('type="submit" class="btn btn--primary btn--sm">送信</button>', false);
    }

    /** F-16: プライベートは、メンバーなら投稿できる */
    public function test_プライベートはメンバーなら投稿できる(): void
    {
        $private = Channel::factory()->private()->create();
        $private->members()->attach($this->user->id);

        $this->send('メンバーの投稿', $private)->assertRedirect(route('channels.show', $private).'#latest');
        $this->assertSame(1, Message::where('channel_id', $private->id)->count());
    }

    /** F-16・PA-01: 見られないプライベートへは投稿できず、存在しない URL と同じ 404 */
    public function test_見られないプライベートへは投稿できず404になる(): void
    {
        $private = Channel::factory()->private()->create();

        $this->send('入れない', $private)->assertNotFound();
        $this->actingAs($this->user)->post('/channels/99999/messages', ['body' => 'ない'])->assertNotFound();
        $this->assertSame(0, Message::count());
    }

    /** E-09・TP-3-11 の先取り: メンバーから外された人の投稿は、保存されず 404 */
    public function test_メンバーから外された人の投稿は404になる(): void
    {
        $private = Channel::factory()->private()->create();
        $private->members()->attach($this->user->id);
        $private->members()->detach($this->user->id);

        $this->send('外されたあと', $private)->assertNotFound();
        $this->assertSame(0, Message::count());
    }

    /** F-04: 未ログインは投稿できず、ログイン画面へ送られる */
    public function test_未ログインは投稿できない(): void
    {
        $this->post(route('messages.store', $this->channel), ['body' => 'だれ？'])->assertRedirect(route('login'));
        $this->assertSame(0, Message::count());
    }

    /** 投稿の入力値は、別のチャンネルの画面や他のエラー欄に混ざらない（エラーバッグ post） */
    public function test_投稿のエラーは編集欄のエラーと混ざらない(): void
    {
        $mine = Message::factory()->create(['channel_id' => $this->channel->id, 'user_id' => $this->user->id, 'body' => '元の本文']);

        $this->send(str_repeat('あ', 1001));

        $page = $this->actingAs($this->user)->get(route('channels.show', ['channel' => $this->channel, 'edit' => $mine->id]));
        // 編集欄は、投稿欄の入力値ではなく自分の本文で始まる
        $page->assertSee('>元の本文</textarea>', false);
    }
}
