<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChannelRequest;
use App\Models\Channel;
use App\Models\Message;
use App\Support\ChannelUrl;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * チャンネルの一覧・作成・表示・編集・削除（SC-03〜SC-05・SC-07・SC-11 / F-05〜F-11）。
 *
 * 見られないチャンネルは、URL の解決（RouteServiceProvider の Route::bind）の段階で 404 になる。
 * 作成者だけの操作は ChannelPolicy（作成者でなければ 404。PA-01）で、呼ぶのはルートの can: ミドルウェア（PA-13）。
 */
class ChannelController extends Controller
{
    public const MESSAGE_NAME_MISMATCH = 'チャンネル名が一致しません';

    /** SC-03 */
    public function index(Request $request): View
    {
        $channels = Channel::query()
            ->visibleTo($request->user())
            ->with('creator')
            ->ordered()
            ->get();

        return view('channels.index', ['channels' => $channels]);
    }

    /** SC-04 */
    public function create(): View
    {
        return view('channels.create');
    }

    public function store(ChannelRequest $request): RedirectResponse
    {
        $user = $request->user();

        $channel = DB::transaction(function () use ($request, $user) {
            $channel = Channel::create([
                ...$request->safe()->only(['name', 'description', 'visibility']),
                'created_by' => $user->id,
            ]);

            // 作った人は、追加の操作なしでメンバーになる。メンバーの行を持つのはプライベートだけ（DD-03）
            if ($channel->isPrivate()) {
                $channel->members()->attach($user->id);
            }

            return $channel;
        });

        return redirect(route('channels.show', $channel).'#latest');
    }

    /**
     * SC-05。メッセージの一覧（最新 50 × pages 件）・投稿欄・編集中・削除の確認。
     * 画面の状態は URL のクエリ（pages・thread・edit・delete）で表し、不正な値はエラーにせず通常の表示にする（PA-03）。
     */
    public function show(Request $request, Channel $channel): View
    {
        $perPage = (int) config('chat.messages_per_page');
        $pages = ChannelUrl::positiveInt($request->query('pages')) ?? 1;

        // 削除済みも含めて、最新から並べ、1件多く読んで「さらに古いメッセージ」があるかを知る（SD-04）。返信件数は削除済みも数える（data.md 3-2）
        $latest = Message::query()
            ->inChannelList($channel)
            ->with('user')
            ->withCount(['replies as replies_count' => fn ($query) => $query->withTrashed()])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($perPage * $pages + 1)
            ->get();

        $hasOlder = $latest->count() > $perPage * $pages;
        $messages = $latest->take($perPage * $pages)->reverse()->values();

        // スレッド（SC-06）。このチャンネルの、返信でないメッセージ（削除済みも）のときだけ開く。`pages` の範囲の外でもよい。
        // 存在しない・返信・他のチャンネルのIDは、エラーにせずパネルなしで出す（PA-03、TP-5-08）
        $thread = null;
        $replies = collect();
        $threadId = ChannelUrl::positiveInt($request->query('thread'));
        if ($threadId !== null) {
            $thread = Message::query()->inChannelList($channel)->with('user')->find($threadId);
        }
        if ($thread !== null) {
            // 返信は全件（ページ分けしない。SD-22）。古いものが上。削除済みも枠で出し、件数にも数える（Q-29）
            $replies = $thread->replies()->withTrashed()->with('user')->orderBy('created_at')->orderBy('id')->get();
        }

        // edit・delete は、画面に出ている（本体の一覧とスレッドの返信）自分の削除されていないメッセージのときだけ有効。
        // 両方あれば edit だけ（TP-4-04）
        $visible = $messages->concat($replies);
        $target = function (string $key) use ($request, $visible) {
            $id = ChannelUrl::positiveInt($request->query($key));
            $message = $id === null ? null : $visible->firstWhere('id', $id);

            return $message !== null && $request->user()->can('update', $message) ? $message->id : null;
        };
        $editId = $target('edit');
        $deleteId = $editId === null ? $target('delete') : null;

        // hit は、検索から来たときの目印。画面に出ている行（一覧とスレッドの返信）のIDのときだけ目立たせる。不正は無視（PA-03）
        $hitId = ChannelUrl::positiveInt($request->query('hit'));
        $hitId = $hitId !== null && $visible->contains('id', $hitId) ? $hitId : null;

        return view('channels.show', [
            'hitId' => $hitId,
            'channel' => $channel,
            'messages' => $messages,
            'hasOlder' => $hasOlder,
            'pages' => $pages,
            'editId' => $editId,
            'deleteId' => $deleteId,
            'thread' => $thread,
            'replies' => $replies,
        ]);
    }

    /** SC-07。作成者だけ（ルートの can:update。PA-13） */
    public function edit(Channel $channel): View
    {
        return view('channels.edit', ['channel' => $channel]);
    }

    public function update(ChannelRequest $request, Channel $channel): RedirectResponse
    {
        // 公開範囲と作成者は変えない（F-10、R-04）
        $channel->update($request->safe()->only(['name', 'description']));

        return redirect(route('channels.show', $channel).'#latest');
    }

    /** SC-11。作成者だけ（ルートの can:delete。PA-13） */
    public function confirmDestroy(Channel $channel): View
    {
        // 件数は削除済みも含めた実際の数。メッセージ＝親のない行、返信＝親のある行（data.md 3-2、Q-14）
        $rows = Message::withTrashed()->where('channel_id', $channel->id);

        return view('channels.delete', [
            'channel' => $channel,
            'messageCount' => (clone $rows)->whereNull('parent_id')->count(),
            'replyCount' => (clone $rows)->whereNotNull('parent_id')->count(),
        ]);
    }

    public function destroy(Request $request, Channel $channel): RedirectResponse
    {
        // 前後の空白を除いて完全一致のときだけ削除する（SD-11、E-10）
        if (Text::normalize($request->input('name')) !== $channel->name) {
            throw ValidationException::withMessages(['name' => self::MESSAGE_NAME_MISMATCH])
                ->redirectTo(route('channels.delete', $channel));
        }

        // メッセージ・返信・メンバーの対応は、外部キーの連鎖で一緒に消える。1回の処理で行う（E-11）
        DB::transaction(fn () => $channel->delete());

        return redirect()->route('channels.index');
    }
}
