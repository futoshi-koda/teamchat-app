<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * メンバーを外す（SC-08 / F-14）のテスト。
 * docs/design/acceptance.md AC-3-3・AC-3-4、TP-3-07・TP-3-08・TP-3-11、behavior.md E-08・E-09・BH-03、
 * questions.md Q-16・R-04、permissions-api.md PA-01・PA-13。
 * 「検索から消える」（TP-3-07）は、検索ができる実装単位6のテストで確かめる。
 */
class ChannelMemberRemoveTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private User $member;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->creator = User::factory()->create();
        $this->member = User::factory()->create();
        $this->channel = Channel::factory()->private()->create(['name' => '採用プロジェクト', 'created_by' => $this->creator->id]);
        $this->channel->members()->attach([$this->creator->id, $this->member->id]);
    }

    private function remove(User $target, ?User $as = null, ?Channel $channel = null)
    {
        return $this->actingAs($as ?? $this->creator)
            ->delete(route('channels.members.destroy', [$channel ?? $this->channel, $target]));
    }

    private function memberIds(): array
    {
        return $this->channel->members()->orderBy('users.id')->pluck('users.id')->all();
    }

    /** AC-3-3: 外すと、メンバー一覧から消え、SC-08 に戻る */
    public function test_外すとメンバー一覧から消える(): void
    {
        $this->remove($this->member)->assertRedirect(route('channels.members.index', $this->channel));

        $this->assertSame([$this->creator->id], $this->memberIds());
        $this->actingAs($this->creator)->get(route('channels.members.index', $this->channel))
            ->assertSee('メンバー　1人')->assertDontSee($this->member->email);
    }

    /** AC-3-3・TP-3-07: 外された人は、サイドバー・一覧から消え、URLを直接開いても 404 */
    public function test_外された人はチャンネルを見られなくなる(): void
    {
        $this->actingAs($this->member)->get(route('channels.show', $this->channel))->assertOk();

        $this->remove($this->member);

        $this->actingAs($this->member)->get(route('channels.index'))->assertOk()->assertDontSee('採用プロジェクト');
        $this->actingAs($this->member)->get(route('channels.show', $this->channel))
            ->assertNotFound()->assertSee('ページが見つかりません')->assertDontSee('採用プロジェクト');
    }

    /** TP-3-07・Q-16: 外された人が書いたメッセージは残る。再び追加されれば読めて、編集・削除もできる */
    public function test_書いたメッセージは残り_再び追加されれば編集と削除ができる(): void
    {
        $mine = Message::factory()->create(['channel_id' => $this->channel->id, 'user_id' => $this->member->id, 'body' => '外される前に書いた']);

        $this->remove($this->member);

        // 残っていて、他のメンバーには投稿者名つきで見える
        $this->assertSame('外される前に書いた', $mine->fresh()->body);
        $this->actingAs($this->creator)->get(route('channels.show', $this->channel))
            ->assertSee('外される前に書いた')->assertSee($this->member->name);

        // 外されている間は、自分のメッセージでも編集・削除できない（404）
        $this->actingAs($this->member)->patch(route('messages.update', $mine), ['body' => '直す'])->assertNotFound();
        $this->actingAs($this->member)->delete(route('messages.destroy', $mine))->assertNotFound();
        $this->assertSame('外される前に書いた', $mine->fresh()->body);

        // 再び追加されれば、読めて、編集・削除できる
        $this->channel->members()->attach($this->member->id);

        $this->actingAs($this->member)->get(route('channels.show', $this->channel))->assertOk()->assertSee('外される前に書いた');
        $this->actingAs($this->member)->patch(route('messages.update', $mine), ['body' => '直した'])->assertRedirect();
        $this->assertSame('直した', $mine->fresh()->body);
        $this->actingAs($this->member)->delete(route('messages.destroy', $mine))->assertRedirect();
        $this->assertNotNull(Message::withTrashed()->find($mine->id)->deleted_at);
    }

    /** TP-3-08・E-08: 作成者は外せない。URLを直接叩いても 404 で、メンバーのまま */
    public function test_作成者は外せない(): void
    {
        $this->remove($this->creator)->assertNotFound();

        $this->assertSame([$this->creator->id, $this->member->id], $this->memberIds());
    }

    /** TP-3-08・E-08: メンバーでない人・存在しない人を外そうとすると 404 */
    public function test_メンバーでない人と存在しない人は404になる(): void
    {
        $stranger = User::factory()->create();

        $this->remove($stranger)->assertNotFound();
        $this->actingAs($this->creator)->delete('/channels/'.$this->channel->id.'/members/99999')->assertNotFound();
        // 数字でない ID も 404（フォールバックと同じ）
        $this->actingAs($this->creator)->delete('/channels/'.$this->channel->id.'/members/abc')->assertNotFound();

        $this->assertSame([$this->creator->id, $this->member->id], $this->memberIds());
    }

    /** E-08: 二重に押した2回目は、メンバーでないので 404（二重押しの防止は作らない。BH-05） */
    public function test_二重に外そうとした2回目は404になる(): void
    {
        $this->remove($this->member)->assertRedirect();
        $this->remove($this->member)->assertNotFound();
    }

    /** PA-01・PA-13: 作成者以外（メンバー・他人）は外せない。404 で、何も変わらない */
    public function test_作成者以外は外せない(): void
    {
        $other = User::factory()->create();
        $this->channel->members()->attach($other->id);
        $stranger = User::factory()->create();

        $this->remove($other, as: $this->member)->assertNotFound();
        // 自分自身も、作成者でなければ外せない（退出は作らない。Q-19）
        $this->remove($this->member, as: $this->member)->assertNotFound();
        $this->remove($this->member, as: $stranger)->assertNotFound();

        $this->assertSame([$this->creator->id, $this->member->id, $other->id], $this->memberIds());
    }

    /** F-12・PA-01: 公開チャンネルのメンバーを外す URL は、作成者でも 404 */
    public function test_公開チャンネルでは外せない(): void
    {
        $public = Channel::factory()->create(['created_by' => $this->creator->id]);

        $this->remove($this->member, channel: $public)->assertNotFound();
    }

    /** F-04: 未ログインはログイン画面へ。何も変わらない */
    public function test_未ログインは外せない(): void
    {
        $this->delete(route('channels.members.destroy', [$this->channel, $this->member]))->assertRedirect(route('login'));

        $this->assertSame([$this->creator->id, $this->member->id], $this->memberIds());
    }

    /** TP-3-11・E-09・BH-03: 外された直後に、開いたままの画面から送信すると 404（保存されない） */
    public function test_外された直後の投稿は404になり保存されない(): void
    {
        $this->remove($this->member);

        $this->actingAs($this->member)
            ->post(route('messages.store', $this->channel), ['body' => '開いたままの画面から'])
            ->assertNotFound();

        $this->assertSame(0, Message::count());
    }
}
