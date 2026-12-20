<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * 検索結果の行からの移動（GET /messages/{message}）と、`hit` による目立たせ方のテスト。
 * docs/design/acceptance.md AC-6-4、TP-6-12・TP-6-15・TP-6-20、permissions-api.md 2-1（hit・位置の規則）・2-3・PA-03・PA-04・PA-10、
 * screens.md SD-05、questions.md Q-35。
 */
class SearchJumpTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->channel = Channel::factory()->create(['name' => '開発']);
    }

    private function write(string $body, ?Carbon $at = null, ?Channel $channel = null): Message
    {
        return Message::factory()->create([
            'channel_id' => ($channel ?? $this->channel)->id,
            'user_id' => User::factory()->create()->id,
            'body' => $body,
            'created_at' => $at ?? now(),
        ]);
    }

    private function replyTo(Message $parent, string $body): Message
    {
        return Message::factory()->replyTo($parent)->create([
            'user_id' => User::factory()->create()->id,
            'body' => $body,
            'created_at' => $parent->created_at->copy()->addMinute(),
        ]);
    }

    /** 画面の中の、そのメッセージの行（<article id="m{ID}">）の class。なければ null */
    private function articleClass(TestResponse $response, Message $message): ?string
    {
        preg_match('/<article\s+id="m'.$message->id.'"\s+class="([^"]*)"/', $response->getContent(), $found);

        return $found[1] ?? null;
    }

    private function open(Message $message)
    {
        return $this->actingAs($this->user)->get(route('messages.show', $message));
    }

    private function expectedUrl(array $query, string $fragment, ?Channel $channel = null): string
    {
        return route('channels.show', ['channel' => $channel ?? $this->channel] + $query).'#'.$fragment;
    }

    /** 古い順に $count 件（1件目が一番古い）。1分ずつ新しくなる */
    private function fill(int $count): array
    {
        $messages = [];
        foreach (range(1, $count) as $i) {
            $messages[$i] = $this->write("メッセージ{$i}", now()->subMinutes($count - $i + 1));
        }

        return $messages;
    }

    // ---- 移動先 ----

    public function test_最新の50件に入っているメッセージは_pagesなしで_その位置とhitつきで移る(): void
    {
        $message = $this->write('対象');

        $this->open($message)->assertRedirect($this->expectedUrl(['hit' => $message->id], 'm'.$message->id));
    }

    public function test_50件目までは1ページ目_51件目からは広げたpagesになる(): void
    {
        $messages = $this->fill(120); // 120 が最新、1 が最古

        // 最新から数えて 50 番目（= 71）は pages なし、51 番目（= 70）は pages=2
        $this->open($messages[71])->assertRedirect($this->expectedUrl(['hit' => $messages[71]->id], 'm'.$messages[71]->id));
        $this->open($messages[70])->assertRedirect($this->expectedUrl(['pages' => 2, 'hit' => $messages[70]->id], 'm'.$messages[70]->id));
        // 100 番目（= 21）は pages=2、101 番目（= 20）は pages=3、いちばん古い 1 も pages=3
        $this->open($messages[21])->assertRedirect($this->expectedUrl(['pages' => 2, 'hit' => $messages[21]->id], 'm'.$messages[21]->id));
        $this->open($messages[20])->assertRedirect($this->expectedUrl(['pages' => 3, 'hit' => $messages[20]->id], 'm'.$messages[20]->id));
        $this->open($messages[1])->assertRedirect($this->expectedUrl(['pages' => 3, 'hit' => $messages[1]->id], 'm'.$messages[1]->id));
    }

    public function test_同じ日時のメッセージは_i_dの新しい順で数える(): void
    {
        $same = now()->subDay();
        $older = $this->write('同時刻の古いID', $same);
        foreach (range(1, 49) as $i) {
            $this->write("同時刻 {$i}", $same);
        }
        $newest = $this->write('同時刻の新しいID', $same);

        // 同じ日時が51件。IDが一番古いものは、最新から51番目
        $this->open($older)->assertRedirect($this->expectedUrl(['pages' => 2, 'hit' => $older->id], 'm'.$older->id));
        $this->open($newest)->assertRedirect($this->expectedUrl(['hit' => $newest->id], 'm'.$newest->id));
    }

    public function test_チャンネルが違うメッセージは_数えない(): void
    {
        $other = Channel::factory()->create();
        foreach (range(1, 60) as $i) {
            $this->write("別のチャンネル {$i}", channel: $other);
        }
        $message = $this->write('対象', now()->subDay());

        $this->open($message)->assertRedirect($this->expectedUrl(['hit' => $message->id], 'm'.$message->id));
    }

    public function test_返信は_元メッセージの位置でスレッドを開き_返信をhitにする(): void
    {
        $messages = $this->fill(120);
        $parent = $messages[20]; // 最新から101番目
        $reply = $this->replyTo($parent, '返信');

        $this->open($reply)->assertRedirect(
            $this->expectedUrl(['pages' => 3, 'thread' => $parent->id, 'hit' => $reply->id], 'm'.$parent->id)
        );
    }

    public function test_削除済みのメッセージは_404にせず_枠の位置へ移る(): void
    {
        $message = $this->write('対象');
        $message->softDeleteWithBody();

        $this->open($message)->assertRedirect($this->expectedUrl(['hit' => $message->id], 'm'.$message->id));

        $this->actingAs($this->user)->followingRedirects()->get(route('messages.show', $message))
            ->assertOk()
            ->assertSee('このメッセージは削除されました');
    }

    public function test_削除された返信は_元メッセージの位置でスレッドが開き_返信は枠で出る(): void
    {
        $parent = $this->write('元');
        $reply = $this->replyTo($parent, '返信');
        $reply->softDeleteWithBody();

        $this->open($reply)->assertRedirect(
            $this->expectedUrl(['thread' => $parent->id, 'hit' => $reply->id], 'm'.$parent->id)
        );

        $response = $this->actingAs($this->user)->followingRedirects()->get(route('messages.show', $reply))->assertOk();
        $response->assertSee('<aside class="thread">', false);
        $this->assertSame('msg msg--deleted is-hit', $this->articleClass($response, $reply));
    }

    // ---- 404・ログイン ----

    public function test_見られないチャンネルのメッセージと返信は404(): void
    {
        $private = Channel::factory()->private()->create();
        $hidden = $this->write('秘密', channel: $private);
        $hiddenReply = $this->replyTo($hidden, '秘密の返信');

        $this->open($hidden)->assertNotFound();
        $this->open($hiddenReply)->assertNotFound();
        // 存在しないIDと、同じ画面
        $this->assertSame($this->open(Message::factory()->make(['id' => 99999]))->getContent(), $this->open($hidden)->getContent());
        // 削除済みでも、見られなければ404
        $hidden->softDeleteWithBody();
        $this->open($hidden)->assertNotFound();
    }

    public function test_メンバーなら_プライベートのメッセージへ移れる(): void
    {
        $private = Channel::factory()->private()->create();
        $private->members()->attach($this->user->id);
        $message = $this->write('メンバー向け', channel: $private);

        $this->open($message)->assertRedirect($this->expectedUrl(['hit' => $message->id], 'm'.$message->id, $private));

        // 外されたら404
        $private->members()->detach($this->user->id);
        $this->open($message)->assertNotFound();
    }

    public function test_i_dが数字でない_ur_lは404_未ログインはログイン画面へ(): void
    {
        $message = $this->write('対象');

        $this->actingAs($this->user)->get('/messages/abc')->assertNotFound();
        $this->actingAs($this->user)->get('/messages/'.$message->id.'abc')->assertNotFound();

        auth()->logout();
        $this->get(route('messages.show', $message))->assertRedirect(route('login'));
    }

    // ---- hit の目立たせ方 ----

    public function test_hitのメッセージだけが目立つ(): void
    {
        $target = $this->write('対象', now()->subMinute());
        $other = $this->write('ほか');

        $response = $this->actingAs($this->user)->get(route('channels.show', ['channel' => $this->channel, 'hit' => $target->id]))->assertOk();

        $this->assertSame(1, substr_count($response->getContent(), 'is-hit'));
        $this->assertSame('msg is-hit', $this->articleClass($response, $target));
        $this->assertSame('msg', $this->articleClass($response, $other));
    }

    public function test_hitの返信は_パネルの中で目立ち_元メッセージは目立たない(): void
    {
        $parent = $this->write('元');
        $reply = $this->replyTo($parent, '対象の返信');
        $otherReply = $this->replyTo($parent, 'ほかの返信');

        $response = $this->actingAs($this->user)->get(route('channels.show', [
            'channel' => $this->channel, 'thread' => $parent->id, 'hit' => $reply->id,
        ]))->assertOk();

        $this->assertSame(1, substr_count($response->getContent(), 'is-hit'));
        $this->assertSame('msg is-hit', $this->articleClass($response, $reply));
        $this->assertSame('msg', $this->articleClass($response, $otherReply));
        $this->assertSame('msg', $this->articleClass($response, $parent));
    }

    public function test_不正なhitは無視される(): void
    {
        $message = $this->write('対象');
        $other = Channel::factory()->create();
        $elsewhere = $this->write('ほかのチャンネル', channel: $other);
        $reply = $this->replyTo($message, '返信');

        // 存在しない・文字・0・他のチャンネル・スレッドを開いていないときの返信（画面に出ていない）・配列
        foreach ([99999, 'abc', 0, -1, $elsewhere->id, $reply->id] as $hit) {
            $response = $this->actingAs($this->user)->get(route('channels.show', ['channel' => $this->channel, 'hit' => $hit]))->assertOk();
            $this->assertStringNotContainsString('is-hit', $response->getContent());
        }
        $this->actingAs($this->user)->get('/channels/'.$this->channel->id.'?hit[]=1')->assertOk()->assertDontSee('is-hit');
    }

    public function test_hitのない操作の戻り先では_目立たない(): void
    {
        $message = Message::factory()->create([
            'channel_id' => $this->channel->id, 'user_id' => $this->user->id, 'body' => '自分の', 'created_at' => now(),
        ]);

        // 編集の保存のあと・スレッドを開いたとき・入口
        $this->actingAs($this->user)->patch(route('messages.update', $message), ['body' => '直した'])
            ->assertRedirect($this->expectedUrl([], 'm'.$message->id));

        foreach ([['thread' => $message->id], ['edit' => $message->id], ['delete' => $message->id], []] as $query) {
            $this->actingAs($this->user)->get(route('channels.show', ['channel' => $this->channel] + $query))
                ->assertOk()->assertDontSee('is-hit');
        }
    }
}
