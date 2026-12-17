<?php

namespace App\Http\Requests;

use App\Models\Channel;
use App\Models\User;
use App\Support\Text;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;

/**
 * メンバー追加（SC-08 / F-13）の入力チェック（docs/design/screens.md 4-3、SD-28、questions.md Q-17）。
 *
 * 入力した表示名またはメールアドレスに、完全一致する1人を探す。判定の順は
 * 空 → 一致した人の数（0人・2人以上）→ すでにメンバー。1つの欄に出すエラーは最初に当たった1つ（bail）。
 * 権限は、ルートの can: ミドルウェアが入力チェックより先に確かめる（PA-13）ので、authorize() は true のまま。
 */
class StoreChannelMemberRequest extends FormRequest
{
    public const NOT_FOUND = '該当する人が見つかりません';

    public const ALREADY_MEMBER = 'この人はすでにメンバーです';

    public const AMBIGUOUS = '該当する人が複数いるため、メールアドレスで指定してください';

    /** 入力チェックを通ったときの、追加する1人 */
    private ?User $found = null;

    public function authorize(): bool
    {
        return true;
    }

    /** 入力エラーは、同じ画面（SC-08）へ戻す（入力値は残る） */
    protected function getRedirectUrl(): string
    {
        return route('channels.members.index', $this->route('channel'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['member' => Text::normalize($this->input('member'))]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'member' => [
                'bail', 'required', 'string',
                function (string $attribute, mixed $value, Closure $fail) {
                    $matches = $this->matchingUsers($value);

                    if ($matches->isEmpty()) {
                        $fail(self::NOT_FOUND);
                    } elseif ($matches->count() > 1) {
                        $fail(self::AMBIGUOUS);
                    } elseif ($this->channel()->members()->whereKey($matches->first()->id)->exists()) {
                        // 作成者も members に入っているので、作成者を入れても同じエラーになる
                        $fail(self::ALREADY_MEMBER);
                    } else {
                        $this->found = $matches->first();
                    }
                },
            ],
        ];
    }

    /** 入力チェックを通ったあとで、追加する人を返す */
    public function foundUser(): User
    {
        return $this->found;
    }

    /**
     * 表示名（列が utf8mb4_bin なので、文字どおりの一致）か、メールアドレスに完全一致する人（DD-09）。
     *
     * メールアドレスは、列の照合順序（utf8mb4_unicode_ci）だとアクセント違い・全角半角も同じとみなすので、
     * 小文字にした入力を utf8mb4_bin で比べる（登録時に小文字で保存している。Text::normalizeEmail）。
     *
     * @return Collection<int, User>
     */
    private function matchingUsers(string $value)
    {
        return User::query()
            ->where('name', $value)
            ->orWhereRaw('email COLLATE utf8mb4_bin = ?', [Text::normalizeEmail($value)])
            ->get();
    }

    private function channel(): Channel
    {
        return $this->route('channel');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'member.required' => '表示名またはメールアドレスを入力してください',
        ];
    }
}
