@extends('layouts.auth')

@section('title', 'ログイン')

@section('content')
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <div class="field">
            <label class="label" for="email">メールアドレス</label>
            <input class="input" id="email" name="email" value="{{ old('email') }}" autocomplete="username">
        </div>
        {{-- 失敗の文言は、メールアドレス欄ではなくパスワード欄の下に出す（SD-13）。パスワードは再表示しない --}}
        <div class="field @error('password') is-error @enderror">
            <label class="label" for="password">パスワード</label>
            <input class="input" id="password" name="password" type="password" autocomplete="current-password">
            @error('password')
                <span class="err">{{ $message }}</span>
            @enderror
        </div>
        <button type="submit" class="btn btn--primary btn--lg btn--block">ログイン</button>
    </form>
    <div class="auth__foot">アカウントをお持ちでない方は <a href="{{ route('register') }}">新規登録</a></div>
@endsection
