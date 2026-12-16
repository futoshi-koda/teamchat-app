@extends('layouts.app')

@section('title', $channel->name)

{{-- 一覧だけがスクロールして、ヘッダーと投稿欄は動かない（モックの .main） --}}
@section('main-class', 'main--chat')

@section('content')
    {{-- SC-05。画面の状態は URL のクエリ（pages・edit・delete）で表す（permissions-api.md 2-1） --}}
    <div class="ch-head">
        <div class="ch-head__main">
            <div class="ch-head__name"><span class="sig">@include('partials.channel-sig', ['channel' => $channel])</span>{{ $channel->name }}</div>
            @if ($channel->isPrivate())
                <span class="badge badge--private">プライベート</span>
            @else
                <span class="badge badge--public">公開</span>
            @endif
            {{-- 説明が空なら何も出さない（Q-11） --}}
            @if ($channel->description !== null)
                <span class="ch-head__desc">{{ $channel->description }}</span>
            @endif
        </div>
        {{-- 「編集」「削除」は作成者だけ（F-08）。サーバー側でも ChannelPolicy が確認する --}}
        @can('update', $channel)
            <div class="ch-head__acts">
                <a class="btn btn--sm" href="{{ route('channels.edit', $channel) }}"><svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M11 2.6 13.4 5 5.4 13H3v-2.4z"/></svg>編集</a>
                <a class="btn btn--sm btn--danger" href="{{ route('channels.delete', $channel) }}"><svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.6 8.5h5.8l.6-8.5"/></svg>削除</a>
            </div>
        @endcan
    </div>

    <div class="msg-list">
        {{-- No.6。押すと前の50件が上に加わり、いまの先頭のメッセージが見える位置にとどまる（SD-04） --}}
        @if ($hasOlder)
            <div class="older"><a href="{{ App\Support\ChannelUrl::show($channel, ['pages' => $pages + 1], 'm'.$messages->first()->id) }}">さらに古いメッセージを見る</a></div>
        @endif
        @php $previousDay = null; @endphp
        @foreach ($messages as $message)
            {{-- No.7。日付が変わる所（日本時間の0時。アプリのタイムゾーンは Asia/Tokyo） --}}
            @if ($message->created_at->toDateString() !== $previousDay)
                <div class="day-sep"><span>{{ $message->created_at->locale('ja')->isoFormat('YYYY年M月D日（ddd）') }}</span></div>
                @php $previousDay = $message->created_at->toDateString(); @endphp
            @endif
            @include('channels._message', ['message' => $message, 'thread' => null])
        @endforeach
        {{-- 入口のリンク（サイドバー・作成後・投稿後）は #latest で、ここ（一番下）が見える位置になる --}}
        <div id="latest"></div>
    </div>

    {{-- No.20〜22。投稿のエラーは、投稿欄の下に出す（エラーバッグ post） --}}
    @php
        $postFailed = $errors->hasBag('post');
        $postBody = $postFailed ? old('body', '') : '';
        $postError = $postFailed ? $errors->getBag('post')->first('body') : '';
        $postLength = App\Support\Text::length($postBody);
        $limit = config('chat.limits.message_body');
    @endphp
    <form class="composer" method="POST" action="{{ route('messages.store', $channel) }}">
        @csrf
        <div @class(['composer__box', 'is-error' => $postError !== ''])>
            <textarea class="composer__ta" name="body" aria-label="メッセージ" placeholder="#{{ $channel->name }} にメッセージを送る" data-count="post-count" data-limit="{{ config('chat.limits.message_body') }}">{{ $postBody }}</textarea>
            <div class="composer__foot">
                <span @class(['count', 'is-over' => $postLength > $limit]) id="post-count">{{ number_format($postLength) }} / {{ number_format($limit) }} 文字</span>
                <button type="submit" class="btn btn--primary btn--sm">送信</button>
            </div>
        </div>
        @if ($postError !== '')
            <div class="err composer__err">{{ $postError }}</div>
        @endif
    </form>
@endsection

@push('scripts')
    @include('channels._message-count-script')
@endpush
