<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChannelRequest;
use App\Models\Channel;
use App\Models\Message;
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
 * 作成者だけの操作は ChannelPolicy（作成者でなければ 404。PA-01）。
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

    /** SC-05。メッセージの一覧と投稿欄は実装単位4で足す */
    public function show(Channel $channel): View
    {
        return view('channels.show', ['channel' => $channel]);
    }

    /** SC-07 */
    public function edit(Channel $channel): View
    {
        $this->authorize('update', $channel);

        return view('channels.edit', ['channel' => $channel]);
    }

    public function update(ChannelRequest $request, Channel $channel): RedirectResponse
    {
        $this->authorize('update', $channel);

        // 公開範囲と作成者は変えない（F-10、R-04）
        $channel->update($request->safe()->only(['name', 'description']));

        return redirect(route('channels.show', $channel).'#latest');
    }

    /** SC-11 */
    public function confirmDestroy(Channel $channel): View
    {
        $this->authorize('delete', $channel);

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
        $this->authorize('delete', $channel);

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
