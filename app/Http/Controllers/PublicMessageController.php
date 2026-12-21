<?php

namespace App\Http\Controllers;

use App\Http\Requests\PublicMessageIndexRequest;
use App\Http\Resources\PublicMessageResource;
use App\Models\Channel;
use App\Models\Message;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * 公開API: 公開チャンネルのメッセージ一覧（F-25、permissions-api.md 3-4）。
 * 返信は含めず、古い順。削除されたメッセージと、削除された返信の件数は含めない（R-11、Q-36）。
 */
class PublicMessageController extends Controller
{
    public function index(PublicMessageIndexRequest $request, Channel $publicChannel): AnonymousResourceCollection
    {
        $perPage = (int) config('chat.messages_per_page');
        $page = $request->page();

        $total = Message::query()->forPublicApi($publicChannel)->count();
        $lastPage = Message::pageCount($total, $perPage);

        // 最後のページを超えるときは、クエリを打たずに空の200を返す（404にしない）。
        // `(page - 1) * per_page` を計算すると、極端な page で整数があふれるので、ページ数どうしで比べる（PA-15 ⑤）
        $messages = $page > $lastPage
            ? collect()
            : Message::query()
                ->forPublicApi($publicChannel)
                ->oldestFirst()
                ->with('user')
                ->withCount('replies')
                ->forPage($page, $perPage)
                ->get();

        return PublicMessageResource::collection($messages)->additional([
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'has_next' => $page < $lastPage,
            ],
        ]);
    }
}
