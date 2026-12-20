@extends('layouts.app')

@section('title', 'メッセージを検索')

@section('content')
    {{-- SC-09（screens.md 3-4）。結果と0件を同じ画面で出す。キーワードなし・入力エラーのときは、欄だけ（SD-12、SD-29） --}}
    <div class="page">
        <h1 class="h-title">メッセージを検索</h1>

        <form method="GET" action="{{ route('search') }}" @class(['field', 'is-error' => $error !== null]) style="margin:var(--sp-5) 0 var(--sp-6);max-width:560px">
            <div class="inline-2">
                <input class="input" type="text" name="q" value="{{ $keyword }}" aria-label="キーワード" placeholder="メッセージを検索">
                <button type="submit" class="btn btn--primary">検索</button>
            </div>
            {{-- エラーは欄の下（上部バーには出さない。SD-03） --}}
            @if ($error !== null)
                <div class="err">{{ $error }}</div>
            @endif
        </form>

        @if ($searched)
            @if ($total === 0)
                {{-- No.8。件数は出さない --}}
                <div class="empty">
                    <div class="empty__title">「{{ $keyword }}」に一致するメッセージはありません</div>
                    <div class="empty__text">別のキーワードで試すか、キーワードを短くしてください。</div>
                </div>
            @else
                {{-- No.3。N は全体の件数 --}}
                <p class="t-caption" style="margin-bottom:var(--sp-3)">「{{ $keyword }}」の検索結果　{{ number_format($total) }}件</p>
                <div class="rows">
                    @foreach ($results as $result)
                        {{-- No.4・5・6。行全体が、対象の位置へ移るリンク（PA-04）。本文は SearchExcerpt がエスケープして、強調を付ける --}}
                        <a class="row" href="{{ route('messages.show', $result) }}">
                            <div class="row__main">
                                <div class="result__meta">
                                    <span class="result__ch"><span class="sig">@include('partials.channel-sig', ['channel' => $result->channel])</span> {{ $result->channel->name }}</span>
                                    @if ($result->parent_id !== null)
                                        <span class="badge">返信</span>
                                    @endif
                                    <span>·</span>
                                    <span>{{ $result->user->name }}</span>
                                    <span>·</span>
                                    <span>{{ $result->created_at->format('Y/m/d H:i') }}</span>
                                </div>
                                <div class="t-body">{{ App\Support\SearchExcerpt::html($result->body, $keywords, (int) config('chat.search.excerpt_length')) }}</div>
                            </div>
                        </a>
                    @endforeach
                </div>

                {{-- No.7。21件以上のとき。先頭には「前」、最後には「次」を出さない（SD-05） --}}
                @if ($lastPage > 1)
                    <div class="older" style="gap:var(--sp-4);margin:var(--sp-5) 0 0">
                        @if ($page > 1)
                            <a href="{{ route('search', ['q' => $keyword] + ($page > 2 ? ['page' => $page - 1] : [])) }}">前のページ</a>
                        @endif
                        @if ($page < $lastPage)
                            <a href="{{ route('search', ['q' => $keyword, 'page' => $page + 1]) }}">次のページ</a>
                        @endif
                    </div>
                @endif
            @endif
        @endif
    </div>
@endsection
