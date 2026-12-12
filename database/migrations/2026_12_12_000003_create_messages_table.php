<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * メッセージと返信（docs/design/data.md 2-4、DD-01・DD-02・DD-04）。
     * 返信も同じ表の1行で、parent_id が元メッセージを指す。updated_at は持たない。
     */
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('channels')->cascadeOnDelete();
            // チャンネル削除の連鎖で、元メッセージと返信が同時に消えるので CASCADE
            $table->foreignId('parent_id')->nullable()->constrained('messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // 削除したら NULL にする。文字どおりの一致・検索のため utf8mb4_bin（DD-09）
            $table->text('body')->nullable()->collation('utf8mb4_bin');
            $table->boolean('is_edited')->default(false);
            $table->timestamp('created_at');
            $table->timestamp('deleted_at')->nullable();

            // チャンネル画面の一覧（最新50件・古い順）
            $table->index(['channel_id', 'parent_id', 'created_at', 'id']);
        });

        // 削除済みなら本文は必ず NULL、削除されていなければ本文は必ずある（DD-01）。
        // Laravel のマイグレーションに CHECK を書く部品はないので、生の SQL で足す。
        DB::statement(
            'ALTER TABLE messages ADD CONSTRAINT messages_body_deleted_check '
            .'CHECK ((deleted_at IS NULL AND body IS NOT NULL) OR (deleted_at IS NOT NULL AND body IS NULL))'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
