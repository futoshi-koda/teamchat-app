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
    /**
     * 検索結果の行の移動先（F-22。PA-04）。対象の位置の SC-05 へ移す。
     *
     * 見られないメッセージは、URL の解決（Route::bind）で 404。削除済みでも解決するので、押す前に削除されていても
     * 404 にせず、枠の位置へ移す（PA-10）。最新の50件に入っていなければ、対象を含むところまで `pages` を広げる（SD-05）。
     * 返信は、元メッセージの位置でスレッドを開き、`hit` で返信を目立たせる（permissions-api.md 2-1・2-3）。
     */
    public function show(Message $message): RedirectResponse
    {
        $isReply = $message->parent_id !== null;
        $anchor = $isReply ? Message::withTrashed()->findOrFail($message->parent_id) : $message;

        // 画面の一覧（返信を除く・削除済みを含む）で、対象より新しいものの数。50件ごとに1ページ
        $newer = Message::query()
            ->inChannelList($anchor->channel)
            ->where(fn ($query) => $query
                ->where('created_at', '>', $anchor->created_at)
                ->orWhere(fn ($same) => $same->where('created_at', $anchor->created_at)->where('id', '>', $anchor->id)))
            ->count();
        $pages = intdiv($newer, (int) config('chat.messages_per_page')) + 1;

        return redirect(ChannelUrl::show(
            $anchor->channel,
            ['pages' => $pages, 'thread' => $isReply ? $anchor->id : null, 'hit' => $message->id],
            'm'.$anchor->id,
        ));
    }

    /** 投稿。`{channel}` の解決が「見られる」ことを確かめる（外された人は 404。E-09）。戻り先は pages を外して最新の位置 */
    public function store(StoreMessageRequest $request, Channel $channel): RedirectResponse
    {
        Message::create([
            'channel_id' => $channel->id,
            'user_id' => $request->user()->id,
            'body' => $request->validated('body'),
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
