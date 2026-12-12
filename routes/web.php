<?php

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\ChannelController;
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

    Route::get('/channels', [ChannelController::class, 'index'])->name('channels.index');

    // 上のどれにも当たらない URL。ログイン必須の中に置くので、未ログインの人は 404 ではなくログイン画面へ送られる（PA-05）
    Route::fallback(fn () => abort(404));
});
