<?php

namespace App\Http\Requests;

use App\Support\Text;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 新規登録の入力チェック（docs/design/screens.md 4-3、SD-01・SD-16・SD-23）。
 *
 * 1つの欄に出すエラーは最初に当たった1つだけ（bail）。順番は 空 → 上限・下限 → 形式 → 重複。
 */
class RegisterRequest extends FormRequest
{
    public const EMAIL_TAKEN = 'このメールアドレスはすでに登録されています';

    /** 入力エラーは、同じ画面（SC-02）へ戻す */
    protected $redirectRoute = 'register';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Text::normalize($this->input('name')),
            'email' => Text::normalizeEmail($this->input('email')),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $limits = config('chat.limits');

        return [
            'name' => ['bail', 'required', 'string', 'max:'.$limits['user_name']],
            // email ルールは Laravel 標準の形式チェックだけで、DNS は引かない（SD-16）
            'email' => ['bail', 'required', 'string', 'max:'.$limits['email'], 'email', 'unique:users,email'],
            'password' => [
                'bail', 'required', 'string', 'min:'.$limits['password_min'],
                function (string $attribute, mixed $value, Closure $fail) use ($limits) {
                    if (strlen($value) > $limits['password_max_bytes']) {
                        $fail('パスワードは'.$limits['password_max_bytes'].'バイト以内で入力してください');
                    }
                },
            ],
            'password_confirmation' => ['bail', 'required', 'same:password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => '表示名を入力してください',
            'name.max' => '表示名は:max文字以内で入力してください',
            'email.required' => 'メールアドレスを入力してください',
            'email.max' => 'メールアドレスは:max文字以内で入力してください',
            'email.email' => 'メールアドレスの形式が正しくありません',
            'email.unique' => self::EMAIL_TAKEN,
            'password.required' => 'パスワードを入力してください',
            'password.min' => 'パスワードは:min文字以上で入力してください',
            'password_confirmation.required' => 'パスワード（確認用）を入力してください',
            'password_confirmation.same' => 'パスワードが一致しません',
        ];
    }
}
