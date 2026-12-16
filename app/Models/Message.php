<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Message extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** 編集日時は残さないので updated_at は持たない（DD-04） */
    const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'is_edited' => 'boolean',
    ];

    /**
     * 削除する。本文を NULL にして、deleted_at を入れる（DD-01）。**1回の更新**で行う。
     *
     * Laravel 標準の `delete()`（SoftDeletes）は deleted_at を入れるだけで本文を消さないので、
     * メッセージの削除はここだけを使う（`delete()` を呼ばない）。DB の CHECK 制約が最後の守り。
     * すでに削除済みなら何も変えない（二重に押されても成功扱い。BH-02）。
     *
     * @return bool このとき削除したなら true、すでに削除済みで何もしなかったなら false
     */
    public function softDeleteWithBody(): bool
    {
        $deleted = static::withTrashed()
            ->whereKey($this->getKey())
            ->whereNull($this->getDeletedAtColumn())
            ->update(['body' => null, $this->getDeletedAtColumn() => $this->freshTimestamp()]) === 1;

        if ($deleted) {
            $this->refresh();
        }

        return $deleted;
    }

    /** チャンネルに並ぶメッセージ（返信を除く）。画面では削除済みも含める（data.md 3-2） */
    public function scopeInChannelList(Builder $query, Channel $channel): Builder
    {
        return $query->withTrashed()
            ->where('channel_id', $channel->id)
            ->whereNull('parent_id');
    }

    /**
     * 画面で位置を表す元メッセージのID。返信なら元メッセージ（`parent_id`）、そうでなければ自分（permissions-api.md 2-1、PA-09）
     */
    public function anchorId(): int
    {
        return $this->parent_id ?? $this->id;
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** 返信の元メッセージ（返信でなければ null） */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
