<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * 例外・失敗のログと、想定外のエラー（500）の画面のテスト。
 * docs/design/acceptance.md TP-4-16・TP-4-20、behavior.md E-16・E-18・BH-06、questions.md Q-27。
 */
class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'ログに残ってはいけない本文';

    /** CHECK 制約に反する行を入れて、DB の例外（QueryException）を起こす道。本文が SQL の値に入る */
    private function registerFailingRoute(): void
    {
        $channel = Channel::factory()->create();
        $user = User::factory()->create();

        Route::get('/_test/db-error', function () use ($channel, $user) {
            // 削除されていないのに本文が NULL ではない行を、deleted_at だけ入れて本文つきで入れる（CHECK に反する）
            DB::table('messages')->insert([
                'channel_id' => $channel->id,
                'user_id' => $user->id,
                'body' => self::SECRET,
                'deleted_at' => now(),
                'created_at' => now(),
            ]);
        });
    }

    /** TP-4-16: ログには、クラス名・SQLSTATE・エラーコードだけ。SQL の値（本文）は書かれない */
    public function test_dbの例外のログに_本文もsqlも書かれない(): void
    {
        $this->registerFailingRoute();
        Log::spy();

        $this->get('/_test/db-error')->assertStatus(500);

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            $this->assertSame(['exception', 'sqlstate', 'code'], array_keys($context));
            $this->assertSame(QueryException::class, $context['exception']);
            $this->assertNotNull($context['sqlstate']);
            $this->assertStringNotContainsString(self::SECRET, json_encode([$message, $context], JSON_UNESCAPED_UNICODE));
            $this->assertStringNotContainsString('insert', strtolower(json_encode([$message, $context])));

            return true;
        });
    }

    /** TP-4-16: ビューの描画中の DB の例外は ViewException に包まれる。包まれても、ログには3項目だけ（標準のログ出力は使わない） */
    public function test_ビューの描画中のdbの例外でも_ログに本文もsqlも書かれない(): void
    {
        $channel = Channel::factory()->create();
        $user = User::factory()->create();

        Route::get('/_test/db-error-in-view', fn () => Blade::render('{{ $run() }}', [
            'run' => fn () => DB::table('messages')->insert([
                'channel_id' => $channel->id,
                'user_id' => $user->id,
                'body' => self::SECRET,
                'deleted_at' => now(),
                'created_at' => now(),
            ]),
        ]));
        Log::spy();

        $this->get('/_test/db-error-in-view')->assertStatus(500);

        // 標準のログ出力（SQL と値を含むメッセージを書く経路）は通らない
        Log::shouldNotHaveReceived('log');
        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            $this->assertSame(['exception', 'sqlstate', 'code'], array_keys($context));
            $this->assertSame(QueryException::class, $context['exception']);
            $this->assertStringNotContainsString(self::SECRET, json_encode([$message, $context], JSON_UNESCAPED_UNICODE));
            $this->assertStringNotContainsString('insert', strtolower(json_encode([$message, $context])));

            return true;
        });
    }

    /** TP-4-20: デバッグを切った環境では、500の画面に例外の内容・SQL の値が出ない */
    public function test_debugを切ると_500の画面に例外の内容もsqlの値も出ない(): void
    {
        $this->registerFailingRoute();
        config(['app.debug' => false]);

        $response = $this->get('/_test/db-error')->assertStatus(500);

        $response->assertDontSee(self::SECRET)
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('QueryException')
            ->assertDontSee('insert into');
    }

    /** TP-4-20・BH-06: 設定の既定は false（.env に書かない環境は、デバッグが切れている） */
    public function test_app_debugの既定値はfalse(): void
    {
        $config = file_get_contents(config_path('app.php'));

        $this->assertMatchesRegularExpression("/'debug' => \(bool\) env\('APP_DEBUG', false\)/", $config);
    }
}
