@extends('layouts.auth')

@section('title', '新規登録')

@section('content')
    <form method="POST" action="{{ route('register') }}">
        @csrf
        <div class="field @error('name') is-error @enderror">
            <label class="label" for="name">表示名<span class="req">*</span></label>
            <input class="input" id="name" name="name" value="{{ old('name') }}" autocomplete="name">
            <div class="field-foot">
                @error('name')
                    <span class="err">{{ $message }}</span>
                @else
                    <span class="help">メッセージに表示される名前です。</span>
                @enderror
                {{-- 文字数は Unicode のコードポイントで数える（mb_strlen と Array.from。SD-20） --}}
                <span class="count" id="name-count" data-limit="{{ config('chat.limits.user_name') }}">{{ mb_strlen(old('name', '')) }} / {{ config('chat.limits.user_name') }}</span>
            </div>
        </div>
        <div class="field @error('email') is-error @enderror">
            <label class="label" for="email">メールアドレス<span class="req">*</span></label>
            <input class="input" id="email" name="email" value="{{ old('email') }}" autocomplete="username">
            @error('email')
                <span class="err">{{ $message }}</span>
            @enderror
        </div>
        <div class="field @error('password') is-error @enderror">
            <label class="label" for="password">パスワード<span class="req">*</span></label>
            <input class="input" id="password" name="password" type="password" autocomplete="new-password">
            @error('password')
                <span class="err">{{ $message }}</span>
            @else
                <span class="help">{{ config('chat.limits.password_min') }}文字以上で入力してください。</span>
            @enderror
        </div>
        <div class="field @error('password_confirmation') is-error @enderror">
            <label class="label" for="password_confirmation">パスワード（確認用）<span class="req">*</span></label>
            <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password">
            @error('password_confirmation')
                <span class="err">{{ $message }}</span>
            @enderror
        </div>
        <button type="submit" class="btn btn--primary btn--lg btn--block">登録する</button>
    </form>
    <div class="auth__foot">すでにアカウントをお持ちの方は <a href="{{ route('login') }}">ログイン</a></div>
@endsection

@push('scripts')
    {{-- JavaScript は文字数の表示の補助だけ（Q-22）。確認はサーバー側で行う --}}
    <script>
        (function () {
            var input = document.getElementById('name');
            var count = document.getElementById('name-count');
            if (!input || !count) { return; }
            var limit = Number(count.dataset.limit);
            input.addEventListener('input', function () {
                var n = Array.from(input.value.replace(/\r\n|\r/g, '\n')).length;
                count.textContent = n + ' / ' + limit;
                count.classList.toggle('is-over', n > limit);
            });
        })();
    </script>
@endpush
