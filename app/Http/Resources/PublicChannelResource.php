<?php

namespace App\Http\Resources;

use App\Models\Channel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 公開API の、チャンネル一覧の1件（permissions-api.md 3-3、PA-06）。
 * 出す項目をここで絞る。日時は日本時間の ISO 8601（`+09:00`）。
 *
 * @mixin Channel
 */
class PublicChannelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'creator_name' => $this->creator->name,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
