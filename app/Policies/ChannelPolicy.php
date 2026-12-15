<?php

namespace App\Policies;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * チャンネルの作成者だけの操作（編集・削除。permissions-api.md 1-5）。
 *
 * 見られないチャンネルは、URL の解決の段階で 404 にしている（Route::bind）。
 * ここは「見られるが、作成者ではない」場合で、これも 404 にする（PA-01。403 の画面は作らない）。
 */
class ChannelPolicy
{
    public function update(User $user, Channel $channel): Response
    {
        return $this->creatorOnly($user, $channel);
    }

    public function delete(User $user, Channel $channel): Response
    {
        return $this->creatorOnly($user, $channel);
    }

    private function creatorOnly(User $user, Channel $channel): Response
    {
        return $channel->isCreatedBy($user) ? Response::allow() : Response::denyAsNotFound();
    }
}
