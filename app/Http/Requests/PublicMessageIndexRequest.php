<?php

namespace App\Http\Requests;

use App\Support\PositiveDigits;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 公開API のメッセージ一覧の入力チェック（permissions-api.md 3-4・3-5）。
 *
 * `page` は、先頭が0でない10進の数字（1以上の整数）。省略は1だが、`?page=`（空）は値が空として送られたことになるので422にする。
 * 文言は Laravel 標準の英語のまま（PA-16 ③）。
 * 公開API はログイン状態を見ないので、authorize() は true のまま。
 */
class PublicMessageIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            // 先頭が0でない10進の数字だけ（`+1`・`01`・`1.0` は422）。大きさの上限は決めない（PA-16 ①）
            'page' => ['regex:'.PositiveDigits::PATTERN],
        ];
    }

    /** 省略は1ページ目。`int` の上限を超える数字は、PHP が上限に丸める（`PHP_INT_MAX`）ので、最後のページを超えたものとして扱われる（PA-16 ①） */
    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }
}
