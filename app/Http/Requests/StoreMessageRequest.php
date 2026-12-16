<?php

namespace App\Http\Requests;

use App\Models\Channel;
use App\Support\ChannelUrl;

/**
 * チャンネルへのメッセージの投稿（SC-05 の投稿欄 / F-16）。
 * エラーは、投稿の戻り先と同じ位置（`pages` を外して `#latest`）へ戻し、投稿欄の下に出す（permissions-api.md 2-1、PA-09）。
 */
class StoreMessageRequest extends MessageBodyRequest
{
    protected $errorBag = 'post';

    protected function getRedirectUrl(): string
    {
        /** @var Channel $channel */
        $channel = $this->route('channel');

        return ChannelUrl::show($channel, [], 'latest');
    }
}
