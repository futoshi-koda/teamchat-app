<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=1280">
    <title>@yield('title')｜チームチャットアプリ</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
{{-- ログイン後の画面の枠（SC-03〜）。上部バーは screens.md 3-1。サイドバーは実装単位2「チャンネル」で足す --}}
<div class="app">
    <header class="topbar">
        <div class="topbar__brand"><span class="brandmark">チ</span>チームチャットアプリ</div>
        {{-- 検索欄は実装単位6「検索」で動かす。いまは見た目だけ --}}
        <div class="topbar__search">
            <div class="search-input">
                <svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="7" cy="7" r="4.5"/><path d="M10.5 10.5 14 14" stroke-linecap="round"/></svg>
                <span>メッセージを検索</span>
            </div>
        </div>
        <div class="topbar__me">
            <span class="nm">{{ auth()->user()->name }}</span>
            {{-- 見た目はモックのリンク。実体は POST（PA-07） --}}
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="topbar__logout">ログアウト</button>
            </form>
        </div>
    </header>
    <div class="app__body" style="grid-template-columns:minmax(0,1fr)">
        <main class="main main--scroll">
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
