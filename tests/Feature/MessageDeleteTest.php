<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * メッセージの削除（SC-05 の削除の確認 / F-18）のテスト。返信の削除も同じ入口（DD-02）。
 * docs/design/acceptance.md AC-4-4、TP-4-10〜TP-4-13・TP-4-17、data.md DD-01・2-4、behavior.md BH-02・E-06・E-07、permissions-api.md 2-3・PA-01・PA-11。
 */
class MessageDeleteTest extends TestCase
{
    use RefreshDatabase;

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
            'body' => '消したい本文',
        ]);
    }

    private function destroyMessage(?Message $message = null, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->delete(route('messages.destroy', $message ?? $this->message), $extra);
    }

    /** TP-4-11: 削除の確認の画面は「やめる」と「削除する」を並べ、名前の入力は求めない。この時点では何も変わらない */
    public function test_削除の確認は_やめると削除するを出し_まだ何も変えない(): void
    {
        $page = $this->actingAs($this->user)
            ->get(route('channels.show', ['channel' => $this->channel, 'delete' => $this->message->id]));

        $page->assertSee('このメッセージを削除しますか？ 元に戻せません。')
            ->assertSee('>削除する</button>', false)
            ->assertSee('href="'.route('channels.show', $this->channel).'#m'.$this->message->id.'"', false)
            ->assertSee('>やめる</a>', false)
            ->assertDontSee('消したい本文')
            ->assertDontSee('name="name"', false);
        $this->assertSame('消したい本文', $this->message->fresh()->body);
    }

    /** TP-4-11・TP-4-12: 削除すると body は NULL・deleted_at に日時が同時に入る。戻り先は #m{ID} */
    public function test_削除すると_本文はnullで_deleted_atが同時に入る(): void
    {
        $this->destroyMessage()->assertRedirect(route('channels.show', $this->channel).'#m'.$this->message->id);

        $row = DB::table('messages')->find($this->message->id);
        $this->assertNull($row->body);
        $this->assertNotNull($row->deleted_at);
    }

    /** TP-4-12・TP-4-11: 削除後は、画面に本文が出ず、削除されましたの枠になる */
    public function test_削除すると_画面に本文が出ず_枠になる(): void
    {
        $this->destroyMessage();

        $this->actingAs($this->user)->get(route('channels.show', $this->channel))
            ->assertSee('このメッセージは削除されました')
            ->assertDontSee('消したい本文')
            // 削除済みには「編集」「削除」を出さない（「返信」は出す。SD-09）
            ->assertDontSee('title="編集"', false)
            ->assertDontSee('title="削除"', false);
    }

    /** TP-4-14: 返信が付いていても、削除すると返信は残り、件数は数えたまま */
    public function test_返信は残り_返信件数も残る(): void
    {
        $reply = Message::factory()->replyTo($this->message)->create(['body' => '残る返信']);

        $this->destroyMessage();

        $this->assertSame('残る返信', $reply->fresh()->body);
        $this->actingAs($this->user)->get(route('channels.show', $this->channel))->assertSee('返信1件');
    }

    /** TP-4-17: 削除の戻り先は、pages・thread を保ち、delete を外して #m{ID} */
    public function test_削除の戻り先は_pagesとthreadを保ち_deleteを外す(): void
    {
        $this->destroyMessage(extra: ['pages' => '3', 'thread' => '5', 'delete' => '1'])
            ->assertRedirect(route('channels.show', ['channel' => $this->channel, 'pages' => 3, 'thread' => 5]).'#m'.$this->message->id);
    }

    /** TP-4-13・BH-02・E-07: 削除済みの再削除は、成功扱いで何も変えず、元の画面へ戻る（権限の判定でも拒否しない） */
    public function test_削除済みの再削除は成功扱いで何も変えない(): void
    {
        $this->destroyMessage();
        $deletedAt = DB::table('messages')->find($this->message->id)->deleted_at;

        $this->travel(1)->hours();
        $this->destroyMessage()
            ->assertRedirect(route('channels.show', $this->channel).'#m'.$this->message->id)
            ->assertSessionHasNoErrors();

        $row = DB::table('messages')->find($this->message->id);
        $this->assertNull($row->body);
        $this->assertSame($deletedAt, $row->deleted_at);
    }

    /** TP-4-10: 他人のメッセージは削除できず 404。変わらない */
    public function test_他人のメッセージは削除できず404になる(): void
    {
        $this->destroyMessage(as: User::factory()->create())->assertNotFound();

        $this->assertSame('消したい本文', $this->message->fresh()->body);
        $this->assertNull($this->message->fresh()->deleted_at);
    }

    /** TP-4-10・PA-11: 他人の削除済みメッセージの再削除も、404（本人でないものは通さない） */
    public function test_他人の削除済みメッセージの削除も404になる(): void
    {
        $deleted = Message::factory()->deleted()->create(['channel_id' => $this->channel->id]);

        $this->destroyMessage($deleted)->assertNotFound();
    }

    /** TP-4-10: 見られなくなったチャンネルのメッセージは、本人でも 404 */
    public function test_見られなくなったチャンネルのメッセージは削除できない(): void
    {
        $private = Channel::factory()->private()->create();
        $private->members()->attach($this->user->id);
        $mine = Message::factory()->create(['channel_id' => $private->id, 'user_id' => $this->user->id, 'body' => '残した']);
        $private->members()->detach($this->user->id);

        $this->destroyMessage($mine)->assertNotFound();
        $this->assertSame('残した', $mine->fresh()->body);
    }

    /** PA-01・E-03・E-04: 他人のメッセージ・存在しない ID・見られないチャンネルのメッセージは、画面の中身まで同じ 404 */
    public function test_削除の404は_他人でも存在しなくても見られなくても中身まで同じになる(): void
    {
        $other = User::factory()->create();
        $theirs = Message::factory()->create(['channel_id' => $this->channel->id, 'user_id' => $other->id]);
        $hidden = Message::factory()->create([
            'channel_id' => Channel::factory()->private()->create()->id,
            'user_id' => $other->id,
        ]);

        $send = fn ($id) => $this->actingAs($this->user)->delete(route('messages.destroy', $id));
        $notExist = $send(99999);

        $notExist->assertNotFound()->assertSee('ページが見つかりません');
        $this->assertSame($notExist->getContent(), $send($theirs->id)->assertNotFound()->getContent());
        $this->assertSame($notExist->getContent(), $send($hidden->id)->assertNotFound()->getContent());
    }

    /** PA-01: 存在しない ID・数字でない ID も同じ 404 */
    public function test_存在しないidは404になる(): void
    {
        $this->actingAs($this->user)->delete('/messages/99999')->assertNotFound();
        $this->actingAs($this->user)->delete('/messages/abc')->assertNotFound();
    }

    /** DD-02: 返信も同じ入口で削除でき、戻り先の位置は元メッセージの ID。元メッセージは変わらない */
    public function test_返信も削除でき_戻り先の位置は元メッセージのid(): void
    {
        $reply = Message::factory()->replyTo($this->message)->create(['user_id' => $this->user->id, 'body' => '返信です']);

        $this->destroyMessage($reply, ['thread' => (string) $this->message->id])
            ->assertRedirect(route('channels.show', ['channel' => $this->channel, 'thread' => $this->message->id]).'#m'.$this->message->id);

        $this->assertNull(DB::table('messages')->find($reply->id)->body);
        $this->assertSame('消したい本文', $this->message->fresh()->body);
    }

    /** F-04: 未ログインはログイン画面へ */
    public function test_未ログインは削除できない(): void
    {
        $this->delete(route('messages.destroy', $this->message))->assertRedirect(route('login'));
        $this->assertSame('消したい本文', $this->message->fresh()->body);
    }
}
