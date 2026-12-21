<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Channel extends Model
{
    use HasFactory;

    public const PUBLIC = 'public';

    public const PRIVATE = 'private';

    protected $guarded = [];

    /**
     * 見られるチャンネル ＝ 公開、または自分が channel_user に入っているチャンネル（data.md 3-1）。
     *
     * 画面・サイドバー・名前の重複判定・URL の解決は、すべてこの定義を使う（ここ1か所）。
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->onlyPublic()
                ->orWhereExists(function ($sub) use ($user) {
                    $sub->selectRaw('1')
                        ->from('channel_user')
                        ->whereColumn('channel_user.channel_id', 'channels.id')
                        ->where('channel_user.user_id', $user->id);
                });
        });
    }

    /**
     * 公開チャンネル。「公開」の定義はここ1か所（見られるチャンネルの公開の枝と、公開API が同じものを使う。PA-15）。
     * ログイン状態は見ない。
     */
    public function scopeOnlyPublic(Builder $query): Builder
    {
        return $query->where('visibility', self::PUBLIC);
    }

    /** 作成が古い順。同じ時刻は ID の古い順（Q-13） */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('created_at')->orderBy('id');
    }

    public function isPrivate(): bool
    {
        return $this->visibility === self::PRIVATE;
    }

    public function isCreatedBy(User $user): bool
    {
        return $this->created_by === $user->id;
    }

    /** 作成者 */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** プライベートチャンネルのメンバー（公開チャンネルは行を持たない。DD-03） */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
