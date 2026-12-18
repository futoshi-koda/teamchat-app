<?php

namespace App\Http\Requests;

use App\Models\Message;
use App\Support\ChannelUrl;

/**
 * 返信の投稿（SC-06 の返信欄 / F-19）。本文の規則は、チャンネルのメッセージと同じ（F-27）。
 * エラーは、スレッドを開いたまま（`pages`・`thread` を保ち）元メッセージの位置へ戻し、返信欄の下に出す（permissions-api.md 2-1、PA-09）。
 */
class StoreReplyRequest extends MessageBodyRequest
{
    protected $errorBag = 'reply';

    protected function getRedirectUrl(): string
    {
        /** @var Message $parent */
        $parent = $this->route('message');

        return ChannelUrl::show(
            $parent->channel,
            ['pages' => $this->input('pages'), 'thread' => $parent->id],
            'm'.$parent->id,
        );
    }
}
