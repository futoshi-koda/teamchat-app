<?php

namespace App\Support;

/**
 * 受け取った文字の整え方（docs/design/screens.md 4-1、SD-20）。
 *
 * 改行（CRLF・CR）を LF にそろえてから、前後の空白（半角・全角・タブ・改行）を取り除く。
 * パスワードには使わない（取り除かない）。
 */
class Text
{
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = str_replace(["\r\n", "\r"], "\n", $value);

        // \s と \p{Z} で、半角・全角の空白、タブ、改行を拾う
        return preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value) ?? $value;
    }

    /** メールアドレスは、整えたうえで小文字にする（大文字小文字・前後の空白を無視して同じとみなす。Q-03） */
    public static function normalizeEmail(mixed $value): ?string
    {
        $value = self::normalize($value);

        return $value === null ? null : mb_strtolower($value);
    }
}
