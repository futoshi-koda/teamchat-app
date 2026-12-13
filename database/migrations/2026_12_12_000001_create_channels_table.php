<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * チャンネル（docs/design/data.md 2-2）。
     * 名前の重複は DB では禁止しない（見える範囲だけで調べるため。アプリ側で判定する）。
     */
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->enum('visibility', ['public', 'private']);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            // 並びは作成が古い順、同じ時刻は id の古い順（Q-13）
            $table->index(['created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channels');
    }
};
