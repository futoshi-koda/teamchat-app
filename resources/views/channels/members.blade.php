@extends('layouts.app')

@section('title', 'メンバー管理')

@section('content')
    {{-- SC-08（mockup/members.html）。作成者だけが、プライベートチャンネルで開ける（ルートの can:manageMembers）。細部は screens.md SD-28 --}}
    <div class="page">
        <div class="page__head">
            <div>
                <h1 class="h-title" style="display:flex;align-items:center;gap:8px">
                    @include('partials.channel-sig', ['channel' => $channel]){{ $channel->name }}<span class="badge badge--private">プライベート</span>
                </h1>
                <p class="t-caption" style="margin-top:4px">
                    @if ($channel->description !== null){{ $channel->description }}　·　@endif追加された人だけが読み書きできます。
                </p>
            </div>
            <a class="btn btn--sm" href="{{ route('channels.show', $channel) }}#latest">チャンネルを開く</a>
        </div>

        <div class="card" style="margin-bottom:var(--sp-6)"><div class="card__body">
            <h2 class="h-heading" style="margin-bottom:var(--sp-3)">メンバーを追加する</h2>
            <form method="POST" action="{{ route('channels.members.store', $channel) }}" style="max-width:520px">
                @csrf
                <div class="field @error('member') is-error @enderror" style="margin-bottom:0">
                    <div class="inline-2">
                        <input class="input" id="member" name="member" value="{{ old('member') }}" placeholder="表示名またはメールアドレスで探す" aria-label="表示名またはメールアドレス">
                        <button type="submit" class="btn btn--primary"><svg class="ic" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M8 3.5v9M3.5 8h9"/></svg>追加</button>
                    </div>
                    @error('member')
                        <div class="field-foot"><span class="err">{{ $message }}</span></div>
                    @enderror
                </div>
            </form>
        </div></div>

        <h2 class="h-heading" style="margin-bottom:var(--sp-3)">メンバー　{{ $members->count() }}人</h2>
        <div class="rows">
            @foreach ($members as $member)
                @php($isCreator = $member->id === $channel->created_by)
                <div class="row">
                    <span class="avatar {{ $member->avatarClass() }}">{{ $member->avatarInitials() }}</span>
                    <div class="row__main">
                        <div class="row__title">{{ $member->name }}@if ($isCreator)<span class="badge badge--owner">作成者</span>@endif</div>
                        <div class="row__sub">{{ $member->email }}</div>
                    </div>
                    <div class="row__acts">
                        @if ($isCreator)
                            {{-- 作成者は外せない（F-14、R-04）。ボタンは無効にして、横に理由を添える --}}
                            <span class="t-caption">作成者は外せません</span>
                            <button type="button" class="btn btn--sm" disabled>外す</button>
                        @else
                            <form method="POST" action="{{ route('channels.members.destroy', [$channel, $member]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn--sm btn--danger">外す</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endsection
