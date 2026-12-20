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
    /** 空白（半角・全角の空白、タブ、改行）の並び。`\s` と `\p{Z}` で拾う。空白の定義は、ここ1か所 */
    private const WHITESPACE = '[\s\p{Z}]+';

    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = self::normalizeNewlines($value);

        return preg_replace('/^'.self::WHITESPACE.'|'.self::WHITESPACE.'$/u', '', $value) ?? $value;
    }

    /** 改行（CRLF・CR）を LF にそろえる（SD-20） */
    public static function normalizeNewlines(string $value): string
    {
        return str_replace(["\r\n", "\r"], "\n", $value);
    }

    /**
     * 空白で区切った語（空は除く）。区切りは、前後の空白を除くときと同じ空白（検索キーワードを分けるのに使う）。
     * UTF-8 として不正な文字列は分けられず、空配列になる（呼び出し側で先に弾く）。
     *
     * @return list<string>
     */
    public static function words(string $value): array
    {
        return preg_split('/'.self::WHITESPACE.'/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * 文字数。改行（CRLF・CR）を LF にそろえてから、Unicode のコードポイントで数える（改行は1文字、ふつうの絵文字は1文字。SD-20）。
     * 画面の文字数表示の初期値に使う。入力中の数字は JavaScript が `Array.from` で同じ数え方で出す。
     */
    public static function length(?string $value): int
    {
        return mb_strlen(self::normalizeNewlines($value ?? ''));
    }

    /** メールアドレスは、整えたうえで小文字にする（大文字小文字・前後の空白を無視して同じとみなす。Q-03） */
    public static function normalizeEmail(mixed $value): ?string
    {
        $value = self::normalize($value);

        return $value === null ? null : mb_strtolower($value);
    }
}
