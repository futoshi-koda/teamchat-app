@extends('layouts.app')

@section('title', $channel->name)

@section('content')
    {{-- SC-05。メッセージの一覧と投稿欄は、実装単位4「メッセージ」で足す（#latest の位置もそのとき） --}}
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
@endsection
