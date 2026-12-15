<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * チャンネル作成（SC-04 / F-07）のテスト。
 * docs/design/acceptance.md AC-2-1・AC-2-2、TP-2-03〜TP-2-07、screens.md 4-3・SD-20・SD-26、questions.md R-03・Q-10。
 */
class ChannelCreateTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create();
    }

    /** @param  array<string, string>  $overrides */
    private function create(array $overrides = [])
    {
        return $this->actingAs($this->me)
            ->from(route('channels.create'))
            ->post(route('channels.store'), array_merge(['name' => '新しい', 'description' => '', 'visibility' => 'public'], $overrides));
    }

    public function test_作成画面に名前と説明と公開範囲の欄があり_公開範囲の初期は公開(): void
    {
        $this->actingAs($this->me)->get(route('channels.create'))
            ->assertOk()
            ->assertSee('チャンネルを作る')
            ->assertSee('チャンネル名')
            ->assertSee('何について話す場所かを短く書きます。')
            ->assertSee('<input type="radio" name="visibility" value="public" checked>', false)
            ->assertSee('0 / 50')
            ->assertSee('0 / 200')
            ->assertSee('作成する');
    }

    /** `/channels/create` が `{channel}` に取られない */
    public function test_channels_createは作成画面で_チャンネルの_idとして扱われない(): void
    {
        $this->actingAs($this->me)->get('/channels/create')->assertOk()->assertSee('作成する');
    }

    /** AC-2-1・TP-2-04: 作ったチャンネルの画面が開き、サイドバーの一番下に加わる */
    public function test_作成すると作ったチャンネルの画面へ移り_サイドバーの一番下に加わる(): void
    {
        Channel::factory()->create(['name' => '既存', 'created_at' => '2026-08-12 09:00:00']);

        $response = $this->create(['name' => '新しいチャンネル']);

        $channel = Channel::where('name', '新しいチャンネル')->firstOrFail();
        $response->assertRedirect(route('channels.show', $channel).'#latest');
        $this->assertSame($this->me->id, $channel->created_by);

        $this->actingAs($this->me)->get(route('channels.show', $channel))
            ->assertOk()
            ->assertSeeInOrder(['既存', '新しいチャンネル', 'チャンネル一覧を見る']);
    }

    /** TP-2-04 */
    public function test_プライベートを作ると作成者が自動でメンバーになり_見られる(): void
    {
        $this->create(['name' => '秘密', 'visibility' => 'private'])->assertRedirect();

        $channel = Channel::where('name', '秘密')->firstOrFail();
        $this->assertTrue($channel->isPrivate());
        $this->assertSame([$this->me->id], $channel->members()->pluck('users.id')->all());
        $this->actingAs($this->me)->get(route('channels.show', $channel))->assertOk()->assertSee('プライベート');
    }

    /** DD-03: 公開チャンネルはメンバーの行を持たない */
    public function test_公開を作ってもメンバーの行は作られない(): void
    {
        $this->create(['name' => '公開の新規']);

        $this->assertSame(0, DB::table('channel_user')->count());
    }

    /** TP-2-03 */
    public function test_説明は任意で_空なら_nullで保存し_ヘッダーに何も出ない(): void
    {
        $this->create(['name' => '説明なし', 'description' => '']);

        $channel = Channel::where('name', '説明なし')->firstOrFail();
        $this->assertNull($channel->description);
        $this->actingAs($this->me)->get(route('channels.show', $channel))->assertDontSee('ch-head__desc', false);
    }

    /** TP-2-03・SD-20 */
    public function test_説明の改行は空白1つに置き換わる(): void
    {
        $this->create(['name' => '改行', 'description' => "一行目\r\n二行目\n三行目"]);

        $this->assertSame('一行目 二行目 三行目', Channel::where('name', '改行')->firstOrFail()->description);
    }

    public function test_名前と説明の前後の空白は取り除いて保存する(): void
    {
        $this->create(['name' => "　 前後 \n", 'description' => " 説明\t "]);

        $channel = Channel::firstOrFail();
        $this->assertSame('前後', $channel->name);
        $this->assertSame('説明', $channel->description);
    }

    /** SD-26: 画面の外から欠けた・不正な公開範囲が来ても、エラーにせず公開として作る */
    public function test_公開範囲が欠けた_不正な値のときは公開として作る(): void
    {
        $this->create(['name' => '不正', 'visibility' => 'secret'])->assertSessionHasNoErrors();
        $this->actingAs($this->me)->post(route('channels.store'), ['name' => '欠け'])->assertSessionHasNoErrors();

        $this->assertSame('public', Channel::where('name', '不正')->firstOrFail()->visibility);
        $this->assertSame('public', Channel::where('name', '欠け')->firstOrFail()->visibility);
    }

    /** TP-2-05 */
    public function test_名前50文字_説明200文字ちょうどで作れる(): void
    {
        $this->create(['name' => str_repeat('あ', 50), 'description' => str_repeat('い', 200)])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('channels', ['name' => str_repeat('あ', 50)]);
    }

    /** TP-2-05 */
    public function test_名前51文字_説明201文字はエラーになる(): void
    {
        $this->create(['name' => str_repeat('あ', 51), 'description' => str_repeat('い', 201)])
            ->assertRedirect(route('channels.create'))
            ->assertSessionHasErrors([
                'name' => 'チャンネル名は50文字以内で入力してください',
                'description' => '説明は200文字以内で入力してください',
            ]);

        $this->assertSame(0, Channel::count());
    }

    /** TP-2-05: 絵文字は1文字と数える（SD-20） */
    public function test_名前は絵文字を1文字と数える(): void
    {
        $this->create(['name' => str_repeat('😀', 50)])->assertSessionHasNoErrors();
    }

    /** TP-2-05 */
    public function test_名前が空_空白だけのときはエラーになる(): void
    {
        $this->create(['name' => ''])->assertSessionHasErrors(['name' => 'チャンネル名を入力してください']);
        $this->create(['name' => "  \u{3000}\t\n"])->assertSessionHasErrors(['name' => 'チャンネル名を入力してください']);

        $this->assertSame(0, Channel::count());
    }

    /** F-27: エラーで戻ったとき、入力した値と公開範囲が残る */
    public function test_エラーで戻ったとき_入力値と公開範囲が残る(): void
    {
        $this->create(['name' => str_repeat('あ', 51), 'description' => '残る説明', 'visibility' => 'private']);

        $this->actingAs($this->me)->get(route('channels.create'))
            ->assertSee('残る説明')
            ->assertSee('<input type="radio" name="visibility" value="private" checked>', false);
    }

    /** AC-2-2・TP-2-06 */
    public function test_見えているチャンネルと同じ名前では作れない(): void
    {
        Channel::factory()->create(['name' => '開発']);

        $this->create(['name' => '開発'])
            ->assertRedirect(route('channels.create'))
            ->assertSessionHasErrors(['name' => '同じ名前のチャンネルがすでにあります']);

        $this->assertSame(1, Channel::count());
    }

    /** TP-2-06: 前後の空白は無視・英字の大文字小文字は同じ・全角半角は区別 */
    public function test_重複の判定は_空白と英字の大文字小文字を無視し_全角半角は区別する(): void
    {
        Channel::factory()->create(['name' => 'Dev Team']);

        $this->create(['name' => '  dev team  '])->assertSessionHasErrors(['name' => '同じ名前のチャンネルがすでにあります']);
        $this->create(['name' => 'DEV TEAM'])->assertSessionHasErrors(['name' => '同じ名前のチャンネルがすでにあります']);
        // 全角は別の文字
        $this->create(['name' => 'ＤＥＶ ＴＥＡＭ'])->assertSessionHasNoErrors();
    }

    /** TP-2-06: 自分が見られるプライベートとの重複も弾く */
    public function test_メンバーになっているプライベートと同じ名前でも作れない(): void
    {
        $private = Channel::factory()->private()->create(['name' => '秘密の相談']);
        $private->members()->attach($this->me->id);

        $this->create(['name' => '秘密の相談'])->assertSessionHasErrors(['name' => '同じ名前のチャンネルがすでにあります']);
    }

    /** TP-2-07: 見えない他人のプライベートと同じ名前でも作れ、エラーから存在が分からない */
    public function test_見えないプライベートと同じ名前でも作れる(): void
    {
        Channel::factory()->private()->create(['name' => '採用プロジェクト']);

        $this->create(['name' => '採用プロジェクト'])->assertSessionHasNoErrors();

        $this->assertSame(2, Channel::where('name', '採用プロジェクト')->count());
    }

    public function test_未ログインでは作れずログイン画面へ送られる(): void
    {
        $this->post(route('channels.store'), ['name' => 'x'])->assertRedirect(route('login'));
        $this->get(route('channels.create'))->assertRedirect(route('login'));

        $this->assertSame(0, Channel::count());
    }
}
