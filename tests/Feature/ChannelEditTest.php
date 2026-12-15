<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * チャンネル編集（SC-07 / F-10）のテスト。
 * docs/design/acceptance.md TP-2-03・TP-2-05・TP-2-06・TP-2-08、screens.md SD-01・SD-11、questions.md R-03・R-04。
 */
class ChannelEditTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create();
    }

    private function mine(array $attributes = []): Channel
    {
        return Channel::factory()->create(array_merge(['created_by' => $this->me->id, 'name' => '開発', 'description' => '開発に関する相談'], $attributes));
    }

    /** TP-2-08: 公開範囲を選ぶ欄はなく、注記が公開で出る */
    public function test_編集画面にいまの値が入り_公開範囲の欄はなく_公開の注記が出る(): void
    {
        $channel = $this->mine();

        $this->actingAs($this->me)->get(route('channels.edit', $channel))
            ->assertOk()
            ->assertSee('チャンネルを編集する')
            ->assertSee('value="開発"', false)
            ->assertSee('開発に関する相談')
            ->assertSee('公開チャンネルです。公開範囲はあとから変更できません。')
            ->assertDontSee('name="visibility"', false)
            ->assertSee('保存する')
            // キャンセルはチャンネル（SC-05）へ（SD-01）
            ->assertSee(route('channels.show', $channel).'#latest', false);
    }

    /** TP-2-08・SD-11 */
    public function test_プライベートでは_注記がプライベートの文言になる(): void
    {
        $channel = $this->mine(['visibility' => Channel::PRIVATE]);
        $channel->members()->attach($this->me->id);

        $this->actingAs($this->me)->get(route('channels.edit', $channel))
            ->assertSee('プライベートチャンネルです。公開範囲はあとから変更できません。')
            ->assertDontSee('公開チャンネルです。');
    }

    /** TP-2-08: 名前と説明が変わり、チャンネルの画面へ移る */
    public function test_保存すると名前と説明が変わり_チャンネルの画面へ移る(): void
    {
        $channel = $this->mine();

        $this->actingAs($this->me)
            ->put(route('channels.update', $channel), ['name' => '開発チーム', 'description' => '新しい説明'])
            ->assertRedirect(route('channels.show', $channel).'#latest');

        $channel->refresh();
        $this->assertSame('開発チーム', $channel->name);
        $this->assertSame('新しい説明', $channel->description);
    }

    /** Q-11: 説明を空にして保存できる */
    public function test_説明を空にして保存できる(): void
    {
        $channel = $this->mine();

        $this->actingAs($this->me)->put(route('channels.update', $channel), ['name' => '開発', 'description' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($channel->refresh()->description);
    }

    /** F-10・R-04: 公開範囲と作成者は、リクエストで送られても変わらない */
    public function test_公開範囲と作成者は変わらない(): void
    {
        $channel = $this->mine();
        $other = User::factory()->create();

        $this->actingAs($this->me)->put(route('channels.update', $channel), [
            'name' => '開発', 'visibility' => 'private', 'created_by' => $other->id,
        ]);

        $channel->refresh();
        $this->assertSame('public', $channel->visibility);
        $this->assertSame($this->me->id, $channel->created_by);
    }

    /** TP-2-06: 編集では自分自身を数えない */
    public function test_名前を変えずに保存しても_自分自身とは重複しない(): void
    {
        $channel = $this->mine();

        $this->actingAs($this->me)->put(route('channels.update', $channel), ['name' => '開発', 'description' => '説明だけ変える'])
            ->assertSessionHasNoErrors();

        // 大文字小文字だけ変えるのも、自分自身とは重複しない
        $this->actingAs($this->me)->put(route('channels.update', $this->mine(['name' => 'Dev'])), ['name' => 'dev'])
            ->assertSessionHasNoErrors();
    }

    /** TP-2-06: 他のチャンネルと同じ名前には変えられない */
    public function test_他の見えるチャンネルと同じ名前には変えられない(): void
    {
        $channel = $this->mine(['name' => '開発']);
        Channel::factory()->create(['name' => '雑談']);

        $this->actingAs($this->me)->from(route('channels.edit', $channel))
            ->put(route('channels.update', $channel), ['name' => ' 雑談 ', 'description' => ''])
            ->assertRedirect(route('channels.edit', $channel))
            ->assertSessionHasErrors(['name' => '同じ名前のチャンネルがすでにあります']);

        $this->assertSame('開発', $channel->refresh()->name);
    }

    /** TP-2-07: 見えないプライベートと同じ名前には変えられる */
    public function test_見えないプライベートと同じ名前には変えられる(): void
    {
        $channel = $this->mine();
        Channel::factory()->private()->create(['name' => '採用プロジェクト']);

        $this->actingAs($this->me)->put(route('channels.update', $channel), ['name' => '採用プロジェクト'])
            ->assertSessionHasNoErrors();
    }

    /** TP-2-05: 上限と空。エラーのとき編集画面へ戻り、入力値が残る */
    public function test_名前と説明の上限と空は入力エラーになり_編集画面へ戻る(): void
    {
        $channel = $this->mine();
        $url = route('channels.edit', $channel);

        $this->actingAs($this->me)->from($url)->put(route('channels.update', $channel), ['name' => ''])
            ->assertRedirect($url)
            ->assertSessionHasErrors(['name' => 'チャンネル名を入力してください']);
        $this->actingAs($this->me)->from($url)->put(route('channels.update', $channel), ['name' => str_repeat('あ', 51)])
            ->assertSessionHasErrors(['name' => 'チャンネル名は50文字以内で入力してください']);
        $this->actingAs($this->me)->from($url)->put(route('channels.update', $channel), ['name' => '開発', 'description' => str_repeat('あ', 201)])
            ->assertSessionHasErrors(['description' => '説明は200文字以内で入力してください']);
        $this->actingAs($this->me)->from($url)->put(route('channels.update', $channel), ['name' => str_repeat('あ', 50), 'description' => str_repeat('い', 200)])
            ->assertSessionHasNoErrors();

        $this->assertSame(str_repeat('あ', 50), $channel->refresh()->name);
    }
}
