@extends('layouts.app')

@section('title', 'チャンネルを編集する')

@section('content')
    {{-- SC-07。公開範囲を選ぶ欄は出さない（変更できない。F-10、SD-11） --}}
    <div class="page" style="max-width:680px">
        <h1 class="h-title" style="margin-bottom:var(--sp-6)">チャンネルを編集する</h1>
        <form method="POST" action="{{ route('channels.update', $channel) }}">
            @csrf
            @method('PUT')
            <div class="card"><div class="card__body">
                <div class="field @error('name') is-error @enderror">
                    <label class="label" for="name">チャンネル名<span class="req">*</span></label>
                    <input class="input" id="name" name="name" value="{{ old('name', $channel->name) }}">
                    <div class="field-foot">
                        @error('name')
                            <span class="err">{{ $message }}</span>
                        @else
                            <span class="help">{{ $channel->isPrivate() ? 'プライベート' : '公開' }}チャンネルです。公開範囲はあとから変更できません。</span>
                        @enderror
                        <span class="count" id="name-count" data-limit="{{ config('chat.limits.channel_name') }}">{{ mb_strlen(old('name', $channel->name)) }} / {{ config('chat.limits.channel_name') }}</span>
                    </div>
                </div>
                <div class="field @error('description') is-error @enderror">
                    <label class="label" for="description">説明</label>
                    <textarea class="textarea" id="description" name="description">{{ old('description', $channel->description) }}</textarea>
                    <div class="field-foot">
                        @error('description')
                            <span class="err">{{ $message }}</span>
                        @else
                            <span class="help"></span>
                        @enderror
                        <span class="count" id="description-count" data-limit="{{ config('chat.limits.channel_description') }}">{{ mb_strlen(str_replace(["\r\n", "\r"], "\n", old('description', $channel->description ?? ''))) }} / {{ config('chat.limits.channel_description') }}</span>
                    </div>
                </div>
                <div class="inline-2" style="justify-content:flex-end;margin-top:var(--sp-6)">
                    <a class="btn" href="{{ route('channels.show', $channel) }}#latest">キャンセル</a>
                    <button type="submit" class="btn btn--primary">保存する</button>
                </div>
            </div></div>
        </form>
    </div>
@endsection

@push('scripts')
    @include('channels._count-script')
@endpush
