<?php

namespace App\Providers;

use App\Models\Channel;
use App\Models\Message;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/channels';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // 見られるチャンネルだけを URL から解決する。見られない＝存在しない＝同じ 404（PA-01、R-01、data.md 3-1）。
        // auth は SubstituteBindings より先に走るので、未ログインはログイン画面へ送られる
        Route::bind('channel', function (string $value) {
            return Channel::query()->visibleTo(auth()->user())->findOrFail($value);
        });

        // メッセージ（返信を含む）。見られるチャンネルの中のものだけを URL から解決する。見られない・存在しない＝同じ 404（PA-01）。
        // 削除済みも解決する（再削除を成功扱いにするため。BH-02）。編集の拒否は MessagePolicy が行う
        Route::bind('message', function (string $value) {
            return Message::withTrashed()
                ->whereHas('channel', fn ($query) => $query->visibleTo(auth()->user()))
                ->findOrFail($value);
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
