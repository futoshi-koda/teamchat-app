<?php

use App\Http\Controllers\PublicChannelController;
use App\Http\Controllers\PublicMessageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// 公開API（permissions-api.md 3章）。ログイン状態を見ない、読み取りだけの2本。
// {publicChannel} は、数字だけで公開のものだけが解決される（RouteServiceProvider の Route::bind。PA-15）。
// whereNumber は付けない（付けると、数字でない ID が「ルートに当たらない」404 になり、束縛の404と経路が分かれる）
Route::get('/channels', [PublicChannelController::class, 'index'])->name('api.channels.index');
Route::get('/channels/{publicChannel}/messages', [PublicMessageController::class, 'index'])->name('api.channels.messages.index');
