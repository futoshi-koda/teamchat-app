<?php

namespace App\Models;

use App\Support\SearchKeywords;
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
     * 公開API に出すメッセージ（返信を除く・削除済みも除く。data.md 3-2、PA-15）。
     * 一覧の対象は画面と同じ定義（scopeInChannelList）から、削除済みを引いたもの。
     */
    public function scopeForPublicApi(Builder $query, Channel $channel): Builder
    {
        return $query->inChannelList($channel)->withoutTrashed();
    }

    /** 件数を1ページの件数で区切ったときのページ数（端数は切り上げ。0件は0ページ）。公開API の最後のページの判定に使う */
    public static function pageCount(int $total, int $perPage): int
    {
        return intdiv($total + $perPage - 1, $perPage);
    }

    /** 古い順。同じ日時は ID の古い順（公開API の並び。Q-40） */
    public function scopeOldestFirst(Builder $query): Builder
    {
        return $query->orderBy('created_at')->orderBy('id');
    }

    /** 新しい順。同じ日時は ID の新しい順（チャンネル画面の最新から読む順と、検索結果の並び。Q-24・Q-34） */
    public function scopeNewestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * 画面の一覧（返信を除く・削除済みを含む）で、チャンネル画面の最新から数えて、このメッセージが入る `pages`。
     * 「新しい順」（scopeNewestFirst）でこのメッセージより前にあるものを数え、1ページの件数ごとに区切る。
     * 検索結果から移るとき、対象が見える `pages` を求めるのに使う（permissions-api.md 2-3）。返信ではなく、元メッセージで呼ぶ。
     */
    public function pagesToReveal(): int
    {
        $newer = static::query()
            ->inChannelList($this->channel)
            ->where(fn (Builder $query) => $query
                ->where('created_at', '>', $this->created_at)
                ->orWhere(fn (Builder $same) => $same->where('created_at', $this->created_at)->where('id', '>', $this->id)))
            ->count();

        return intdiv($newer, (int) config('chat.messages_per_page')) + 1;
    }

    /**
     * 見られるチャンネルの中のメッセージ（返信を含む。data.md 3-1）。
     * URL の解決（Route::bind('message')）と検索が、同じこの定義を使う。削除済みを含めるかは、呼ぶ側が決める。
     */
    public function scopeInVisibleChannels(Builder $query, User $user): Builder
    {
        return $query->whereHas('channel', fn (Builder $channel) => $channel->visibleTo($user));
    }

    /**
     * 検索の対象（F-22・F-23）。見られるチャンネルの、削除されていないメッセージと返信の本文で、
     * すべてのキーワードを含むもの（AND）。削除済みは SoftDeletes の既定で除く（data.md 3-2）。
     *
     * 本文（utf8mb4_bin）とキーワードの両辺を小文字にして LIKE で比べる（DD-09）。
     * `\` `%` `_` はただの文字として探す。
     *
     * @param  list<string>  $keywords  `SearchKeywords::split` の結果
     */
    public function scopeSearchableBy(Builder $query, User $user, array $keywords): Builder
    {
        $query->inVisibleChannels($user);

        foreach ($keywords as $keyword) {
            $query->whereRaw(
                "LOWER(messages.body) LIKE LOWER(?) ESCAPE '\\\\'",
                ['%'.SearchKeywords::escapeLike($keyword).'%'],
            );
        }

        return $query;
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
