<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * 公開API（チャンネル一覧・メッセージ一覧）のテスト。
 * docs/design/acceptance.md AC-7-1〜7-3・TP-7-01〜TP-7-17、permissions-api.md 3章・PA-06・PA-12・PA-15、
 * features.md F-24〜F-26、questions.md Q-36〜Q-41。
 *
 * URL は API そのものが対象なので、route() ではなく文字列で書く（`/api/channels` など）。
 */
class PublicApiTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = User::factory()->create(['name' => '鈴木 花子', 'email' => 'secret-mail@example.com']);
        $this->channel = Channel::factory()->create([
            'name' => '全体連絡',
            'description' => '全員に共有したいこと',
            'created_by' => $this->author->id,
            'created_at' => Carbon::create(2026, 8, 12, 9, 0),
        ]);
    }

    private function write(array $attributes = [], ?Channel $channel = null): Message
    {
        return Message::factory()->create($attributes + [
            'channel_id' => ($channel ?? $this->channel)->id,
            'user_id' => $this->author->id,
        ]);
    }

    private function privateChannel(string $name = '採用プロジェクト'): Channel
    {
        $channel = Channel::factory()->private()->create(['name' => $name, 'created_by' => $this->author->id]);
        $channel->members()->attach($this->author->id);

        return $channel;
    }

    // ---- チャンネル一覧 ----

    /** TP-7-01: 未ログインで200の JSON。ログイン中に呼んでも結果が同じ（公開チャンネルだけ） */
    public function test_tp_7_01_未ログインでもログイン中でも_同じ結果が返る(): void
    {
        $private = $this->privateChannel();
        $viewer = User::factory()->create();
        $private->members()->attach($viewer->id);

        $guest = $this->get('/api/channels')->assertOk()->assertHeader('Content-Type', 'application/json');
        $loggedIn = $this->actingAs($viewer)->get('/api/channels')->assertOk();

        $this->assertSame($guest->getContent(), $loggedIn->getContent());
        $guest->assertJsonCount(1, 'data');
        $this->assertSame($this->channel->id, $guest->json('data.0.id'));
    }

    /** TP-7-02・TP-7-15: 項目は5つだけ。作成が古い順（同時刻は ID の古い順）。説明が未入力なら null。日時は +09:00 */
    public function test_tp_7_02_チャンネル一覧の項目と並び順(): void
    {
        $second = Channel::factory()->create([
            'name' => '雑談', 'description' => null, 'created_by' => $this->author->id,
            'created_at' => Carbon::create(2026, 8, 12, 9, 10),
        ]);
        $sameTime = Channel::factory()->create([
            'name' => '同時刻', 'created_by' => $this->author->id,
            'created_at' => Carbon::create(2026, 8, 12, 9, 10),
        ]);
        $first = Channel::factory()->create([
            'name' => '開発', 'description' => '開発に関する相談と報告', 'created_by' => $this->author->id,
            'created_at' => Carbon::create(2026, 8, 12, 8, 55),
        ]);

        $response = $this->get('/api/channels')->assertOk();

        $this->assertSame(['data'], array_keys($response->json()));
        $this->assertSame(
            [$first->id, $this->channel->id, $second->id, $sameTime->id],
            collect($response->json('data'))->pluck('id')->all(),
        );
        $this->assertSame(['id', 'name', 'description', 'creator_name', 'created_at'], array_keys($response->json('data.0')));
        $this->assertSame([
            'id' => $this->channel->id,
            'name' => '全体連絡',
            'description' => '全員に共有したいこと',
            'creator_name' => '鈴木 花子',
            'created_at' => '2026-08-12T09:00:00+09:00',
        ], $response->json('data.1'));
        $this->assertNull($response->json('data.2.description'));
    }

    /** TP-7-03: プライベートの情報は、チャンネル名も含めて、一覧にも出ない */
    public function test_tp_7_03_プライベートは名前も一覧に出ない(): void
    {
        $this->privateChannel('採用プロジェクト');

        $response = $this->get('/api/channels')->assertOk();

        $this->assertStringNotContainsString('採用プロジェクト', $response->getContent());
        $response->assertJsonCount(1, 'data');
    }

    /** TP-7-03: プライベートのメッセージ一覧は、存在しないチャンネルと同じ404で、中身を返さない */
    public function test_tp_7_03_プライベートのメッセージ一覧は404(): void
    {
        $private = $this->privateChannel();
        $this->write(['body' => '採用の秘密の本文'], $private);

        $response = $this->get("/api/channels/{$private->id}/messages")->assertNotFound();

        $this->assertStringNotContainsString('採用', $response->getContent());
    }

    /** TP-7-17: 日本語が \uXXXX にならず、そのまま出る（一覧の生の文字列） */
    public function test_tp_7_17_日本語はそのまま出る(): void
    {
        $this->write(['body' => '日本語の本文です。']);

        $channels = $this->get('/api/channels')->assertOk()->getContent();
        $messages = $this->get("/api/channels/{$this->channel->id}/messages")->assertOk()->getContent();

        foreach ([$channels, $messages] as $raw) {
            $this->assertStringNotContainsString('\\u', $raw);
            $this->assertStringContainsString('鈴木 花子', $raw);
        }
        $this->assertStringContainsString('全体連絡', $channels);
        $this->assertStringContainsString('日本語の本文です。', $messages);
    }

    // ---- メッセージ一覧 ----

    /** TP-7-04・TP-7-15: 返信を含まず古い順（同時刻は ID の古い順）。項目は6つだけで、個人情報はない。日時は +09:00 */
    public function test_tp_7_04_メッセージ一覧の項目と並び順(): void
    {
        $late = $this->write(['body' => '遅い', 'created_at' => Carbon::create(2026, 8, 17, 9, 20)]);
        $sameA = $this->write(['body' => '同時刻A', 'created_at' => Carbon::create(2026, 8, 17, 9, 12)]);
        $sameB = $this->write(['body' => '同時刻B', 'created_at' => Carbon::create(2026, 8, 17, 9, 12)]);
        Message::factory()->replyTo($sameA)->create(['user_id' => $this->author->id, 'body' => '返信の本文']);

        $response = $this->get("/api/channels/{$this->channel->id}/messages")->assertOk();

        $this->assertSame(['data', 'meta'], array_keys($response->json()));
        $this->assertSame([$sameA->id, $sameB->id, $late->id], collect($response->json('data'))->pluck('id')->all());
        $this->assertSame(
            ['id', 'body', 'author_name', 'created_at', 'is_edited', 'reply_count'],
            array_keys($response->json('data.0')),
        );
        $this->assertSame('2026-08-17T09:12:00+09:00', $response->json('data.0.created_at'));
        $this->assertSame('鈴木 花子', $response->json('data.0.author_name'));
        $this->assertFalse($response->json('data.0.is_edited'));

        $raw = $response->getContent();
        foreach (['secret-mail@example.com', 'password', 'user_id', 'deleted_at', '返信の本文'] as $leak) {
            $this->assertStringNotContainsString($leak, $raw);
        }
        $this->assertSame(['page' => 1, 'per_page' => 50, 'total' => 3, 'has_next' => false], $response->json('meta'));
    }

    /** TP-7-04: 編集済みは is_edited が true になる（編集日時は返さない） */
    public function test_tp_7_04_編集済みはis_editedがtrue(): void
    {
        $this->write(['body' => '直した', 'is_edited' => true]);

        $this->get("/api/channels/{$this->channel->id}/messages")
            ->assertOk()
            ->assertJsonPath('data.0.is_edited', true);
    }

    /** TP-7-05: 削除されたメッセージは、一覧にも total にも出ない。元が削除済みなら、その返信の情報も出ない */
    public function test_tp_7_05_削除されたメッセージは出ない(): void
    {
        $alive = $this->write(['body' => '残っている']);
        $deleted = $this->write(['body' => null, 'deleted_at' => now()]);
        Message::factory()->replyTo($deleted)->create(['user_id' => $this->author->id, 'body' => '削除された元への返信']);

        $response = $this->get("/api/channels/{$this->channel->id}/messages")->assertOk();

        $this->assertSame([$alive->id], collect($response->json('data'))->pluck('id')->all());
        $this->assertSame(1, $response->json('meta.total'));
        $this->assertStringNotContainsString('削除された元への返信', $response->getContent());
    }

    /** TP-7-06: reply_count は、削除された返信を数えない（画面の件数は数える） */
    public function test_tp_7_06_reply_countは削除された返信を数えない(): void
    {
        $parent = $this->write(['body' => '元']);
        Message::factory()->count(2)->replyTo($parent)->create(['user_id' => $this->author->id]);
        Message::factory()->replyTo($parent)->deleted()->create(['user_id' => $this->author->id]);
        $noReply = $this->write(['body' => '返信なし']);

        $response = $this->get("/api/channels/{$this->channel->id}/messages")->assertOk();

        $counts = collect($response->json('data'))->pluck('reply_count', 'id');
        $this->assertSame(2, $counts[$parent->id]);
        $this->assertSame(0, $counts[$noReply->id]);
        $this->assertSame(2, $response->json('meta.total'), '返信は total に入らない');
    }

    /** TP-7-07: 50件ちょうどでは has_next が false、51件で true になり、page=2 に1件出る */
    public function test_tp_7_07_50件と51件の境界(): void
    {
        Message::factory()->count(50)->create(['channel_id' => $this->channel->id, 'user_id' => $this->author->id]);

        $page1 = $this->get("/api/channels/{$this->channel->id}/messages")->assertOk();
        $this->assertCount(50, $page1->json('data'));
        $this->assertSame(['page' => 1, 'per_page' => 50, 'total' => 50, 'has_next' => false], $page1->json('meta'));

        $last = $this->write(['body' => '51件目', 'created_at' => now()->addMinute()]);

        $page1 = $this->get("/api/channels/{$this->channel->id}/messages")->assertOk();
        $this->assertCount(50, $page1->json('data'));
        $this->assertSame(['page' => 1, 'per_page' => 50, 'total' => 51, 'has_next' => true], $page1->json('meta'));

        $page2 = $this->get("/api/channels/{$this->channel->id}/messages?page=2")->assertOk();
        $this->assertSame([$last->id], collect($page2->json('data'))->pluck('id')->all());
        $this->assertSame(['page' => 2, 'per_page' => 50, 'total' => 51, 'has_next' => false], $page2->json('meta'));
    }

    /** TP-7-08: 最後のページを超えた page は、404ではなく data が空の200（has_next は false）。メッセージ0件でも同じ */
    public function test_tp_7_08_範囲外のpageは空の200(): void
    {
        $this->get("/api/channels/{$this->channel->id}/messages")
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 0, 'has_next' => false]]);

        $this->write(['body' => '1件']);

        $this->get("/api/channels/{$this->channel->id}/messages?page=3")
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['page' => 3, 'per_page' => 50, 'total' => 1, 'has_next' => false]]);
    }

    /** TP-7-09・PA-16 ①③: 先頭が0でない10進の数字でない page は、422。文言は Laravel 標準の英語のまま */
    public function test_tp_7_09_不正なpageは422(): void
    {
        foreach (['0', 'abc', '', '-1', '1.5', '1.0', '1e3', '%2B1', '01', '00', '0x1'] as $page) {
            $response = $this->get("/api/channels/{$this->channel->id}/messages?page={$page}");

            $response->assertStatus(422)->assertJsonValidationErrors(['page']);
            $this->assertSame(['message', 'errors'], array_keys($response->json()), "page={$page}");
            $this->assertSame('The page field format is invalid.', $response->json('errors.page.0'), "page={$page}");
        }

        $this->get("/api/channels/{$this->channel->id}/messages?page[]=1")->assertStatus(422);
    }

    /** TP-7-09・PA-15 ⑤・PA-16 ①: 極端に大きい page は、int の上限の前後で変わらず、500にならず、data が空の200 */
    public function test_tp_7_09_極端に大きいpageは空の200(): void
    {
        $this->write(['body' => '1件']);

        foreach (['9223372036854775807', '9223372036854775808', '99999999999999999999'] as $page) {
            $this->get("/api/channels/{$this->channel->id}/messages?page={$page}")
                ->assertOk()
                ->assertExactJson([
                    'data' => [],
                    'meta' => ['page' => PHP_INT_MAX, 'per_page' => 50, 'total' => 1, 'has_next' => false],
                ]);
        }
    }

    // ---- エラー ----

    /** @return array<string, string> */
    private function notFoundUrls(): array
    {
        $private = $this->privateChannel();

        return [
            'プライベートのID' => "/api/channels/{$private->id}/messages",
            '存在しないID' => '/api/channels/999/messages',
            '整数でないID' => '/api/channels/abc/messages',
            '数字を含む整数でないID' => '/api/channels/1abc/messages',
            '先頭が0のID（PA-16 ②）' => "/api/channels/0{$this->channel->id}/messages",
            '存在しないURL' => '/api/nothing',
            '/api/user' => '/api/user',
            '/api そのもの' => '/api',
            '存在しないURLの奥' => '/api/channels/1/messages/1',
        ];
    }

    /** TP-7-10: どの404も、本文・状態・Content-Type が同じ。クラス名・IDが本文に出ない */
    public function test_tp_7_10_404はどの場合も完全に同じ(): void
    {
        $seen = [];

        foreach ($this->notFoundUrls() as $label => $url) {
            $response = $this->get($url)->assertNotFound();
            $seen[$label] = [$response->getContent(), $response->headers->get('Content-Type')];
        }

        $this->assertCount(1, array_unique(array_map('serialize', $seen)), '404 が場合によって違う: '.json_encode($seen, JSON_UNESCAPED_UNICODE));
        $this->assertSame('{"message":"Not Found"}', $seen['存在しないID'][0]);
        $this->assertSame('application/json', $seen['存在しないID'][1]);
    }

    /**
     * TP-7-10・permissions-api.md 3-5: プライベートの存在を隠すための比較。ルートに当たる404（プライベートのID・存在しないID・
     * 整数でないID・先頭が0のID）は、`Date` と `X-RateLimit-*` を除く、ヘッダーすべてが同じ。
     */
    public function test_tp_7_10_ルートに当たる404は_ヘッダー全部が同じ(): void
    {
        $private = $this->privateChannel();
        $urls = [
            'プライベートのID' => "/api/channels/{$private->id}/messages",
            '存在しないID' => '/api/channels/999/messages',
            '整数でないID' => '/api/channels/abc/messages',
            '先頭が0のID' => "/api/channels/0{$this->channel->id}/messages",
        ];

        $headers = [];
        foreach ($urls as $label => $url) {
            $all = $this->get($url)->assertNotFound()->headers->all();
            unset($all['date']);
            $headers[$label] = array_filter($all, fn (string $name) => ! str_starts_with($name, 'x-ratelimit-'), ARRAY_FILTER_USE_KEY);
            ksort($headers[$label]);
        }

        $this->assertNotEmpty($headers['プライベートのID']['content-type']);
        $this->assertCount(1, array_unique(array_map('serialize', $headers)), 'ヘッダーが場合によって違う: '.json_encode($headers, JSON_UNESCAPED_UNICODE));
    }

    /** TP-7-10: ログイン中でも、プライベート（自分がメンバー）のIDは404のまま。公開APIはログインを見ない */
    public function test_tp_7_10_ログイン中のメンバーでもプライベートは404(): void
    {
        $private = $this->privateChannel();

        $this->actingAs($this->author)->get("/api/channels/{$private->id}/messages")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not Found']);
    }

    /** TP-7-11: GET 以外は405で Allow: GET, HEAD。2本とも。書き込みのAPIはない */
    public function test_tp_7_11_get以外は405(): void
    {
        foreach (['/api/channels', "/api/channels/{$this->channel->id}/messages", '/api/channels/999/messages'] as $url) {
            foreach (['post', 'put', 'patch', 'delete'] as $method) {
                $response = $this->{$method}($url, ['body' => 'x']);

                $response->assertStatus(405)->assertExactJson(['message' => 'Method Not Allowed']);
                $this->assertSame('GET, HEAD', $response->headers->get('Allow'), "{$method} {$url}");
            }
        }

        $this->assertSame(0, Message::count(), '書き込みは起きない');
    }

    /** TP-7-10・TP-7-11: 存在しないURLへの GET 以外は、405ではなく404（`/api/` 以下は Web のフォールバックが受けない） */
    public function test_tp_7_11_存在しないurlへのpostは404(): void
    {
        $this->post('/api/nothing')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        $this->post('/api/user')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        $this->delete('/api')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
    }

    /** TP-7-12: Accept がなくても、404・405・422・429 が JSON で返る */
    public function test_tp_7_12_acceptがなくても_エラーはjson(): void
    {
        $id = $this->channel->id;

        $cases = [
            404 => $this->get('/api/channels/999/messages'),
            405 => $this->post('/api/channels'),
            422 => $this->get("/api/channels/{$id}/messages?page=0"),
        ];
        foreach ($cases as $status => $response) {
            $response->assertStatus($status)->assertHeader('Content-Type', 'application/json');
            $this->assertNotNull($response->json('message'), (string) $status);
        }

        // 429（60回まで使い切ったあと）
        for ($i = 0; $i < 60; $i++) {
            $this->get('/api/channels');
        }
        $this->get('/api/channels')
            ->assertStatus(429)
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['message' => 'Too Many Requests']);
    }

    /** TP-7-12: 入力エラーは、リダイレクトにならず422（画面向けの動きにならない）。文言に日本語が出ても \u にならない */
    public function test_tp_7_12_入力エラーはリダイレクトにならない(): void
    {
        $this->from('/somewhere')->get("/api/channels/{$this->channel->id}/messages?page=abc")
            ->assertStatus(422)
            ->assertSessionMissing('errors');
    }

    /** TP-7-13: 1分あたり60回まで。60回目は200、61回目は429（Retry-After つき）。2本をまとめて数える */
    public function test_tp_7_13_回数の制限は60回まで_2本をまとめて数える(): void
    {
        $id = $this->channel->id;

        for ($i = 1; $i <= 30; $i++) {
            $this->getJson('/api/channels')->assertOk();
        }
        for ($i = 31; $i <= 59; $i++) {
            $this->getJson("/api/channels/{$id}/messages")->assertOk();
        }

        $sixtieth = $this->getJson('/api/channels')->assertOk();
        $this->assertSame('0', $sixtieth->headers->get('X-RateLimit-Remaining'));

        $limited = $this->getJson("/api/channels/{$id}/messages")->assertStatus(429);
        $this->assertGreaterThan(0, (int) $limited->headers->get('Retry-After'));
        $this->assertSame('60', $limited->headers->get('X-RateLimit-Limit'));
        $this->assertSame('0', $limited->headers->get('X-RateLimit-Remaining'));
        $limited->assertExactJson(['message' => 'Too Many Requests']);
    }

    /** TP-7-13・PA-15 ④: IPだけで数える。ログイン中でも未ログインと同じ枠（利用者IDでは数えない） */
    public function test_tp_7_13_ログインしていても同じipの枠で数える(): void
    {
        $viewer = User::factory()->create();

        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/channels')->assertOk();
        }
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($viewer)->getJson('/api/channels')->assertOk();
        }

        $this->getJson('/api/channels')->assertStatus(429);
    }

    /** TP-7-13: 別のIPは別の枠 */
    public function test_tp_7_13_別のipは別の枠(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/channels')->assertOk();
        }
        $this->getJson('/api/channels')->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->getJson('/api/channels')->assertOk();
    }

    /** TP-7-14: ブラウザから直接呼ぶための許可（CORS）が付かない */
    public function test_tp_7_14_corsの許可が付かない(): void
    {
        $response = $this->withHeaders(['Origin' => 'https://portal.example.com'])->get('/api/channels')->assertOk();
        $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));

        $preflight = $this->withHeaders([
            'Origin' => 'https://portal.example.com',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/channels');
        $this->assertFalse($preflight->headers->has('Access-Control-Allow-Origin'));

        $this->assertSame([], config('cors.allowed_origins'));
    }

    /** TP-7-16: 想定外のエラー（500）で、例外の内容・SQL・クラス名が本文に出ない（APP_DEBUG=true でも） */
    public function test_tp_7_16_500は固定の本文で_内部の情報が出ない(): void
    {
        config(['app.debug' => true]);
        Route::middleware('api')->get('/api/_test/boom', fn () => throw new \RuntimeException('内部の秘密のメッセージ'));
        Route::middleware('api')->get('/api/_test/sql', fn () => DB::select('select * from no_such_table'));

        foreach (['/api/_test/boom', '/api/_test/sql'] as $url) {
            $response = $this->get($url)->assertStatus(500)->assertHeader('Content-Type', 'application/json');

            $this->assertSame('{"message":"Server Error"}', $response->getContent(), $url);
        }
    }

    /** TP-7-16: ログイン中でも、Web の画面（500）の動きは変わらない（API だけを整える） */
    public function test_web側のエラー画面は変わらない(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_test/boom', fn () => throw new \RuntimeException('x'));

        $this->get('/_test/boom')->assertStatus(500)->assertDontSee('"message"', false);
    }

    // ---- 回帰 ----

    /** PA-05・PA-15 ②: 存在しない Web の URL は、未ログインはログイン画面へ、ログイン中は404の画面のまま。`/api` で始まるだけの名前は Web 側 */
    public function test_存在しないwebのurlは今までどおり(): void
    {
        $this->get('/nothing-here')->assertRedirect(route('login'));
        $this->get('/apix')->assertRedirect(route('login'));
        $this->get('/api-docs/a')->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->actingAs($user)->get('/nothing-here')->assertNotFound()->assertSee('ページが見つかりません');
        $this->actingAs($user)->get('/apix')->assertNotFound()->assertSee('ページが見つかりません');
    }

    /** 回帰: Web の {channel} は今までどおり（公開APIの束縛と混ざらない）。ログイン中のメンバーはプライベートも開ける */
    public function test_webのチャンネル画面は今までどおり(): void
    {
        $private = $this->privateChannel();
        $outsider = User::factory()->create();

        $this->get(route('channels.show', $this->channel))->assertRedirect(route('login'));
        $this->actingAs($this->author)->get(route('channels.show', $private))->assertOk();
        $this->actingAs($outsider)->get(route('channels.show', $private))->assertNotFound();
        $this->actingAs($outsider)->get(route('channels.show', $this->channel))->assertOk();
    }

    /** AC-7-1〜7-3: 初期データで、公開チャンネル3つが返り、プライベート（ID 4）は404 */
    public function test_初期データでは公開3つが返り_プライベートは404(): void
    {
        $this->channel->delete(); // setUp のチャンネルを除き、初期データだけにする
        $this->seed();

        $response = $this->get('/api/channels')->assertOk();
        $this->assertSame(
            ['全体連絡', '開発', '雑談'],
            collect($response->json('data'))->pluck('name')->all(),
        );
        $this->assertSame(['鈴木 花子', '佐藤 太郎', '高橋 健'], collect($response->json('data'))->pluck('creator_name')->all());

        $this->assertTrue(Channel::findOrFail(4)->isPrivate());
        $this->get('/api/channels/4/messages')->assertNotFound()->assertExactJson(['message' => 'Not Found']);

        // 「開発」: 削除された高橋 健のメッセージ（返信3件）は出ない
        $dev = $this->get('/api/channels/2/messages')->assertOk();
        $this->assertStringNotContainsString('\\u', $dev->getContent());

        $inDevelopment = Message::withTrashed()->where('channel_id', 2)->whereNull('parent_id');
        $deletedIds = (clone $inDevelopment)->whereNotNull('deleted_at')->pluck('id')->all();
        $this->assertNotEmpty($deletedIds, '初期データの「開発」に、削除された枠がある（空振りにしない）');
        $this->assertSame([], array_values(array_intersect($deletedIds, collect($dev->json('data'))->pluck('id')->all())));
        $this->assertSame((clone $inDevelopment)->whereNull('deleted_at')->count(), $dev->json('meta.total'));
    }
}
