<?php

namespace App\Support;

/**
 * 検索キーワードの分け方（docs/design/questions.md Q-32 ④）。
 *
 * 空白（半角・全角・タブ・改行）で区切った、すべてを含むものを探す（AND）。同じ語は1つにまとめる。
 * 英字の大文字小文字は区別しないので、重複は小文字にして判定する（DD-09）。
 */
class SearchKeywords
{
    /**
     * @return list<string> 入力どおりの文字（小文字にはしない）。空なら []
     */
    public static function split(?string $keyword): array
    {
        if ($keyword === null) {
            return [];
        }

        $words = preg_split('/[\s\p{Z}]+/u', $keyword, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $unique = [];
        foreach ($words as $word) {
            $unique[mb_strtolower($word)] ??= $word;
        }

        return array_values($unique);
    }

    /** LIKE の中で `\` `%` `_` をただの文字にする（DD-09。呼び出し側は ESCAPE '\\' を付ける） */
    public static function escapeLike(string $word): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word);
    }
}
