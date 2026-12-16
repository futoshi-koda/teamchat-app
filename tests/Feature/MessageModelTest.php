<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * メッセージの削除の処理とアバターの色（モデルの動き）のテスト。
 * docs/design/acceptance.md TP-4-12・TP-4-19、data.md DD-01・2-4、screens.md SD-15、behavior.md BH-02。
 */
class MessageModelTest extends TestCase
{
    use RefreshDatabase;

    /** TP-4-12・DD-01: 本文は NULL、deleted_at は同時に入る */
    public function test_削除すると_本文はnullで_deleted_atに日時が同時に入る(): void
    {
        $message = Message::factory()->create(['body' => '消える本文']);

        $this->assertTrue($message->softDeleteWithBody());

        $row = DB::table('messages')->find($message->id);
        $this->assertNull($row->body);
        $this->assertNotNull($row->deleted_at);
        $this->assertSoftDeleted('messages', ['id' => $message->id]);
    }

    /** DD-01: 編集済みの印は触らない（画面には出さない） */
    public function test_削除しても_is_editedは変わらない(): void
    {
        $message = Message::factory()->create(['is_edited' => true]);

        $message->softDeleteWithBody();

        $this->assertTrue((bool) DB::table('messages')->find($message->id)->is_edited);
    }

    /** BH-02: すでに削除済みなら何も変えない */
    public function test_削除済みをもう一度削除しても_何も変わらない(): void
    {
        $message = Message::factory()->create();
        $message->softDeleteWithBody();
        $first = DB::table('messages')->find($message->id)->deleted_at;

        $this->travel(5)->minutes();
        $this->assertFalse(Message::withTrashed()->find($message->id)->softDeleteWithBody());

        $this->assertSame($first, DB::table('messages')->find($message->id)->deleted_at);
    }

    /** DD-01: 返信の行は触らない */
    public function test_元メッセージを削除しても_返信の行と本文は変わらない(): void
    {
        $parent = Message::factory()->create();
        $reply = Message::factory()->replyTo($parent)->create(['body' => '返信の本文']);

        $parent->softDeleteWithBody();

        $this->assertDatabaseHas('messages', ['id' => $reply->id, 'body' => '返信の本文', 'deleted_at' => null]);
    }

    /** TP-4-19・SD-15: id を4で割った余りで決まる（1〜3→1〜3番目、0→4番目） */
    public function test_アバターの地色は_idを4で割った余りで決まる(): void
    {
        $class = fn (int $id) => (new User(['name' => '佐藤 太郎']))->forceFill(['id' => $id])->avatarClass();

        $this->assertSame('', $class(1));
        $this->assertSame('avatar--b', $class(2));
        $this->assertSame('avatar--c', $class(3));
        $this->assertSame('avatar--d', $class(4));
        $this->assertSame('', $class(5));
        $this->assertSame($class(7), $class(7));
    }

    /** SD-15: アバターの文字は表示名の先頭2文字 */
    public function test_アバターの文字は表示名の先頭2文字(): void
    {
        $this->assertSame('佐藤', (new User(['name' => '佐藤 太郎']))->avatarInitials());
        $this->assertSame('A', (new User(['name' => 'A']))->avatarInitials());
    }
}
