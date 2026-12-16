<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * メッセージの編集（SC-05 の編集中 / F-17）のテスト。返信の編集も同じ入口（DD-02）。
 * docs/design/acceptance.md AC-4-3、TP-4-07・TP-4-09・TP-4-10・TP-4-13・TP-4-17、questions.md R-05・Q-25、permissions-api.md 2-1〜2-3・PA-01・PA-11・PA-13。
 */
class MessageEditTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE_EMPTY = 'メッセージを入力してください';

    private const MESSAGE_TOO_LONG = 'メッセージは1,000文字以内で入力してください';

    private User $user;

    private Channel $channel;

    private Message $message;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->channel = Channel::factory()->create();
        $this->message = Message::factory()->create([
            'channel_id' => $this->channel->id,
            'user_id' => $this->user->id,
            'body' => '元の本文',
        ]);
    }

    private function save(string $body, array $extra = [], ?Message $message = null, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)
            ->patch(route('messages.update', $message ?? $this->message), ['body' => $body] + $extra);
    }

    /** TP-4-09・TP-4-17: 本文が変わると更新され「編集済み」になり、edit を外して #m{ID} へ戻る */
    public function test_本文が変わると更新され_編集済みになる(): void
    {
        $this->save('直した本文')
            ->assertRedirect(route('channels.show', $this->channel).'#m'.$this->message->id)
            ->assertSessionHasNoErrors();

        $this->message->refresh();
        $this->assertSame('直した本文', $this->message->body);
        $this->assertTrue($this->message->is_edited);

        $this->actingAs($this->user)->get(route('channels.show', $this->channel))
            ->assertSee('直した本文<span class="msg__edited">編集済み</span>', false);
    }

    /** TP-4-09: 同じ本文で保存しても「編集済み」は付かない（前後の空白・CRLF の違いだけでも同じ） */
    public function test_同じ本文で保存しても編集済みにならない(): void
    {
        $this->save('元の本文')->assertRedirect();
        $this->save("  元の本文\r\n ")->assertRedirect();

        $this->assertFalse($this->message->fresh()->is_edited);
    }

    /** TP-4-09: 一度付いた「編集済み」は、元の本文に戻しても消えない */
    public function test_一度付いた編集済みは_元の本文に戻しても消えない(): void
    {
        $this->save('変えた');
        $this->save('元の本文');

        $this->message->refresh();
        $this->assertSame('元の本文', $this->message->body);
        $this->assertTrue($this->message->is_edited);
    }

    /** TP-4-09: 「やめる」は、保存せず edit を外した同じ位置へ戻るリンク */
    public function test_やめるは保存せず_編集を外した位置へ戻るリンク(): void
    {
        $page = $this->actingAs($this->user)
            ->get(route('channels.show', ['channel' => $this->channel, 'edit' => $this->message->id]));

        $page->assertSee('>やめる</a>', false)
            ->assertSee('href="'.route('channels.show', $this->channel).'#m'.$this->message->id.'"', false)
            ->assertSee('>保存</button>', false)
            ->assertSee('>元の本文</textarea>', false);
        $this->assertFalse($this->message->fresh()->is_edited);
    }

    /** TP-4-17: 保存の戻り先は、pages・thread を保ち、edit・delete を外して #m{ID} */
    public function test_保存の戻り先は_pagesとthreadを保ち_editを外す(): void
    {
        $this->save('直した', ['pages' => '2', 'thread' => '7', 'edit' => '9'])
            ->assertRedirect(route('channels.show', ['channel' => $this->channel, 'pages' => 2, 'thread' => 7]).'#m'.$this->message->id);
    }

    /** TP-4-17: 不正な pages・thread は戻り先に付けない */
    public function test_戻り先に不正なpagesとthreadは付かない(): void
    {
        $this->save('直した', ['pages' => 'abc', 'thread' => '0'])
            ->assertRedirect(route('channels.show', $this->channel).'#m'.$this->message->id);
        $this->save('また直した', ['pages' => 'https://evil.example/', 'thread' => '-3'])
            ->assertRedirect(route('channels.show', $this->channel).'#m'.$this->message->id);
    }

    /** TP-4-07・TP-4-17: 空はエラー。編集中のまま（edit を保ち）同じ位置へ戻し、本文は変わらない */
    public function test_空の保存はエラーで_編集中のまま同じ位置へ戻る(): void
    {
        foreach (['', '  ', '　', "\t\n"] as $blank) {
            $this->save($blank, ['pages' => '2'])
                ->assertRedirect(route('channels.show', ['channel' => $this->channel, 'pages' => 2, 'edit' => $this->message->id]).'#m'.$this->message->id)
                ->assertSessionHasErrors(['body' => self::MESSAGE_EMPTY], null, 'edit');
        }

        $this->assertSame('元の本文', $this->message->fresh()->body);
        $this->assertFalse($this->message->fresh()->is_edited);
    }

    /** TP-4-06 の編集版: 1,000文字は保存でき、1,001文字はエラーで入力値が編集欄に残る */
    public function test_文字数の上限は編集でも同じで_エラーの文言は入力欄の下に出る(): void
    {
        $this->save(str_repeat('あ', 1000))->assertSessionHasNoErrors();
        $this->assertSame(1000, mb_strlen($this->message->fresh()->body));

        $long = str_repeat('い', 1001);
        $this->save($long)->assertSessionHasErrors(['body' => self::MESSAGE_TOO_LONG], null, 'edit');
        $this->assertSame(1000, mb_strlen($this->message->fresh()->body));

        $page = $this->actingAs($this->user)
            ->get(route('channels.show', ['channel' => $this->channel, 'edit' => $this->message->id]));
        $page->assertSee(self::MESSAGE_TOO_LONG)->assertSee('>'.$long.'</textarea>', false)->assertSee('1,001 / 1,000 文字');
    }

    /** TP-4-10: 他人のメッセージは編集できず、存在しない URL と同じ 404 */
    public function test_他人のメッセージは編集できず404になる(): void
    {
        $other = User::factory()->create();

        $this->save('のっとり', as: $other)->assertNotFound();
        $this->assertSame('元の本文', $this->message->fresh()->body);
        $this->assertFalse($this->message->fresh()->is_edited);
    }

    /** TP-4-10・PA-13: 権限は入力チェックより先に確かめる（他人が空で送っても、エラーではなく 404） */
    public function test_権限は入力チェックより先に確かめられる(): void
    {
        $other = User::factory()->create();

        $this->save('', as: $other)->assertNotFound()->assertSessionHasNoErrors();
        $this->save(str_repeat('あ', 1001), as: $other)->assertNotFound()->assertSessionHasNoErrors();
    }

    /** TP-4-10: 見られないプライベートの中のメッセージは、本人でも 404（外された人） */
    public function test_見られなくなったチャンネルのメッセージは編集できない(): void
    {
        $private = Channel::factory()->private()->create();
        $private->members()->attach($this->user->id);
        $mine = Message::factory()->create(['channel_id' => $private->id, 'user_id' => $this->user->id, 'body' => '残した']);
        $private->members()->detach($this->user->id);

        $this->save('変えたい', message: $mine)->assertNotFound();
        $this->assertSame('残した', $mine->fresh()->body);
    }

    /** TP-4-13・PA-11: 削除済みは編集できず 404 */
    public function test_削除済みのメッセージは編集できず404になる(): void
    {
        $deleted = Message::factory()->deleted()->create(['channel_id' => $this->channel->id, 'user_id' => $this->user->id]);

        $this->save('生き返らせたい', message: $deleted)->assertNotFound();
        $this->assertNull(DB::table('messages')->find($deleted->id)->body);
    }

    /** BH-02・E-06: 権限の確認のあとに別の操作で削除されても、本文を書き戻さず 404（CHECK 制約の 500 にしない） */
    public function test_権限の確認のあとに削除されても_本文は書き戻されず404になる(): void
    {
        // Policy（can:update）を通ったあと、Controller が動く前に、別のリクエストが削除した状況をつくる
        Gate::after(function ($user, $ability) {
            if ($ability === 'update') {
                DB::table('messages')->where('id', $this->message->id)->update(['body' => null, 'deleted_at' => now()]);
            }
        });

        $this->save('削除と同時の保存')->assertNotFound();

        $row = DB::table('messages')->find($this->message->id);
        $this->assertNull($row->body);
        $this->assertNotNull($row->deleted_at);
        $this->assertFalse((bool) $row->is_edited);
    }

    /** PA-01・E-03・E-04: 他人のメッセージ・存在しない ID・見られないチャンネルのメッセージは、画面の中身まで同じ 404 */
    public function test_編集の404は_他人でも存在しなくても見られなくても中身まで同じになる(): void
    {
        $other = User::factory()->create();
        $theirs = Message::factory()->create(['channel_id' => $this->channel->id, 'user_id' => $other->id]);
        $hidden = Message::factory()->create([
            'channel_id' => Channel::factory()->private()->create()->id,
            'user_id' => $other->id,
        ]);

        $send = fn ($id) => $this->actingAs($this->user)->patch(route('messages.update', $id), ['body' => '書き換え']);
        $notExist = $send(99999);

        $notExist->assertNotFound()->assertSee('ページが見つかりません');
        $this->assertSame($notExist->getContent(), $send($theirs->id)->assertNotFound()->getContent());
        $this->assertSame($notExist->getContent(), $send($hidden->id)->assertNotFound()->getContent());
    }

    /** PA-01: 存在しない ID・数字でない ID も同じ 404 */
    public function test_存在しないidは404になる(): void
    {
        $this->actingAs($this->user)->patch('/messages/99999', ['body' => 'x'])->assertNotFound();
        $this->actingAs($this->user)->patch('/messages/abc', ['body' => 'x'])->assertNotFound();
        $this->actingAs($this->user)->patch('/messages/1abc', ['body' => 'x'])->assertNotFound();
    }

    /** DD-02・permissions-api.md 2-3: 返信も同じ入口で編集でき、戻り先の位置は元メッセージの ID */
    public function test_返信も編集でき_戻り先の位置は元メッセージのid(): void
    {
        $reply = Message::factory()->replyTo($this->message)->create(['user_id' => $this->user->id, 'body' => '返信の本文']);

        $this->save('返信を直した', ['thread' => (string) $this->message->id], $reply)
            ->assertRedirect(route('channels.show', ['channel' => $this->channel, 'thread' => $this->message->id]).'#m'.$this->message->id);

        $this->assertSame('返信を直した', $reply->fresh()->body);
        $this->assertTrue($reply->fresh()->is_edited);
    }

    /** DD-02: 返信の編集のエラーも、編集中のまま元メッセージの位置へ戻る */
    public function test_返信の編集のエラーは_元メッセージの位置へ戻る(): void
    {
        $reply = Message::factory()->replyTo($this->message)->create(['user_id' => $this->user->id]);

        $this->save('', ['thread' => (string) $this->message->id], $reply)
            ->assertRedirect(route('channels.show', ['channel' => $this->channel, 'thread' => $this->message->id, 'edit' => $reply->id]).'#m'.$this->message->id)
            ->assertSessionHasErrors(['body' => self::MESSAGE_EMPTY], null, 'edit');
    }

    /** F-04: 未ログインはログイン画面へ */
    public function test_未ログインは編集できない(): void
    {
        $this->patch(route('messages.update', $this->message), ['body' => 'x'])->assertRedirect(route('login'));
        $this->assertSame('元の本文', $this->message->fresh()->body);
    }
}
