<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * 検索結果の本文の抜粋と、一致部分の強調（docs/design/screens.md SC-09 No.6、SD-21、questions.md Q-35）。
 *
 * - 改行は空白1つに畳む。
 * - 長さ以内なら全文。超えるときは、全キーワードのうち**一番前の一致**を含む、その長さの範囲を切り出し、切った側に「…」を付ける。
 * - 見えている範囲の、**全キーワード**の一致部分を `<mark>` で強調する。重なる・隣り合う一致は、1つにまとめる（入れ子にしない）。
 * - 本文は先にエスケープし、強調は、そのあとの文字に対して付ける（Q-20）。返す値は、エスケープ済みの HTML。
 * - 英字の大文字小文字は区別しない（DD-09）。位置は1文字ずつ小文字にして数え、小文字にすると長さが変わる文字は、
 *   そのままにする（文字の位置がずれないように。MySQL の LOWER も1文字ずつ変える）。
 */
class SearchExcerpt
{
    private const ELLIPSIS = '…';

    /**
     * @param  list<string>  $keywords  `SearchKeywords::split` の結果
     */
    public static function html(string $body, array $keywords, int $length): HtmlString
    {
        $text = preg_replace('/\n+/', ' ', str_replace(["\r\n", "\r"], "\n", $body)) ?? $body;
        $chars = mb_str_split($text);
        $total = count($chars);

        $ranges = self::mergedRanges(self::fold($chars), $keywords);

        // 切り出す範囲 [$from, $to)
        if ($total <= $length) {
            [$from, $to] = [0, $total];
        } else {
            $from = 0;
            if ($ranges !== []) {
                [$start, $end] = $ranges[0];
                $lead = intdiv($length - min($end - $start, $length), 2);
                $from = max(0, min($start - $lead, $total - $length));
            }
            $to = $from + $length;
        }

        $html = $from > 0 ? self::ELLIPSIS : '';
        $cursor = $from;
        foreach ($ranges as [$start, $end]) {
            $start = max($start, $from);
            $end = min($end, $to);
            if ($start >= $end) {
                continue;
            }
            $html .= self::escape($chars, $cursor, $start);
            $html .= '<mark>'.self::escape($chars, $start, $end).'</mark>';
            $cursor = $end;
        }
        $html .= self::escape($chars, $cursor, $to);
        $html .= $to < $total ? self::ELLIPSIS : '';

        return new HtmlString($html);
    }

    /**
     * 1文字ずつ小文字にしたもの。長さが変わる文字（例: İ）は、そのまま。
     *
     * @param  list<string>  $chars
     */
    private static function fold(array $chars): string
    {
        return implode('', array_map(self::foldChar(...), $chars));
    }

    private static function foldChar(string $char): string
    {
        $lower = mb_strtolower($char);

        return mb_strlen($lower) === 1 ? $lower : $char;
    }

    /**
     * 全キーワードの一致位置を集め、開始位置の順に並べ、重なる・隣り合う範囲をつなぐ。
     *
     * @param  list<string>  $keywords
     * @return list<array{int, int}> [開始, 終了) の文字位置
     */
    private static function mergedRanges(string $folded, array $keywords): array
    {
        $found = [];
        foreach ($keywords as $keyword) {
            $needle = self::fold(mb_str_split($keyword));
            $size = mb_strlen($needle);
            if ($size === 0) {
                continue;
            }
            for ($at = mb_strpos($folded, $needle); $at !== false; $at = mb_strpos($folded, $needle, $at + 1)) {
                $found[] = [$at, $at + $size];
            }
        }

        usort($found, fn (array $a, array $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $merged = [];
        foreach ($found as [$start, $end]) {
            $last = array_key_last($merged);
            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    /** @param  list<string>  $chars */
    private static function escape(array $chars, int $from, int $to): string
    {
        return e(implode('', array_slice($chars, $from, $to - $from)));
    }
}
