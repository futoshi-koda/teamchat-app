<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=1280">
    <title>@yield('title')｜チームチャットアプリ</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
{{-- ログイン後の画面の枠（SC-03〜）。上部バー・サイドバーは screens.md 3-1 --}}
<div class="app">
    <header class="topbar">
        <div class="topbar__brand"><span class="brandmark">チ</span>チームチャットアプリ</div>
        {{-- 検索欄（SC-09 への入口。F-22）。ボタンはなく、Enter で送る。エラーはこの欄に出さず、SC-09 の欄の下に出す（SD-03）。
             キーワードは SC-09 の欄に入るので、ここは常に空（SD-29） --}}
        <form class="topbar__search" method="GET" action="{{ route('search') }}" role="search">
            <label class="search-input">
                <svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5 14 14" stroke-linecap="round"/></svg>
                <input type="text" name="q" placeholder="メッセージを検索" aria-label="メッセージを検索" autocomplete="off">
            </label>
        </form>
        {{-- 未ログインでも 404 画面はこの枠を使う（POST /no-such など）ので、ユーザーが無くても壊さない --}}
        @auth
        <div class="topbar__me">
            <span class="nm">{{ auth()->user()->name }}</span>
            {{-- 見た目はモックのリンク。実体は POST（PA-07） --}}
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="topbar__logout">ログアウト</button>
            </form>
        </div>
        @endauth
    </header>
    <div @class(['app__body', 'app__body--thread' => View::hasSection('aside')])>
        {{-- $sidebarChannels と $selectedChannelId は、AppServiceProvider の View Composer が渡す --}}
        <nav class="sidebar">
            <div class="side-group">チャンネル</div>
            @forelse ($sidebarChannels as $sideChannel)
                {{-- チャンネルへの入口は #latest（permissions-api.md 2-1、PA-09） --}}
                <a @class(['side-item', 'is-selected' => $sideChannel->id === $selectedChannelId]) href="{{ route('channels.show', $sideChannel) }}#latest">
                    <span class="sig">@include('partials.channel-sig', ['channel' => $sideChannel])</span>
                    <span class="nm">{{ $sideChannel->name }}</span>
                </a>
            @empty
                <div class="side-empty">チャンネルがありません</div>
            @endforelse
            <div class="side-foot"><a href="{{ route('channels.index') }}">チャンネル一覧を見る</a></div>
        </nav>
        {{-- 既定は面ぜんたいがスクロールする。チャンネル画面だけは、一覧がスクロールして投稿欄が下に残るよう、main-class を差し替える --}}
        <main class="main @yield('main-class', 'main--scroll')">
            @yield('content')
        </main>
        {{-- スレッドのパネル（SC-06）。SC-05 の右に開く。開いているときだけ、画面が aside を渡す（グリッドの列も、これがあるかどうかで決まる） --}}
        @yield('aside')
    </div>
</div>
@stack('scripts')
</body>
</html>
