@extends('layouts.app')

@section('title', 'ページが見つかりません')

@section('content')
    {{-- SC-10。存在しないURLと、見られない・権限のないチャンネルのURLで、文言も表示も同じにする（SD-17、PA-01、R-01）。
         「権限」「非公開」などの語は使わない --}}
    <div class="page">
        <div class="empty">
            <div class="empty__title">ページが見つかりません</div>
            <div class="empty__text">URLを確認するか、チャンネル一覧から探してください</div>
            <a class="btn" href="{{ route('channels.index') }}" style="margin-top:var(--sp-3)">チャンネル一覧を見る</a>
        </div>
    </div>
@endsection
