<?php

namespace App\Http\Requests;

use App\Models\Message;
use App\Support\ChannelUrl;

/**
 * メッセージ（返信を含む）の編集の保存（SC-05 の編集中 / F-17）。
 * エラーは、**編集中のまま**（`edit` を外さず）同じ位置へ戻し、入力欄の下に出す（permissions-api.md 2-1、screens.md 3-2 No.18）。
 */
class UpdateMessageRequest extends MessageBodyRequest
{
    protected $errorBag = 'edit';

    protected function getRedirectUrl(): string
    {
        /** @var Message $message */
        $message = $this->route('message');

        return ChannelUrl::show(
            $message->channel,
            $this->screenState() + ['edit' => $message->id],
            'm'.$message->anchorId(),
        );
    }
}
