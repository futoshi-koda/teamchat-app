<?php

namespace App\Http\Requests;

use App\Models\Channel;
use App\Support\Text;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * チャンネルの作成（SC-04）と編集（SC-07）の入力チェック（docs/design/screens.md 4-3、SD-01・SD-20・SD-26）。
 *
 * 1つの欄に出すエラーは最初に当たった1つだけ（bail）。順番は 空 → 上限 → 重複。
 */
class ChannelRequest extends FormRequest
{
    public const NAME_TAKEN = '同じ名前のチャンネルがすでにあります';

    /** 編集は作成者だけ。入力チェックより先に確かめ、作成者以外は 404（PA-01）。作成は誰でもできる */
    public function authorize(): Response|bool
    {
        $channel = $this->editingChannel();

        return $channel ? Gate::inspect('update', $channel) : true;
    }

    /** 編集のとき、URL にチャンネルがある */
    private function editingChannel(): ?Channel
    {
        $channel = $this->route('channel');

        return $channel instanceof Channel ? $channel : null;
    }

    /** 入力エラーは、同じ画面（作成なら SC-04、編集なら SC-07）へ戻す */
    protected function getRedirectUrl(): string
    {
        $channel = $this->editingChannel();

        return $channel ? route('channels.edit', $channel) : route('channels.create');
    }

    protected function prepareForValidation(): void
    {
        $description = Text::normalize($this->input('description'));

        $this->merge([
            'name' => Text::normalize($this->input('name')),
            // 説明は1行。改行は空白1つに置き換える（SD-20）。空は NULL で持つ（Q-11）
            'description' => $description === null || $description === ''
                ? null
                : str_replace("\n", ' ', $description),
            // 画面の外から欠けた・不正な値が来たときは、初期値の「公開」にする（SD-26）
            'visibility' => $this->input('visibility') === Channel::PRIVATE ? Channel::PRIVATE : Channel::PUBLIC,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $limits = config('chat.limits');

        return [
            'name' => [
                'bail', 'required', 'string', 'max:'.$limits['channel_name'],
                function (string $attribute, mixed $value, Closure $fail) {
                    if ($this->nameIsTaken($value)) {
                        $fail(self::NAME_TAKEN);
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:'.$limits['channel_description']],
            'visibility' => ['required', 'in:'.Channel::PUBLIC.','.Channel::PRIVATE],
        ];
    }

    /**
     * 自分に見えるチャンネルの中に、同じ名前があるか（R-03、Q-10、DD-09）。
     *
     * 前後の空白は取り除いてある。英字の大文字小文字は同じ、全角半角は区別する。
     * DB の照合順序には頼らず、PHP で小文字にして比べる。見えないチャンネルは調べない（存在が漏れないように）。
     * 編集では、自分自身を数えない。
     *
     * 見えるチャンネルの名前を全件読むのは意図したこと。SQL の LOWER と照合順序では全角半角の区別（DD-09）が
     * 列の設定に左右され、インデックスも効かない。作成・編集のときだけの処理で、社内の規模なら足りる。
     * チャンネルが数万件になったら見直す。
     */
    private function nameIsTaken(string $name): bool
    {
        $own = $this->editingChannel();
        $wanted = mb_strtolower($name);

        return Channel::query()
            ->visibleTo($this->user())
            ->when($own, fn ($query) => $query->whereKeyNot($own->id))
            ->pluck('name')
            ->contains(fn (string $existing) => mb_strtolower(Text::normalize($existing)) === $wanted);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'チャンネル名を入力してください',
            'name.max' => 'チャンネル名は:max文字以内で入力してください',
            'description.max' => '説明は:max文字以内で入力してください',
        ];
    }
}
