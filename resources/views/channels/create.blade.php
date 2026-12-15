@extends('layouts.app')

@use('App\Models\Channel')

@section('title', 'チャンネルを作る')

@section('content')
    {{-- SC-04 --}}
    <div class="page" style="max-width:680px">
        <h1 class="h-title" style="margin-bottom:var(--sp-6)">チャンネルを作る</h1>
        <form method="POST" action="{{ route('channels.store') }}">
            @csrf
            <div class="card"><div class="card__body">
                <div class="field @error('name') is-error @enderror">
                    <label class="label" for="name">チャンネル名<span class="req">*</span></label>
                    <input class="input" id="name" name="name" value="{{ old('name') }}">
                    <div class="field-foot">
                        @error('name')
                            <span class="err">{{ $message }}</span>
                        @else
                            <span class="help"></span>
                        @enderror
                        <span class="count" id="name-count" data-limit="{{ config('chat.limits.channel_name') }}">{{ mb_strlen(old('name', '')) }} / {{ config('chat.limits.channel_name') }}</span>
                    </div>
                </div>
                <div class="field @error('description') is-error @enderror">
                    <label class="label" for="description">説明</label>
                    <textarea class="textarea" id="description" name="description">{{ old('description') }}</textarea>
                    <div class="field-foot">
                        @error('description')
                            <span class="err">{{ $message }}</span>
                        @else
                            <span class="help">何について話す場所かを短く書きます。</span>
                        @enderror
                        <span class="count" id="description-count" data-limit="{{ config('chat.limits.channel_description') }}">{{ mb_strlen(str_replace(["\r\n", "\r"], "\n", old('description', ''))) }} / {{ config('chat.limits.channel_description') }}</span>
                    </div>
                </div>
                <div class="field">
                    <span class="label">公開範囲</span>
                    {{-- 初期は公開。エラーで戻ったときは、選んでいた値（SD-26） --}}
                    @php($private = old('visibility') === Channel::PRIVATE)
                    <div class="radio-set">
                        {{-- 選択中の強調は CSS の :has(input:checked) が行う（JavaScript は使わない。Q-22） --}}
                        <label class="radio">
                            <input type="radio" name="visibility" value="{{ Channel::PUBLIC }}" @checked(! $private)>
                            <span><span class="rt">公開</span><span class="rd" style="display:block">ログインしている社員なら誰でも読み書きできます。</span></span>
                        </label>
                        <label class="radio">
                            <input type="radio" name="visibility" value="{{ Channel::PRIVATE }}" @checked($private)>
                            <span><span class="rt">プライベート</span><span class="rd" style="display:block">追加された人だけが読み書きできます。作成者がメンバーを管理します。</span></span>
                        </label>
                    </div>
                </div>
                <div class="inline-2" style="justify-content:flex-end;margin-top:var(--sp-6)">
                    <a class="btn" href="{{ route('channels.index') }}">キャンセル</a>
                    <button type="submit" class="btn btn--primary">作成する</button>
                </div>
            </div></div>
        </form>
    </div>
@endsection

@push('scripts')
    @include('channels._count-script')
@endpush
