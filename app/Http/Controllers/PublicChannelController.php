<?php

namespace App\Http\Controllers;

use App\Http\Resources\PublicChannelResource;
use App\Models\Channel;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * 公開API: 公開チャンネルの一覧（F-24、permissions-api.md 3-3）。
 * ログイン状態は見ない（PA-15）。プライベートは名前も含めて返さない。
 */
class PublicChannelController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $channels = Channel::query()
            ->onlyPublic()
            ->ordered()
            ->with('creator')
            ->get();

        return PublicChannelResource::collection($channels);
    }
}
