@extends('layouts.app')

@section('title', 'チャンネル削除確認')

@section('content')
    {{-- SC-11。入口は SC-05 の右上の「削除」だけ（SD-08） --}}
    <div class="page" style="max-width:680px">
        <h1 class="h-title" style="margin-bottom:var(--sp-6)">チャンネル削除確認</h1>
        <div class="danger-box">
            <div style="margin-bottom:var(--sp-4)">
                <div class="t-label" style="color:var(--danger)">このチャンネルを削除します</div>
                <div class="t-caption">メッセージと返信もすべて削除され、元に戻せません。</div>
            </div>
            <form method="POST" action="{{ route('channels.destroy', $channel) }}">
                @csrf
                @method('DELETE')
                <div class="card" style="border-color:var(--danger-line)"><div class="card__body">
                    <div class="h-heading" style="margin-bottom:var(--sp-2)">「{{ $channel->name }}」を削除しますか？</div>
                    {{-- 件数は、削除済みを含めた実際の数（Q-14） --}}
                    <p class="t-body t-muted" style="margin-bottom:var(--sp-4)">メッセージ {{ $messageCount }}件と返信 {{ $replyCount }}件も削除されます。この操作は取り消せません。確認のためチャンネル名を入力してください。</p>
                    <div class="field @error('name') is-error @enderror" style="margin-bottom:0">
                        <input class="input" name="name" value="{{ old('name') }}" placeholder="{{ $channel->name }}" style="max-width:280px" aria-label="チャンネル名">
                        @error('name')
                            <div class="field-foot"><span class="err">{{ $message }}</span></div>
                        @enderror
                    </div>
                    <div class="inline-2" style="justify-content:flex-end;margin-top:var(--sp-5)">
                        <a class="btn" href="{{ route('channels.show', $channel) }}#latest">やめる</a>
                        <button type="submit" class="btn btn--danger-solid">削除する</button>
                    </div>
                </div></div>
            </form>
        </div>
    </div>
@endsection
