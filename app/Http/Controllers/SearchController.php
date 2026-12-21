<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Support\ChannelUrl;
use App\Support\SearchKeywords;
use App\Support\Text;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * メッセージの検索（SC-09 / F-22・F-23）。
 *
 * 対象は、その時点で本人がチャンネル画面を開けるメッセージと返信の本文だけで、削除済みは除く（Message::scopeSearchableBy）。
 * 入力エラー（空・長すぎ）は、リダイレクトせず同じ URL をそのまま描く（上部バーから来た人を SC-09 に着かせるため。SD-29）。
 */
class SearchController extends Controller
{
    public const MESSAGE_REQUIRED = 'キーワードを入力してください';

    public function index(Request $request): View
    {
        // `q` がないときは、欄だけを出す（エラーも件数も出さない。SD-12）
        if (! $request->query->has('q')) {
            return $this->form('', null);
        }

        // 文字列でない（q[]=… など）ときと、UTF-8 として不正な文字列（q=%FF など）は、空と同じ扱い（SD-29 ④⑥）
        $raw = $request->query('q');
        $keyword = is_string($raw) && mb_check_encoding($raw, 'UTF-8') ? (Text::normalize($raw) ?? '') : '';
        $keywords = SearchKeywords::split($keyword);
        $limit = (int) config('chat.limits.search_keyword');

        // 語が0個の検索は、絞り込みなしで全件が出てしまうので、必ずエラーにする（空・空白だけもここ）
        $error = match (true) {
            $keywords === [] => self::MESSAGE_REQUIRED,
            Text::length($keyword) > $limit => 'キーワードは'.number_format($limit).'文字以内で入力してください',
            default => null,
        };

        if ($error !== null) {
            return $this->form($keyword, $error);
        }

        $perPage = (int) config('chat.search.per_page');

        $query = Message::query()->searchableBy($request->user(), $keywords);
        $total = (clone $query)->count();

        // 不正な値・最後のページを超えるときは、1ページ目（SD-24）
        $lastPage = max(1, Message::pageCount($total, $perPage));
        $page = ChannelUrl::positiveInt($request->query('page')) ?? 1;
        if ($page > $lastPage) {
            $page = 1;
        }

        $results = $query
            ->with(['user', 'channel'])
            ->newestFirst()
            ->forPage($page, $perPage)
            ->get();

        return view('search.index', [
            'searched' => true,
            'keyword' => $keyword,
            'error' => null,
            'keywords' => $keywords,
            'results' => $results,
            'total' => $total,
            'page' => $page,
            'lastPage' => $lastPage,
        ]);
    }

    /** 検索の欄だけの画面（キーワードなし・入力エラー）。結果も件数も出さない */
    private function form(string $keyword, ?string $error): View
    {
        return view('search.index', ['searched' => false, 'keyword' => $keyword, 'error' => $error]);
    }
}
