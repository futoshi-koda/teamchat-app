<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * 検索の応答時間のテスト（メッセージが10万件でも1秒以内）。
 * docs/design/acceptance.md TP-6-18、questions.md Q-43。
 *
 * 10万件を入れるので重い。`phpunit.xml` で既定の実行から外している（Edit のたびに全テストが走るため）。
 * PR の前に、`./vendor/bin/sail test --group=slow` で1回回す（10万件の挿入を含めて5秒ほど）。
 */
#[Group('slow')]
class SearchPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private const TOTAL = 100_000;

    public function test_メッセージが10万件あっても_検索の応答は1秒以内(): void
    {
        $user = User::factory()->create();
        $public = Channel::factory()->create();
        $private = Channel::factory()->private()->create();
        $private->members()->attach($user->id);

        // 公開2: プライベート（メンバー）1 の割合で10万件。1,000件に1件だけキーワードを含む。返信も混ぜる
        $rows = [];
        $now = now()->format('Y-m-d H:i:s');
        for ($i = 1; $i <= self::TOTAL; $i++) {
            $rows[] = [
                'channel_id' => $i % 3 === 0 ? $private->id : $public->id,
                'parent_id' => null,
                'user_id' => $user->id,
                'body' => ($i % 1000 === 0 ? '9月リリースの日程です。' : '今日の会議の資料を共有します。').' 通し番号 '.$i.' ふつうの連絡事項がここに入ります。',
                'is_edited' => false,
                'created_at' => $now,
            ];

            if (count($rows) === 2000) {
                DB::table('messages')->insert($rows);
                $rows = [];
            }
        }

        $this->assertSame(self::TOTAL, DB::table('messages')->count());

        $this->actingAs($user);

        // 1回目も測る（キャッシュに頼らない）。キーワードが少数に当たる場合と、多数に当たる場合
        foreach (['リリース', '会議 資料', 'ふつう'] as $q) {
            $start = microtime(true);
            $response = $this->get(route('search', ['q' => $q]));
            $elapsed = microtime(true) - $start;

            $response->assertOk();
            $this->assertLessThan(1.0, $elapsed, "「{$q}」の検索が {$elapsed} 秒かかった");
        }
    }
}
