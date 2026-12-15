<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * チャンネルの閲覧権限とチャンネル画面（SC-05・SC-10 / F-08・F-09）のテスト。
 * docs/design/acceptance.md AC-2-3、TP-2-09〜TP-2-11、permissions-api.md PA-01、questions.md R-01・Q-09、screens.md SD-17。
 */
class ChannelAccessTest extends TestCase
{
    use RefreshDatabase;

    /** 404 の画面の中身（SC-10。上部バー・サイドバーの中身は、見ている人で変わるので見出しと補足で比べる） */
    private function assertIsNotFoundScreen($response): void
    {
        $response->assertNotFound()
            ->assertSee('ページが見つかりません')
            ->assertSee('URLを確認するか、チャンネル一覧から探してください')
            ->assertSee('チャンネル一覧を見る');
    }

    /** TP-2-11 */
    public function test_公開は_ログインした人なら誰でも見られる(): void
    {
        $channel = Channel::factory()->create(['name' => '誰でも', 'description' => '誰でも読み書きできます']);

        $this->actingAs(User::factory()->create())
            ->get(route('channels.show', $channel))
            ->assertOk()
            ->assertSee('誰でも')
            ->assertSee('公開')
            ->assertSee('誰でも読み書きできます');
    }

    /** TP-2-11 */
    public function test_プライベートは_作成者とメンバーだけが見られる(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();
        $channel = Channel::factory()->private()->create(['created_by' => $creator->id]);
        $channel->members()->attach([$creator->id, $member->id]);

        $this->actingAs($creator)->get(route('channels.show', $channel))->assertOk()->assertSee('プライベート');
        $this->actingAs($member)->get(route('channels.show', $channel))->assertOk();
    }

    /** AC-2-3・TP-2-10 */
    public function test_見られないプライベートのurlは_存在しないurlと同じ404になる(): void
    {
        $this->seed();
        $takahashi = User::findOrFail(3);

        $notVisible = $this->actingAs($takahashi)->get('/channels/4');
        $notExist = $this->actingAs($takahashi)->get('/channels/9999');

        $this->assertIsNotFoundScreen($notVisible);
        $this->assertIsNotFoundScreen($notExist);
        // 文言も表示も完全に同じ（存在が分からない）
        $this->assertSame($notExist->getContent(), $notVisible->getContent());
        $notVisible->assertDontSee('権限')->assertDontSee('非公開');
    }

    /** TP-2-10: 配下の URL（編集・削除確認・更新・削除）も同じ 404 */
    public function test_見られないプライベートの配下のurlも同じ404になる(): void
    {
        $other = User::factory()->create();
        $channel = Channel::factory()->private()->create(['created_by' => $other->id]);
        $channel->members()->attach($other->id);
        $me = User::factory()->create();

        $expected = $this->actingAs($me)->get('/channels/9999')->getContent();

        foreach ([
            ['get', route('channels.edit', $channel)],
            ['get', route('channels.delete', $channel)],
            ['put', route('channels.update', $channel)],
            ['delete', route('channels.destroy', $channel)],
        ] as [$method, $url]) {
            $response = $this->actingAs($me)->{$method}($url, ['name' => 'x']);
            $this->assertIsNotFoundScreen($response);
            $this->assertSame($expected, $response->getContent(), "{$method} {$url}");
        }

        $this->assertDatabaseHas('channels', ['id' => $channel->id]);
    }

    /** TP-2-10: メンバーから外された人は見られなくなる（Q-16） */
    public function test_メンバーから外されると見られなくなる(): void
    {
        $creator = User::factory()->create();
        $removed = User::factory()->create();
        $channel = Channel::factory()->private()->create(['created_by' => $creator->id]);
        $channel->members()->attach([$creator->id, $removed->id]);

        $this->actingAs($removed)->get(route('channels.show', $channel))->assertOk();

        $channel->members()->detach($removed->id);

        $this->assertIsNotFoundScreen($this->actingAs($removed)->get(route('channels.show', $channel)));
    }

    /** `{channel}` は数字だけ。'1abc' を 1 と読む DB の挙動で、別のチャンネルが開かないこと */
    public function test_数字でないchannelは404で_先頭の数字のチャンネルが開かない(): void
    {
        $channel = Channel::factory()->create();
        $me = User::factory()->create();

        $this->assertIsNotFoundScreen($this->actingAs($me)->get('/channels/'.$channel->id.'abc'));
        $this->assertIsNotFoundScreen($this->actingAs($me)->get('/channels/abc'));
    }

    /** TP-2-09 */
    public function test_作成者以外には編集と削除のボタンが出ず_urlを直接開いても404になる(): void
    {
        $creator = User::factory()->create();
        $other = User::factory()->create();
        $channel = Channel::factory()->create(['created_by' => $creator->id, 'name' => '作成者のもの']);

        $this->actingAs($other)->get(route('channels.show', $channel))
            ->assertOk()
            ->assertDontSee(route('channels.edit', $channel), false)
            ->assertDontSee(route('channels.delete', $channel), false);

        $this->assertIsNotFoundScreen($this->actingAs($other)->get(route('channels.edit', $channel)));
        $this->assertIsNotFoundScreen($this->actingAs($other)->get(route('channels.delete', $channel)));
        $this->assertIsNotFoundScreen($this->actingAs($other)->put(route('channels.update', $channel), ['name' => '乗っ取り']));
        $this->assertIsNotFoundScreen($this->actingAs($other)->delete(route('channels.destroy', $channel), ['name' => '作成者のもの']));

        $this->assertDatabaseHas('channels', ['id' => $channel->id, 'name' => '作成者のもの']);
    }

    /** PA-01: 作成者以外は、入力が不正でも入力エラーにならず 404（権限の確認が入力チェックより先） */
    public function test_作成者以外の更新は入力が不正でも入力エラーにならず404になる(): void
    {
        $creator = User::factory()->create();
        $other = User::factory()->create();
        $channel = Channel::factory()->create(['created_by' => $creator->id, 'name' => '作成者のもの']);
        Channel::factory()->create(['name' => '雑談']);

        foreach (['', str_repeat('あ', 51), '雑談'] as $name) {
            $response = $this->actingAs($other)->from(route('channels.edit', $channel))
                ->put(route('channels.update', $channel), ['name' => $name]);

            $this->assertIsNotFoundScreen($response);
            $response->assertSessionHasNoErrors();
        }
    }

    /** PA-01: 存在しない url や数字でない channel は、GET 以外でも 405 ではなく同じ 404 画面 */
    public function test_存在しないurlは_get以外のメソッドでも同じ404になる(): void
    {
        $me = User::factory()->create();
        $channel = Channel::factory()->create(['created_by' => $me->id]);
        $expected = $this->actingAs($me)->get('/no-such-page')->getContent();

        foreach ([
            ['post', '/no-such-page'],
            ['delete', '/channels/abc'],
            ['put', '/channels/abc'],
            ['put', '/channels/create'],
            ['delete', '/channels/'.$channel->id.'/edit'],
        ] as [$method, $url]) {
            $response = $this->actingAs($me)->{$method}($url);
            $this->assertIsNotFoundScreen($response);
            $this->assertSame($expected, $response->getContent(), "{$method} {$url}");
        }

        $this->assertDatabaseHas('channels', ['id' => $channel->id]);
    }

    /** SC-10: 404 の画面は、ログインしていない人に描いても落ちない（上部バーはユーザーがいるときだけ） */
    public function test_404の画面は未ログインでも描ける(): void
    {
        $this->assertGuest();

        $html = view('errors.404')->render();

        $this->assertStringContainsString('ページが見つかりません', $html);
        $this->assertStringNotContainsString('ログアウト', $html);
    }

    /** F-08・SC-05: 作成者には編集と削除が出る */
    public function test_作成者には編集と削除のボタンが出る(): void
    {
        $creator = User::factory()->create();
        $channel = Channel::factory()->create(['created_by' => $creator->id]);

        $this->actingAs($creator)->get(route('channels.show', $channel))
            ->assertOk()
            ->assertSee(route('channels.edit', $channel), false)
            ->assertSee(route('channels.delete', $channel), false);
    }

    /** TP-2-03: 説明が空ならヘッダーに何も出ない */
    public function test_説明が空のときはヘッダーに何も出ない(): void
    {
        $channel = Channel::factory()->create(['description' => null]);

        $this->actingAs(User::factory()->create())->get(route('channels.show', $channel))
            ->assertOk()
            ->assertDontSee('ch-head__desc', false);
    }

    /** SC-10: ログイン済みの人が存在しない url を開くと、上部バー・サイドバーつきの 404 */
    public function test_404の画面は上部バーとサイドバーつきで_選択中のチャンネルがない(): void
    {
        Channel::factory()->create(['name' => 'サイドバーに出る']);

        $response = $this->actingAs(User::factory()->create(['name' => '鈴木 花子']))->get('/no-such-page');

        $this->assertIsNotFoundScreen($response);
        $response->assertSee('鈴木 花子')->assertSee('サイドバーに出る')->assertDontSee('is-selected', false);
    }

    /** SC-10: 作成者でない人の404でも、サイドバーは選択中なし（存在しない URL の404と本文が同じ。PA-01） */
    public function test_作成者以外の404は_サイドバーに選択中のチャンネルが出ず_存在しないurlと本文が同じになる(): void
    {
        $creator = User::factory()->create();
        $other = User::factory()->create();
        $channel = Channel::factory()->create(['created_by' => $creator->id]);

        $this->actingAs($other)->get(route('channels.show', $channel))->assertOk()->assertSee('is-selected', false);

        $missing = $this->actingAs($other)->get('/channels/999999');
        foreach ([
            $this->actingAs($other)->get(route('channels.edit', $channel)),
            $this->actingAs($other)->get(route('channels.delete', $channel)),
            $this->actingAs($other)->put(route('channels.update', $channel), ['name' => '乗っ取り']),
            $this->actingAs($other)->delete(route('channels.destroy', $channel), ['name' => $channel->name]),
        ] as $response) {
            $this->assertIsNotFoundScreen($response);
            $response->assertDontSee('is-selected', false);
            $this->assertSame($missing->getContent(), $response->getContent());
        }
    }

    /** 未ログインは、404 ではなくログイン画面へ（F-04、PA-05） */
    public function test_未ログインでチャンネルのurlを開くとログイン画面へ送られる(): void
    {
        $channel = Channel::factory()->private()->create();

        $this->get(route('channels.show', $channel))->assertRedirect(route('login'));
        $this->get('/channels/9999')->assertRedirect(route('login'));
        $this->get(route('channels.edit', $channel))->assertRedirect(route('login'));
    }
}
