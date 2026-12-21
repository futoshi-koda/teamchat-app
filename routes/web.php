<?php

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ChannelMemberController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\ReplyController;
use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| 一覧は docs/design/permissions-api.md 2-2。「守り」の guest は未ログインの人だけ、
| auth はログイン必須。
|
*/

// 未ログインの人だけ（ログイン済みは SC-03 へ移す。PA-02）
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);

    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store']);
});

// ログイン必須。未ログインはログイン画面（SC-01）へ移す（F-04）
Route::middleware('auth')->group(function () {
    Route::redirect('/', '/channels');

    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    // チャンネル（permissions-api.md 2-2）。/channels/create は {channel} に取られないよう、先に書く。
    // {channel} は数字だけ（MySQL は '1abc' を 1 と読むことがあり、/channels/1abc が開いてしまうため）
    Route::get('/channels', [ChannelController::class, 'index'])->name('channels.index');
    Route::get('/channels/create', [ChannelController::class, 'create'])->name('channels.create');
    Route::post('/channels', [ChannelController::class, 'store'])->name('channels.store');

    // 「見られる」は Route::bind が確かめる（見られなければ404）。作成者専用の操作は、ここの can: が Policy を呼ぶ。
    // can: は Controller より前に動くので、FormRequest の入力チェックより先に権限が確かめられる（PA-13）
    Route::whereNumber('channel')->group(function () {
        Route::get('/channels/{channel}', [ChannelController::class, 'show'])->name('channels.show');

        Route::middleware('can:update,channel')->group(function () {
            Route::get('/channels/{channel}/edit', [ChannelController::class, 'edit'])->name('channels.edit');
            Route::put('/channels/{channel}', [ChannelController::class, 'update'])->name('channels.update');
        });

        Route::middleware('can:delete,channel')->group(function () {
            Route::get('/channels/{channel}/delete', [ChannelController::class, 'confirmDestroy'])->name('channels.delete');
            Route::delete('/channels/{channel}', [ChannelController::class, 'destroy'])->name('channels.destroy');
        });

        // メンバー管理。作成者で、プライベートのときだけ（ChannelPolicy::manageMembers。それ以外は 404。PA-01）。
        // 外す相手が作成者・メンバーでないときの 404 は、Controller が返す（E-08）
        Route::middleware('can:manageMembers,channel')->group(function () {
            Route::get('/channels/{channel}/members', [ChannelMemberController::class, 'index'])->name('channels.members.index');
            Route::post('/channels/{channel}/members', [ChannelMemberController::class, 'store'])->name('channels.members.store');
            Route::delete('/channels/{channel}/members/{user}', [ChannelMemberController::class, 'destroy'])
                ->whereNumber('user')->name('channels.members.destroy');
        });

        // メッセージの投稿。見られるチャンネルなら誰でも書ける（見られなければ上の束縛で404）
        Route::post('/channels/{channel}/messages', [MessageController::class, 'store'])->name('messages.store');
    });

    // メッセージ（返信を含む）の編集・削除。本人だけ（permissions-api.md 2-2、PA-13）。
    // {message} は数字だけで、見られるチャンネルの中のものだけが解決される（RouteServiceProvider の Route::bind）
    Route::whereNumber('message')->group(function () {
        // 検索結果の行の移動先。見られるチャンネルの中のものだけ（削除済みでも可。PA-10）
        Route::get('/messages/{message}', [MessageController::class, 'show'])->name('messages.show');

        Route::patch('/messages/{message}', [MessageController::class, 'update'])
            ->middleware('can:update,message')->name('messages.update');
        Route::delete('/messages/{message}', [MessageController::class, 'destroy'])
            ->middleware('can:delete,message')->name('messages.destroy');

        // 返信の投稿。見られるチャンネルなら誰でも付けられる。元が返信なら404（MessagePolicy::reply。PA-14）
        Route::post('/messages/{message}/replies', [ReplyController::class, 'store'])
            ->middleware('can:reply,message')->name('replies.store');
    });

    // 検索（SC-09）。対象は、本人が見られるメッセージだけ（permissions-api.md 2-2）
    Route::get('/search', [SearchController::class, 'index'])->name('search');

    // 上のどれにも当たらない URL。ログイン必須の中に置くので、未ログインの人は 404 ではなくログイン画面へ送られる（PA-05）。
    // メソッドは問わない（Route::fallback は GET/HEAD だけで、DELETE /channels/abc などが 405 になり PA-01 とずれるため）
    // `/api` 以下は受けない（公開API は別。専用のフォールバックを置くと、GET 専用の2本への POST が 405 でなく 404 になる。PA-15）
    Route::any('{fallbackPlaceholder}', fn () => abort(404))->where('fallbackPlaceholder', '^(?!api(?:/|$)).*')->fallback();
});
