<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageRequest;
use App\Http\Requests\UpdateMessageRequest;
use App\Models\Channel;
use App\Models\Message;
use App\Support\ChannelUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * メッセージの投稿・編集・削除（SC-05 / F-16〜F-18）。返信の編集・削除も、同じ入口を使う（DD-02）。
 *
 * 見られないチャンネルは、URL の解決（Route::bind）の段階で 404。本人だけの操作は MessagePolicy（本人でなければ 404。PA-01）で、
 * 呼ぶのはルートの can: ミドルウェア（PA-13）。戻り先は ChannelUrl で作る（位置の規則。PA-09）。
 */
class MessageController extends Controller
{
    /** 投稿。`{channel}` の解決が「見られる」ことを確かめる（外された人は 404。E-09）。戻り先は pages を外して最新の位置 */
    public function store(StoreMessageRequest $request, Channel $channel): RedirectResponse
    {
        Message::create([
            'channel_id' => $channel->id,
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
            'created_at' => now(),
        ]);

        return redirect(ChannelUrl::show($channel, [], 'latest'));
    }

    /**
     * 編集の保存。本文が変わったときだけ、本文を更新して「編集済み」にする（Q-25、R-05）。
     * 前後の空白を除いた本文が同じなら、何もしない。一度付いた印は消さない。
     */
    public function update(UpdateMessageRequest $request, Message $message): RedirectResponse
    {
        $body = $request->validated('body');

        if ($body !== $message->body) {
            // 権限の確認のあとに別の操作で削除されることがあるので、削除されていない行だけを更新する（SoftDeletes のスコープが
            // deleted_at IS NULL を付ける）。0件なら削除済みで、本文を書き戻さず 404（BH-02、E-06。CHECK 制約の 500 にしない）
            $updated = Message::query()->whereKey($message->getKey())->update(['body' => $body, 'is_edited' => true]);

            abort_if($updated === 0, 404);
        }

        return $this->backTo($request, $message);
    }

    /** 削除の確定。すでに削除済みなら、何も変えずに戻す（成功扱い。BH-02、E-07） */
    public function destroy(Request $request, Message $message): RedirectResponse
    {
        $message->softDeleteWithBody();

        return $this->backTo($request, $message);
    }

    /** 元の画面の状態へ戻す。`pages`・`thread` を保ち、`edit`・`delete` を外し、位置は元メッセージのID（permissions-api.md 2-3） */
    private function backTo(Request $request, Message $message): RedirectResponse
    {
        $state = ['pages' => $request->input('pages'), 'thread' => $request->input('thread')];

        return redirect(ChannelUrl::show($message->channel, $state, 'm'.$message->anchorId()));
    }
}
