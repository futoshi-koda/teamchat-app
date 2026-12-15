<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * チャンネル削除（SC-11 / F-11）のテスト。
 * docs/design/acceptance.md AC-2-4、TP-2-12〜TP-2-14、screens.md SD-08・SD-11・4-3、behavior.md E-10・E-11、data.md 2-2・3-2。
 */
class ChannelDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create();
        $this->channel = Channel::factory()->create(['created_by' => $this->me->id, 'name' => '開発']);
    }

    private function destroy(string $name)
    {
        return $this->actingAs($this->me)
            ->from(route('channels.delete', $this->channel))
            ->delete(route('channels.destroy', $this->channel), ['name' => $name]);
    }

    /** SC-11・SD-08: 入口は SC-05 の「削除」。確認の画面に、やめるとチャンネルの名前の入力欄がある */
    public function test_削除確認の画面に説明と名前の入力欄とやめるがある(): void
    {
        $this->actingAs($this->me)->get(route('channels.show', $this->channel))
            ->assertSee(route('channels.delete', $this->channel), false);

        $this->actingAs($this->me)->get(route('channels.delete', $this->channel))
            ->assertOk()
            ->assertSee('チャンネル削除確認')
            ->assertSee('このチャンネルを削除します')
            ->assertSee('メッセージと返信もすべて削除され、元に戻せません。')
            ->assertSee('「開発」を削除しますか？')
            ->assertSee('確認のためチャンネル名を入力してください。')
            ->assertSee('やめる')
            ->assertSee('削除する')
            // 「やめる」は SC-05 へ（何も削除しない）
            ->assertSee(route('channels.show', $this->channel).'#latest', false);
    }

    /** TP-2-13: 件数は削除済みを含めた実際の数。メッセージ＝親のない行、返信＝親のある行 */
    public function test_件数は削除済みを含む実際の数で_メッセージと返信を分けて数える(): void
    {
        $normal = Message::factory()->create(['channel_id' => $this->channel->id]);
        $deleted = Message::factory()->deleted()->create(['channel_id' => $this->channel->id]);
        Message::factory()->create(['channel_id' => $this->channel->id]);
        Message::factory()->replyTo($normal)->create();
        Message::factory()->replyTo($deleted)->deleted()->create();
        Message::factory()->replyTo($deleted)->create();
        // 他のチャンネルは数えない
        Message::factory()->create();

        $this->actingAs($this->me)->get(route('channels.delete', $this->channel))
            ->assertSee('メッセージ 3件と返信 3件も削除されます。');
    }

    public function test_メッセージがないチャンネルの件数は0件(): void
    {
        $this->actingAs($this->me)->get(route('channels.delete', $this->channel))
            ->assertSee('メッセージ 0件と返信 0件も削除されます。');
    }

    /** AC-2-4: 名前を入れて削除すると、チャンネル一覧へ戻り、サイドバーと一覧から消える */
    public function test_名前が一致すれば削除され_チャンネル一覧へ戻って_サイドバーと一覧から消える(): void
    {
        $this->destroy('開発')->assertRedirect(route('channels.index'));

        $this->assertDatabaseMissing('channels', ['id' => $this->channel->id]);
        $this->actingAs($this->me)->get(route('channels.index'))->assertOk()->assertDontSee('開発');
    }

    /** TP-2-12: 前後の空白を除いて一致すれば削除される */
    public function test_前後の空白を除いて一致すれば削除される(): void
    {
        $this->destroy("　 開発 \n")->assertRedirect(route('channels.index'));

        $this->assertDatabaseMissing('channels', ['id' => $this->channel->id]);
    }

    /** AC-2-4・TP-2-12・E-10: 名前が違うとエラーで、何も消えず確認画面に戻る */
    public function test_名前が違う_空のときはエラーで何も消えない(): void
    {
        foreach (['開発チーム', '', '   ', 'かいはつ'] as $wrong) {
            $this->destroy($wrong)
                ->assertRedirect(route('channels.delete', $this->channel))
                ->assertSessionHasErrors(['name' => 'チャンネル名が一致しません']);
        }

        // 名前の入力が無いリクエストも同じ
        $this->actingAs($this->me)->from(route('channels.delete', $this->channel))
            ->delete(route('channels.destroy', $this->channel))
            ->assertSessionHasErrors(['name' => 'チャンネル名が一致しません']);

        $this->assertDatabaseHas('channels', ['id' => $this->channel->id]);
    }

    /** TP-2-12・SD-11: 完全一致。英字の大文字小文字も区別する */
    public function test_英字の大文字小文字が違うと一致しない(): void
    {
        $channel = Channel::factory()->create(['created_by' => $this->me->id, 'name' => 'Dev']);

        $this->actingAs($this->me)->from(route('channels.delete', $channel))
            ->delete(route('channels.destroy', $channel), ['name' => 'dev'])
            ->assertSessionHasErrors(['name' => 'チャンネル名が一致しません']);

        $this->assertDatabaseHas('channels', ['id' => $channel->id]);
    }

    /** E-10: エラーで戻った確認画面に、メッセージが出る */
    public function test_エラーで戻った確認画面に文言が出る(): void
    {
        $this->destroy('違う');

        $this->actingAs($this->me)->get(route('channels.delete', $this->channel))
            ->assertSee('チャンネル名が一致しません')
            ->assertSee('違う');
    }

    /** TP-2-14: メッセージ・返信・メンバーの対応も一緒に消え、他のチャンネルは残る */
    public function test_削除するとメッセージ_返信_メンバーの対応も一緒に消える(): void
    {
        $private = Channel::factory()->private()->create(['created_by' => $this->me->id, 'name' => '秘密']);
        $private->members()->attach($this->me->id);
        $parent = Message::factory()->create(['channel_id' => $private->id]);
        Message::factory()->replyTo($parent)->create();
        Message::factory()->deleted()->create(['channel_id' => $private->id]);

        $keep = Message::factory()->create();
        $keepChannelId = $keep->channel_id;

        $this->actingAs($this->me)->from(route('channels.delete', $private))
            ->delete(route('channels.destroy', $private), ['name' => '秘密'])
            ->assertRedirect(route('channels.index'));

        $this->assertDatabaseMissing('channels', ['id' => $private->id]);
        $this->assertSame(0, DB::table('messages')->where('channel_id', $private->id)->count());
        $this->assertSame(0, DB::table('channel_user')->where('channel_id', $private->id)->count());
        // 他のチャンネルとそのメッセージは残る
        $this->assertDatabaseHas('channels', ['id' => $keepChannelId]);
        $this->assertDatabaseHas('messages', ['id' => $keep->id]);
    }

    /** TP-2-14: 削除したあとの url は 404 */
    public function test_削除したあとのurlは404になる(): void
    {
        $this->destroy('開発');

        $this->actingAs($this->me)->get(route('channels.show', $this->channel))
            ->assertNotFound()
            ->assertSee('ページが見つかりません');
    }

    /** 回帰: 初期データのチャンネルを消しても、他のチャンネル・メッセージは残る */
    public function test_初期データの開発を削除しても他のチャンネルは残る(): void
    {
        $this->seed();
        $sato = User::findOrFail(1);

        $this->actingAs($sato)->from(route('channels.delete', 2))
            ->delete(route('channels.destroy', 2), ['name' => '開発'])
            ->assertRedirect(route('channels.index'));

        $this->assertSame(0, Message::withTrashed()->where('channel_id', 2)->count());
        // 初期データの4つのうち、開発（ID 2）だけが消える（setUp で作ったチャンネルは数えない）
        $this->assertDatabaseMissing('channels', ['id' => 2]);
        foreach ([1, 3, 4] as $id) {
            $this->assertDatabaseHas('channels', ['id' => $id]);
        }
        $this->assertGreaterThan(0, Message::where('channel_id', 1)->count());
    }
}
