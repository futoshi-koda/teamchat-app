<?php

namespace Tests\Feature;

use App\Providers\RouteServiceProvider;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * DB の表と、標準設定の変更のテスト。
 * docs/design/acceptance.md TP-1-17、data.md 2-0〜2-6・DD-01・DD-06・DD-07・DD-09・DD-10、permissions-api.md PA-02。
 */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    /** TP-1-17・DD-10 */
    public function test_migrateで作られる表は4つと_migrationsだけ(): void
    {
        $tables = collect(DB::select('SHOW TABLES'))
            ->map(fn ($row) => array_values((array) $row)[0])
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['channel_user', 'channels', 'messages', 'migrations', 'users'], $tables);
    }

    /** DD-09: 表示名と本文は、大文字小文字を区別する照合順序 */
    public function test_表示名と本文の列はutf8mb4_binで_メールアドレスは標準のまま(): void
    {
        $collation = fn (string $table, string $column) => collect(DB::select("SHOW FULL COLUMNS FROM {$table}"))
            ->firstWhere('Field', $column)->Collation;

        $this->assertSame('utf8mb4_bin', $collation('users', 'name'));
        $this->assertSame('utf8mb4_bin', $collation('messages', 'body'));
        $this->assertNotSame('utf8mb4_bin', $collation('users', 'email'));
    }

    /** DD-04: messages に updated_at は持たない */
    public function test_messagesはupdated_atを持たない(): void
    {
        $columns = collect(DB::select('SHOW COLUMNS FROM messages'))->pluck('Field')->all();

        $this->assertSame(
            ['id', 'channel_id', 'parent_id', 'user_id', 'body', 'is_edited', 'created_at', 'deleted_at'],
            $columns,
        );
    }

    /** DD-01: 削除済みなら本文は NULL、削除されていなければ本文がある（CHECK 制約） */
    public function test_削除済みなのに本文がある行と_削除されていないのに本文がない行は入れられない(): void
    {
        $this->seedBase();

        $message = ['channel_id' => 1, 'user_id' => 1, 'created_at' => now()];

        // 削除されていて本文が NULL: OK
        DB::table('messages')->insert($message + ['body' => null, 'deleted_at' => now()]);
        // 削除されていなくて本文がある: OK
        DB::table('messages')->insert($message + ['body' => 'こんにちは', 'deleted_at' => null]);
        $this->assertDatabaseCount('messages', 2);

        $this->assertThrows(
            fn () => DB::table('messages')->insert($message + ['body' => 'こんにちは', 'deleted_at' => now()]),
            QueryException::class,
        );
        $this->assertThrows(
            fn () => DB::table('messages')->insert($message + ['body' => null, 'deleted_at' => null]),
            QueryException::class,
        );
    }

    /** DD-03: 同じ人を二重にメンバーにできない */
    public function test_同じ人を二重にメンバーにできない(): void
    {
        $this->seedBase();

        DB::table('channel_user')->insert(['channel_id' => 1, 'user_id' => 1]);

        $this->assertThrows(
            fn () => DB::table('channel_user')->insert(['channel_id' => 1, 'user_id' => 1]),
            QueryException::class,
        );
    }

    /** DD-06 */
    public function test_タイムゾーンは日本時間(): void
    {
        $this->assertSame('Asia/Tokyo', config('app.timezone'));
        $this->assertSame('+09:00', now()->format('P'));
    }

    /** PA-02 */
    public function test_ログイン後の行き先は_チャンネル一覧(): void
    {
        $this->assertSame('/channels', RouteServiceProvider::HOME);
    }

    /** F-27・data.md 2-0: 上限は設定1か所 */
    public function test_文字数などの上限は設定にある(): void
    {
        $this->assertSame(30, config('chat.limits.user_name'));
        $this->assertSame(50, config('chat.limits.channel_name'));
        $this->assertSame(200, config('chat.limits.channel_description'));
        $this->assertSame(1000, config('chat.limits.message_body'));
        $this->assertSame(72, config('chat.limits.password_max_bytes'));
    }

    private function seedBase(): void
    {
        DB::table('users')->insert(['id' => 1, 'name' => 'a', 'email' => 'a@example.com', 'password' => 'x']);
        DB::table('channels')->insert([
            'id' => 1, 'name' => 'c', 'visibility' => 'private', 'created_by' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
