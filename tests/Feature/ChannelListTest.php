<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * サイドバーとチャンネル一覧（SC-03 / F-05・F-06）のテスト。
 * docs/design/acceptance.md AC-2-3、TP-2-01・TP-2-02・TP-2-15、screens.md 3-1・SD-25。
 */
class ChannelListTest extends TestCase
{
    use RefreshDatabase;

    /** TP-2-01 */
    public function test_サイドバーと一覧は作成が古い順で_公開とプライベートが混ざる(): void
    {
        $me = User::factory()->create();
        $second = Channel::factory()->create(['name' => '二番目', 'created_at' => '2026-08-12 09:05:00']);
        $first = Channel::factory()->create(['name' => '一番目', 'created_at' => '2026-08-12 09:00:00']);
        $private = Channel::factory()->private()->create(['name' => '三番目', 'created_at' => '2026-08-12 09:10:00']);
        $private->members()->attach($me->id);
        // 同時刻は ID の古い順
        $tieA = Channel::factory()->create(['name' => '同時刻A', 'created_at' => '2026-08-12 09:20:00']);
        $tieB = Channel::factory()->create(['name' => '同時刻B', 'created_at' => '2026-08-12 09:20:00']);

        $response = $this->actingAs($me)->get(route('channels.index'))->assertOk();

        // サイドバーと一覧の2か所に、同じ順で出る
        $response->assertSeeInOrder(['一番目', '二番目', '三番目', '同時刻A', '同時刻B', '一番目', '二番目', '三番目', '同時刻A', '同時刻B']);
        // 公開は「#」と「公開」、プライベートは鍵（aria-label）と「プライベート」
        $response->assertSee('badge--public', false)->assertSee('badge--private', false);
        $response->assertSee('aria-label="プライベート"', false);
    }

    /** TP-2-01: 選択中の見た目。SC-03 は選択なし */
    public function test_いま開いているチャンネルだけがサイドバーで選択中になる(): void
    {
        $me = User::factory()->create();
        $open = Channel::factory()->create(['name' => '開いている', 'created_at' => '2026-08-12 09:00:00']);
        Channel::factory()->create(['name' => '開いていない', 'created_at' => '2026-08-12 09:05:00']);

        $this->actingAs($me)->get(route('channels.index'))->assertDontSee('is-selected', false);

        $html = $this->actingAs($me)->get(route('channels.show', $open))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'side-item is-selected'));
        $this->assertMatchesRegularExpression('/is-selected[^>]*>.*?開いている/su', $html);
    }

    /** F-05: サイドバーのチャンネルへの入口は #latest（PA-09）。「チャンネル一覧を見る」もある */
    public function test_サイドバーのリンクは_latestつきで_一覧へのリンクもある(): void
    {
        $channel = Channel::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('channels.index'))
            ->assertSee(route('channels.show', $channel).'#latest', false)
            ->assertSee('チャンネル一覧を見る');
    }

    /** TP-2-02 */
    public function test_編集は自分が作った行だけ_メンバーは自分が作ったプライベートの行だけに出る(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $minePublic = Channel::factory()->create(['name' => '自分の公開', 'created_by' => $me->id]);
        $minePrivate = Channel::factory()->private()->create(['name' => '自分の秘密', 'created_by' => $me->id]);
        $minePrivate->members()->attach($me->id);
        $otherPublic = Channel::factory()->create(['name' => '他人の公開', 'created_by' => $other->id]);
        $otherPrivate = Channel::factory()->private()->create(['name' => '他人の秘密', 'created_by' => $other->id]);
        $otherPrivate->members()->attach([$me->id, $other->id]);

        $response = $this->actingAs($me)->get(route('channels.index'))->assertOk();

        $response->assertSee(route('channels.edit', $minePublic), false);
        $response->assertSee(route('channels.edit', $minePrivate), false);
        $response->assertDontSee(route('channels.edit', $otherPublic), false);
        $response->assertDontSee(route('channels.edit', $otherPrivate), false);

        $response->assertSee(url('/channels/'.$minePrivate->id.'/members'), false);
        $response->assertDontSee(url('/channels/'.$minePublic->id.'/members'), false);
        $response->assertDontSee(url('/channels/'.$otherPrivate->id.'/members'), false);
    }

    /** SC-03: 行の副行は「説明　·　作成者：名前」。説明が空なら作成者だけ */
    public function test_行に説明と作成者名が出る(): void
    {
        $creator = User::factory()->create(['name' => '鈴木 花子']);
        Channel::factory()->create(['name' => '説明あり', 'description' => '全員に共有したいこと', 'created_by' => $creator->id]);
        Channel::factory()->create(['name' => '説明なし', 'description' => null, 'created_by' => $creator->id]);

        $this->actingAs(User::factory()->create())
            ->get(route('channels.index'))
            ->assertSee('全員に共有したいこと　·　作成者：鈴木 花子')
            ->assertSee('作成者：鈴木 花子');
    }

    /** TP-2-11・AC-2-3: 見られないプライベートは、サイドバーにも一覧にも出ない */
    public function test_メンバーでないプライベートは出ない(): void
    {
        $this->seed();
        $takahashi = User::findOrFail(3);

        $this->actingAs($takahashi)->get(route('channels.index'))
            ->assertOk()
            ->assertSee('全体連絡')
            ->assertSee('開発')
            ->assertSee('雑談')
            ->assertDontSee('採用プロジェクト');

        // メンバーの佐藤 太郎には出る（プライベートは鍵つき）
        $this->actingAs(User::findOrFail(1))->get(route('channels.index'))->assertSee('採用プロジェクト');
    }

    /** TP-2-15・SD-25 */
    public function test_見られるチャンネルが0件のとき_一覧は空の表示_サイドバーは文字だけが出る(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('channels.index'))->assertOk();

        // 一覧: 見出しと「チャンネルを作る」のリンク
        $response->assertSee('empty__title', false)->assertSee('チャンネルがありません');
        $response->assertSee(route('channels.create'), false);
        // サイドバー: 枠ではなく文字だけ
        $response->assertSee('<div class="side-empty">チャンネルがありません</div>', false);
    }

    /** 回帰: 「チャンネルを作る」の入口が一覧にある（0件でないとき） */
    public function test_一覧に_チャンネルを作る_のボタンがある(): void
    {
        Channel::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('channels.index'))
            ->assertSee('チャンネルを作る')
            ->assertSee(route('channels.create'), false);
    }
}
