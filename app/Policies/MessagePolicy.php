<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * メッセージ（返信を含む）の、書いた本人だけの操作（編集・削除。permissions-api.md 1-3 の△3）。
 *
 * 「そのチャンネルをいま見られる」ことは、URL の解決（RouteServiceProvider の Route::bind('message')）が確かめる。
 * ここは「見られるが、本人ではない」場合で、404 にする（PA-01。403 の画面は作らない）。
 * 呼ぶのは、ルートの can: ミドルウェア（PA-13）。
 */
class MessagePolicy
{
    /** 編集は、本人で、削除されていないメッセージだけ（削除済みは404。DD-01、BH-02） */
    public function update(User $user, Message $message): Response
    {
        return $this->isAuthor($user, $message) && ! $message->trashed()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** 削除は、本人なら削除済みでも通す。再削除は成功扱いで何も変えない（PA-11、BH-02） */
    public function delete(User $user, Message $message): Response
    {
        return $this->isAuthor($user, $message) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * 返信を付けられるのは、返信でないメッセージだけ（返信への返信はできない。R-08、PA-14）。
     * 元が削除済みでも通す（R-06）。見られるチャンネルかどうかは、URL の解決が確かめる。
     */
    public function reply(User $user, Message $message): Response
    {
        return $message->parent_id === null ? Response::allow() : Response::denyAsNotFound();
    }

    private function isAuthor(User $user, Message $message): bool
    {
        return $message->user_id === $user->id;
    }
}
