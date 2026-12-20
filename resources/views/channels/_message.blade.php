{{--
    メッセージの1行（SC-05 No.8〜19・SC-06 No.3・No.5。docs/design/screens.md）。チャンネルの一覧と、スレッドのパネル（元メッセージ・返信）の両方に使う。
    受け取るもの: $message（user を読み込み済み。replies_count は一覧の元メッセージだけ）、$channel、$pages、
                  $editId・$deleteId（編集中・削除の確認にするメッセージのID。なければ null）、$thread（開いているスレッドの元ID。なければ null）、
                  $hitId（検索から来たときの、目立たせる行のID。省略・なしは null。パネルの元メッセージには付けない。SD-05）、
                  $origin（パネルの元メッセージ。省略は false）、$inThread（パネルの返信。省略は false）、$originInList（元メッセージが一覧にもあるか。省略は true）
    パネルの元メッセージは、ホバー操作と「返信N件」を出さない（SD-10）。id は、一覧に同じメッセージがあるとき（$originInList）は付けない（重なるため）。
                  pages の範囲の外で一覧にないときは付ける（閉じる・返信の戻り先の #m{ID} の行き先になる）。
    パネルの返信は「返信」を出さない（返信への返信はできない。R-08）。
    本文は {{ }} でエスケープし、改行は CSS の pre-line で出す。.msg__body の中に余計な空白を入れない。
--}}
@php
    $origin = $origin ?? false;
    $inThread = $inThread ?? false;
    $isDeleted = $message->trashed();
    $editing = ! $origin && $message->id === $editId;
    $confirming = ! $origin && $message->id === $deleteId;
    $here = 'm'.$message->anchorId();
    $state = ['pages' => $pages, 'thread' => $thread];
    // 「返信」は一覧の行だけ（削除済みにも出す。SD-09）。「編集」「削除」は自分の削除されていないメッセージだけ。サーバー側でも MessagePolicy が確認する
    $canReply = ! $origin && ! $inThread;
    $canEdit = ! $origin && auth()->user()->can('update', $message);
@endphp
<article @if (! $origin || ! ($originInList ?? true)) id="m{{ $message->id }}" @endif @class(['msg', 'msg--deleted' => $isDeleted, 'is-hit' => ! $origin && $message->id === ($hitId ?? null)])>
    @if (($canReply || $canEdit) && ! ($editing || $confirming))
        <div class="msg__acts">
            @if ($canReply)
                <a class="icon-btn" title="返信" aria-label="返信" href="{{ App\Support\ChannelUrl::show($channel, ['pages' => $pages, 'thread' => $message->id], 'm'.$message->id) }}"><svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M2.5 3.5h11v7h-6l-3 2.5v-2.5h-2z"/></svg></a>
            @endif
            @if ($canEdit)
                <a class="icon-btn" title="編集" aria-label="編集" href="{{ App\Support\ChannelUrl::show($channel, $state + ['edit' => $message->id], $here) }}"><svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M11 2.6 13.4 5 5.4 13H3v-2.4z"/></svg></a>
                <a class="icon-btn" title="削除" aria-label="削除" href="{{ App\Support\ChannelUrl::show($channel, $state + ['delete' => $message->id], $here) }}"><svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.6 8.5h5.8l.6-8.5"/></svg></a>
            @endif
        </div>
    @endif
    <span class="avatar {{ $message->user->avatarClass() }}">{{ $message->user->avatarInitials() }}</span>
    <div>
        <div class="msg__head">
            <span class="msg__name">{{ $message->user->name }}</span>
            <span class="msg__time">{{ $message->created_at->format('Y/m/d H:i') }}</span>
        </div>
        @if ($isDeleted)
            <div class="msg__deleted-note">このメッセージは削除されました</div>
        @elseif ($editing)
            {{-- 編集中（No.18）。エラーは入力欄の下。入力値は、編集のエラーで戻ってきたときだけ使う --}}
            @php
                $failed = $errors->hasBag('edit');
                $editBody = $failed ? old('body', $message->body) : $message->body;
                $editError = $failed ? $errors->getBag('edit')->first('body') : '';
                $editLength = App\Support\Text::length($editBody);
                $limit = config('chat.limits.message_body');
            @endphp
            <form method="POST" action="{{ route('messages.update', $message) }}" class="msg-edit">
                @csrf
                @method('PATCH')
                @if ($pages > 1)<input type="hidden" name="pages" value="{{ $pages }}">@endif
                @if ($thread !== null)<input type="hidden" name="thread" value="{{ $thread }}">@endif
                <div @class(['field', 'is-error' => $editError !== ''])>
                    <textarea class="textarea" name="body" id="edit-body-{{ $message->id }}" aria-label="メッセージを編集" data-count="edit-count-{{ $message->id }}" data-limit="{{ $limit }}">{{ $editBody }}</textarea>
                    <div class="field-foot">
                        @if ($editError !== '')
                            <span class="err">{{ $editError }}</span>
                        @else
                            <span></span>
                        @endif
                        <span @class(['count', 'is-over' => $editLength > $limit]) id="edit-count-{{ $message->id }}">{{ number_format($editLength) }} / {{ number_format($limit) }} 文字</span>
                    </div>
                </div>
                <div class="inline-2">
                    <button type="submit" class="btn btn--primary btn--sm">保存</button>
                    <a class="btn btn--sm" href="{{ App\Support\ChannelUrl::show($channel, $state, $here) }}">やめる</a>
                </div>
            </form>
        @elseif ($confirming)
            {{-- 削除の確認（No.19）。名前の入力は求めない --}}
            <form method="POST" action="{{ route('messages.destroy', $message) }}" class="msg-confirm">
                @csrf
                @method('DELETE')
                @if ($pages > 1)<input type="hidden" name="pages" value="{{ $pages }}">@endif
                @if ($thread !== null)<input type="hidden" name="thread" value="{{ $thread }}">@endif
                <div class="msg-confirm__text">このメッセージを削除しますか？ 元に戻せません。</div>
                <div class="inline-2">
                    <button type="submit" class="btn btn--danger-solid btn--sm">削除する</button>
                    <a class="btn btn--sm" href="{{ App\Support\ChannelUrl::show($channel, $state, $here) }}">やめる</a>
                </div>
            </form>
        @else
            <div class="msg__body">{{ $message->body }}@if ($message->is_edited)<span class="msg__edited">編集済み</span>@endif</div>
        @endif
        {{-- 返信N件（No.14）。押すとスレッドが開く。削除済みの元メッセージにも、削除された返信も数えて出す。パネルの中には出さない --}}
        @if ($canReply && ($message->replies_count ?? 0) > 0)
            <a class="thread-link" href="{{ App\Support\ChannelUrl::show($channel, ['pages' => $pages, 'thread' => $message->id], 'm'.$message->id) }}"><svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M2.5 3.5h11v7h-6l-3 2.5v-2.5h-2z"/></svg>返信{{ $message->replies_count }}件</a>
        @endif
    </div>
</article>
