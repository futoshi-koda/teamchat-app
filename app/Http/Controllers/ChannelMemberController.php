<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreChannelMemberRequest;
use App\Models\Channel;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * プライベートチャンネルのメンバー管理（SC-08 / F-12〜F-14）。
 *
 * 見られないチャンネルは URL の解決（Route::bind）の段階で、作成者でない・公開チャンネルは
 * ChannelPolicy::manageMembers で、どちらも 404 になる。呼ぶのはルートの can: ミドルウェア（PA-13）。
 */
class ChannelMemberController extends Controller
{
    /** SC-08。作成者を先頭に、あとは ID の順（channel_user は追加日時を持たない。SD-28 ①） */
    public function index(Channel $channel): View
    {
        $members = $channel->members()
            ->orderByRaw('users.id = ? desc', [$channel->created_by])
            ->orderBy('users.id')
            ->get();

        return view('channels.members', ['channel' => $channel, 'members' => $members]);
    }

    /**
     * F-13。追加された人は、その時点から見られて書ける（追加前のメッセージも読める。Q-15）。
     * 二重押しの防止は作らない（E-15、BH-05）。二重に送られたときは、2回目が入力チェックで「すでにメンバー」になる。
     * 追加は、すでにいれば何もしない形（syncWithoutDetaching）にして、確認と保存のあいだに別の追加が入っても、
     * 主キー違反の例外になりにくくしている（完全には防げない。まれなので許容する）。
     */
    public function store(StoreChannelMemberRequest $request, Channel $channel): RedirectResponse
    {
        $channel->members()->syncWithoutDetaching([$request->foundUser()->id]);

        return redirect()->route('channels.members.index', $channel);
    }

    /** F-14。作成者・メンバーでない人は 404（E-08。作成者の「外す」は画面で無効にしている） */
    public function destroy(Channel $channel, User $user): RedirectResponse
    {
        abort_if($channel->isCreatedBy($user), 404);

        // 書いたメッセージは残す（Q-16）。外された人は、このチャンネルを見られなくなる。
        // 消えた行が0なら、メンバーではなかった（二重に押した2回目など）ので 404（E-08）。確認と削除は1回の処理で行う
        abort_if($channel->members()->detach($user->id) === 0, 404);

        return redirect()->route('channels.members.index', $channel);
    }
}
