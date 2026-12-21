<?php

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 公開API の、メッセージ一覧の1件（permissions-api.md 3-4、PA-06）。
 * 出す項目は6つだけ。メールアドレス・ユーザーID・削除日時・返信の本文は出さない。
 * `replies_count`（withCount）は、削除された返信を数えない（SoftDeletes の既定。Q-36）。
 *
 * @mixin Message
 */
class PublicMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author_name' => $this->user->name,
            'created_at' => $this->created_at->toIso8601String(),
            'is_edited' => $this->is_edited,
            'reply_count' => $this->replies_count,
        ];
    }
}
