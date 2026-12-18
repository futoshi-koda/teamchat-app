<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReplyRequest;
use App\Models\Message;
use App\Support\ChannelUrl;
use Illuminate\Http\RedirectResponse;

/**
 * 返信の投稿（SC-06 / F-19）。返信の編集・削除は、メッセージと同じ入口（MessageController。DD-02）。
 *
 * 見られないチャンネルは、URL の解決（Route::bind('message')）の段階で 404。返信への返信は MessagePolicy::reply で 404（PA-14）。
 * 呼ぶのはルートの can: ミドルウェア（PA-13）。元メッセージが削除済みでも付けられる（R-06）。
 */
class ReplyController extends Controller
{
    public function store(StoreReplyRequest $request, Message $message): RedirectResponse
    {
        // チャンネルは、リクエストからは受け取らず、元メッセージから写す（data.md 2-5）
        Message::create([
            'channel_id' => $message->channel_id,
            'parent_id' => $message->id,
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
        ]);

        return redirect(ChannelUrl::show(
            $message->channel,
            ['pages' => $request->input('pages'), 'thread' => $message->id],
            'm'.$message->id,
        ));
    }
}
