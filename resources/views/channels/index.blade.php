@extends('layouts.app')

@section('title', 'チャンネル一覧')

@section('content')
    {{-- SC-03。見られるチャンネルだけ、作成が古い順に並べる（Q-13） --}}
    <div class="page">
        <div class="page__head">
            <div>
                <h1 class="h-title">チャンネル一覧</h1>
                <p class="t-caption" style="margin-top:4px">公開チャンネルは、ログインしている社員なら誰でも読み書きできます。</p>
            </div>
            <a class="btn btn--primary" href="{{ route('channels.create') }}"><svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M8 3.5v9M3.5 8h9"/></svg>チャンネルを作る</a>
        </div>

        @if ($channels->isEmpty())
            {{-- 見られるチャンネルが0件（SD-25） --}}
            <div class="empty">
                <div class="empty__title">チャンネルがありません</div>
                <a class="btn btn--primary" href="{{ route('channels.create') }}" style="margin-top:var(--sp-3)">チャンネルを作る</a>
            </div>
        @else
            <div class="rows">
                @foreach ($channels as $channel)
                    @php($mine = $channel->isCreatedBy(auth()->user()))
                    <div class="row">
                        <div class="row__main">
                            <div class="row__title">
                                <span class="sig">@include('partials.channel-sig', ['channel' => $channel])</span>{{ $channel->name }}
                                @if ($channel->isPrivate())
                                    <span class="badge badge--private">プライベート</span>
                                @else
                                    <span class="badge badge--public">公開</span>
                                @endif
                            </div>
                            <div class="row__sub">
                                @if ($channel->description !== null){{ $channel->description }}　·　@endif作成者：{{ $channel->creator->name }}
                            </div>
                        </div>
                        <div class="row__acts">
                            {{-- 「メンバー」は自分が作ったプライベートだけ。リンク先は実装単位3で作る（SD-26） --}}
                            @if ($mine && $channel->isPrivate())
                                {{-- TODO(#6): メンバー管理（SC-08）のルートができたら route('channels.members', $channel) に直す。それまでは 404（SD-26） --}}
                                <a class="btn btn--sm" href="{{ url('/channels/'.$channel->id.'/members') }}">メンバー</a>
                            @endif
                            {{-- 「編集」は自分が作った行だけ（公開・プライベートとも） --}}
                            @if ($mine)
                                <a class="btn btn--sm" href="{{ route('channels.edit', $channel) }}">編集</a>
                            @endif
                            <a class="btn btn--sm" href="{{ route('channels.show', $channel) }}#latest">開く</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection
