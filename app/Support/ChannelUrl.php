<?php

namespace App\Support;

use App\Models\Channel;

/**
 * チャンネル画面（SC-05）の URL の組み立て（docs/design/permissions-api.md 2-1「位置の規則」、PA-09）。
 *
 * 画面の状態はクエリ（pages・thread・edit・delete）、位置はフラグメント（#m{ID}・#latest）で表す。
 * 戻り先の URL は、ここ1か所で作る（自由な URL を受け取らない。外へ飛ばされないため）。
 */
class ChannelUrl
{
    /**
     * @param  array{pages?: mixed, thread?: mixed, edit?: mixed, delete?: mixed, hit?: mixed}  $state  不正な値・空は付けない
     * @param  string|null  $fragment  `latest` または `m{ID}`（# は付けない）
     */
    public static function show(Channel $channel, array $state = [], ?string $fragment = null): string
    {
        $query = [];

        $pages = self::positiveInt($state['pages'] ?? null);
        if ($pages !== null && $pages > 1) {
            $query['pages'] = $pages;
        }
        // hit は検索から来たときの目印（GET /messages/{message} だけが付ける。permissions-api.md 2-1）
        foreach (['thread', 'edit', 'delete', 'hit'] as $key) {
            $value = self::positiveInt($state[$key] ?? null);
            if ($value !== null) {
                $query[$key] = $value;
            }
        }

        $url = route('channels.show', ['channel' => $channel] + $query);

        return $fragment === null ? $url : $url.'#'.$fragment;
    }

    /** 1以上の整数の形だけを受ける。それ以外は null（不正なパラメータは無視して通常の表示にする。PA-03） */
    public static function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 1 ? $value : null;
        }

        if (is_string($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', $value)) {
            return (int) $value;
        }

        return null;
    }
}
