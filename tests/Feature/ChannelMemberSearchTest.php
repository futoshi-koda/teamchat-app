<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * プライベートチャンネルのメンバーの追加・外しと、検索結果の関係のテスト（実装単位3から引き継いだ「検索」の部分）。
 * docs/design/acceptance.md TP-3-06・TP-3-07・TP-6-13、features.md F-23、questions.md Q-15・Q-16・Q-31。
 */
class ChannelMemberSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private User $member;

    private Channel $channel;

    private Message $message;

    protected function setUp(): void
    {
        parent::setUp();

        $this->creator = User::factory()->create();
        $this->member = User::factory()->create(['name' => '高橋 健']);
        $this->channel = Channel::factory()->private()->create(['name' => '採用', 'created_by' => $this->creator->id]);
        $this->channel->members()->attach($this->creator->id);

        // 追加より前のメッセージ（作成者が書いた）
        $this->message = Message::factory()->create([
            'channel_id' => $this->channel->id,
            'user_id' => $this->creator->id,
            'body' => '面談の日程、リリース週は避けたい',
            'created_at' => now()->subWeek(),
        ]);
    }

    private function hits(User $as, string $q = 'リリース'): bool
    {
        $response = $this->actingAs($as)->get(route('search', ['q' => $q]))->assertOk();
        $found = str_contains($response->getContent(), 'href="'.route('messages.show', $this->message).'"');

        // 見つからないときは、件数にも出ない（0件の表示）
        if (! $found) {
            $response->assertSee('に一致するメッセージはありません');
            $response->assertDontSee('の検索結果');
        }

        return $found;
    }

    public function test_メンバーでない人は_検索に出ない(): void
    {
        $this->assertTrue($this->hits($this->creator));
        $this->assertFalse($this->hits($this->member));
    }

    public function test_追加された人は_追加前のメッセージも検索に出る(): void
    {
        $this->actingAs($this->creator)
            ->post(route('channels.members.store', $this->channel), ['member' => '高橋 健'])
            ->assertRedirect(route('channels.members.index', $this->channel));

        $this->assertTrue($this->hits($this->member));
    }

    public function test_外された人は検索から消え_書いたメッセージは残り_再び追加されればまた出る(): void
    {
        $this->channel->members()->attach($this->member->id);
        $mine = Message::factory()->create([
            'channel_id' => $this->channel->id,
            'user_id' => $this->member->id,
            'body' => '私が書いたリリースの話',
            'created_at' => now()->subDay(),
        ]);
        $this->assertTrue($this->hits($this->member));

        $this->actingAs($this->creator)
            ->delete(route('channels.members.destroy', [$this->channel, $this->member]))
            ->assertRedirect(route('channels.members.index', $this->channel));

        // 外された人には、自分が書いたものも含めて出ない
        $response = $this->actingAs($this->member)->get(route('search', ['q' => 'リリース']))->assertOk();
        $response->assertSee('に一致するメッセージはありません');
        $response->assertDontSee('href="'.route('messages.show', $mine).'"', false);
        // メッセージ自体は残っていて、ほかのメンバーには出る
        $this->assertDatabaseHas('messages', ['id' => $mine->id, 'body' => '私が書いたリリースの話']);
        $this->assertTrue($this->hits($this->creator));

        // 再び追加されれば、また出る
        $this->channel->members()->attach($this->member->id);
        $response = $this->actingAs($this->member)->get(route('search', ['q' => 'リリース']))->assertOk();
        $response->assertSee('「リリース」の検索結果　2件');
        $response->assertSee('href="'.route('messages.show', $mine).'"', false);
    }

    public function test_外された人が結果の行の_ur_lを直接開いても_404(): void
    {
        $this->channel->members()->attach($this->member->id);
        $this->channel->members()->detach($this->member->id);

        $this->actingAs($this->member)->get(route('messages.show', $this->message))->assertNotFound();
    }
}
