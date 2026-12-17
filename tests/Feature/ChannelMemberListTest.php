<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * メンバー管理の画面（SC-08 / F-12）と、開ける人のテスト。
 * docs/design/acceptance.md AC-3-4、TP-3-01・TP-3-08（画面の部分）・TP-3-09・TP-3-10、
 * permissions-api.md PA-01・PA-13・1-3（△2）、screens.md SD-18・SD-28。
 */
class ChannelMemberListTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private User $member;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        // 作成者の ID を、メンバーより大きくしておく（作成者が先頭に出ることを確かめるため）
        $this->member = User::factory()->create(['name' => '鈴木 花子', 'email' => 'suzuki@example.com']);
        $this->creator = User::factory()->create(['name' => '佐藤 太郎', 'email' => 'sato@example.com']);
        $this->channel = Channel::factory()->private()->create([
            'name' => '採用プロジェクト',
            'description' => '採用まわりの進行',
            'created_by' => $this->creator->id,
        ]);
        $this->channel->members()->attach([$this->creator->id, $this->member->id]);
    }

    private function assertIsNotFoundScreen($response): void
    {
        $response->assertNotFound()
            ->assertSee('ページが見つかりません')
            ->assertSee('URLを確認するか、チャンネル一覧から探してください');
    }

    /** TP-3-01・SD-28 ①②: 人数・氏名・メールアドレス・作成者の印が出て、作成者が先頭に並ぶ */
    public function test_メンバー一覧に人数と氏名とメールアドレスと作成者の印が出る(): void
    {
        $this->actingAs($this->creator)->get(route('channels.members.index', $this->channel))
            ->assertOk()
            ->assertSee('採用プロジェクト')
            ->assertSee('プライベート')
            ->assertSee('採用まわりの進行　·　追加された人だけが読み書きできます。')
            ->assertSee('メンバー　2人')
            ->assertSeeInOrder(['佐藤 太郎', '作成者', 'sato@example.com', '鈴木 花子', 'suzuki@example.com'])
            ->assertSee(route('channels.show', $this->channel).'#latest', false);
    }

    /** SD-28 ②: 説明がなければ、副行は後半の文だけ */
    public function test_説明がないときの副行は後半の文だけになる(): void
    {
        $this->channel->update(['description' => null]);

        $this->actingAs($this->creator)->get(route('channels.members.index', $this->channel))
            ->assertOk()
            ->assertSee('追加された人だけが読み書きできます。')
            ->assertDontSee('　·　追加された人だけが', false);
    }

    /** AC-3-4・TP-3-08: 作成者の行は「外す」が押せず、横に「作成者は外せません」。ほかの人には外すフォームがある */
    public function test_作成者の行は外せない状態で_ほかの人の行には外すボタンがある(): void
    {
        $html = $this->actingAs($this->creator)->get(route('channels.members.index', $this->channel))
            ->assertOk()
            ->assertSee(route('channels.members.destroy', [$this->channel, $this->member]), false)
            ->assertDontSee(route('channels.members.destroy', [$this->channel, $this->creator]), false)
            ->getContent();

        // 行ごとに切り分ける（先頭は行より前の部分）。メンバーは、作成者・メンバーの順に並ぶ
        $rows = array_slice(explode('<div class="row">', $html), 1);
        $this->assertCount(2, $rows);
        [$creatorRow, $memberRow] = $rows;

        // 作成者の行: 理由の文言と、disabled の「外す」。外すフォームはない
        $this->assertStringContainsString('sato@example.com', $creatorRow);
        $this->assertStringContainsString('作成者は外せません', $creatorRow);
        $this->assertMatchesRegularExpression('/<button[^>]*\bdisabled\b[^>]*>外す<\/button>/', $creatorRow);
        $this->assertStringNotContainsString('<form', $creatorRow);

        // ほかの人の行: 押せる「外す」だけ
        $this->assertStringContainsString('suzuki@example.com', $memberRow);
        $this->assertStringNotContainsString('disabled', $memberRow);
        $this->assertStringNotContainsString('作成者は外せません', $memberRow);
        $this->assertStringContainsString('>外す</button>', $memberRow);
    }

    /** TP-3-09: 作成者以外のメンバー・メンバーでない人は 404（存在しないURLと同じ画面） */
    public function test_作成者以外はメンバーでも他人でも404になる(): void
    {
        $stranger = User::factory()->create();

        $notExist = $this->actingAs($stranger)->get('/channels/9999/members');

        foreach ([$this->member, $stranger] as $user) {
            $response = $this->actingAs($user)->get(route('channels.members.index', $this->channel));
            $this->assertIsNotFoundScreen($response);
        }

        // 見られない人（他人）の404は、存在しないチャンネルの404と、文言も表示も同じ
        $other = $this->actingAs($stranger)->get(route('channels.members.index', $this->channel));
        $this->assertSame($notExist->getContent(), $other->getContent());
    }

    /** TP-3-09・F-12: 公開チャンネルにはメンバーの画面がなく、作成者でも 404 */
    public function test_公開チャンネルのメンバー画面は作成者でも404になる(): void
    {
        $public = Channel::factory()->create(['created_by' => $this->creator->id]);

        $this->assertIsNotFoundScreen(
            $this->actingAs($this->creator)->get(route('channels.members.index', $public))
        );
    }

    /** F-04: 未ログインはログイン画面へ */
    public function test_未ログインはログイン画面へ送られる(): void
    {
        $this->get(route('channels.members.index', $this->channel))->assertRedirect(route('login'));
    }

    /** TP-3-10・SD-18: 入口はチャンネル一覧の「メンバー」だけ。チャンネル画面には出ない */
    public function test_入口はチャンネル一覧だけで_チャンネル画面にはない(): void
    {
        $url = route('channels.members.index', $this->channel);

        $this->actingAs($this->creator)->get(route('channels.index'))->assertOk()->assertSee($url, false);
        $this->actingAs($this->creator)->get(route('channels.show', $this->channel))->assertOk()->assertDontSee($url, false);
        // メンバー画面のサイドバーは、このチャンネルを選択中にする（SD-28 ⑤）
        $other = Channel::factory()->create(['name' => '別の公開', 'created_by' => $this->creator->id]);
        $html = $this->actingAs($this->creator)->get($url)->assertOk()->getContent();
        preg_match_all('/<a class="[^"]*\bis-selected\b[^"]*" href="([^"]*)"/', $html, $selected);
        $this->assertSame([route('channels.show', $this->channel).'#latest'], $selected[1]);
        $this->assertStringContainsString(route('channels.show', $other), $html); // ほかのチャンネルもサイドバーにはある
    }
}
