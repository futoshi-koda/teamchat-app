<?php

namespace App\Providers;

use App\Models\Channel;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Sanctum はパッケージの中のマイグレーション（personal_access_tokens）を自動で読み込む。
        // この表は使わないので止める（docs/design/data.md DD-10）。
        Sanctum::ignoreMigrations();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // サイドバー（screens.md 3-1）。自分が見られるチャンネルだけを、作成が古い順に出す。
        // 選択中は、URL のチャンネル（SC-05・06・07・08・11）。SC-03・04・09・404 は選択なし
        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            $routeChannel = request()->route('channel');

            // 画面が selectedChannelId を渡していれば（404 は null）、それを優先する
            $selected = array_key_exists('selectedChannelId', $view->getData())
                ? $view->getData()['selectedChannelId']
                : ($routeChannel instanceof Channel ? $routeChannel->id : null);

            $view->with([
                'sidebarChannels' => $user ? Channel::query()->visibleTo($user)->ordered()->get() : collect(),
                'selectedChannelId' => $selected,
            ]);
        });
    }
}
