<?php

namespace App\Http\Requests;

use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

/**
 * メッセージ本文の入力チェック（投稿・編集の保存。返信は実装単位5）。docs/design/screens.md 4-1・4-3、SD-20、questions.md Q-21。
 *
 * 改行を LF にそろえ、前後の空白を除いてから、空・上限（1,000文字。コードポイントで数える）を確かめる。
 * エラーは、同じ画面へ戻して入力値を残す。投稿欄と編集欄は、エラーの入れ物（エラーバッグ）を分ける。
 * 権限は、ルートの can: ミドルウェアが入力チェックより先に確かめる（PA-13）ので、authorize() は標準の true のまま。
 */
abstract class MessageBodyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['body' => Text::normalize($this->input('body'))]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'body' => ['bail', 'required', 'string', 'max:'.config('chat.limits.message_body')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'メッセージを入力してください',
            // 上限は設定1か所（config/chat.php）。文面は桁区切りつき（1,000）
            'body.max' => 'メッセージは'.number_format(config('chat.limits.message_body')).'文字以内で入力してください',
        ];
    }

    /** 画面の状態（pages・thread）。フォームの隠し項目で受ける。整数でなければ無視する */
    public function screenState(): array
    {
        return [
            'pages' => $this->input('pages'),
            'thread' => $this->input('thread'),
        ];
    }
}
