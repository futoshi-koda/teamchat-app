<?php

namespace App\Support;

/**
 * 「先頭が0でない10進の数字だけ」の形（1以上の整数の表記）。公開API の `page` と `{publicChannel}` が同じ判定を使う（PA-16 ①②）。
 *
 * 桁数の上限は決めない（`int` の上限を超える数字も、形が合えば受ける）。Web の `ChannelUrl::positiveInt`
 * （10桁まで・不正は無視。PA-03）とは意味が違うので、別にしてある。
 */
final class PositiveDigits
{
    /** `regex:` の規則にも、`preg_match` にも、そのまま使えるパターン */
    public const PATTERN = '/\A[1-9][0-9]*\z/';

    public static function matches(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }
}
