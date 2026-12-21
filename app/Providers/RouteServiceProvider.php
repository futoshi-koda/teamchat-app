<?php

namespace App\Providers;

use App\Models\Channel;
use App\Models\Message;
use App\Support\PositiveDigits;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
        // 公開API の回数の制限。ログイン状態は見ず、IP だけで数える（Q-40、PA-15）。2本をまとめて数える
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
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
                ->inVisibleChannels(auth()->user())
                ->findOrFail($value);
        });

        // 公開API 用のチャンネル。数字だけで、公開のものだけを解決する。それ以外は同じ404（Q-39、PA-15）。
        // Web の {channel} と違い、ログイン状態を見ない（auth() を呼ばない）
        Route::bind('publicChannel', function (string $value) {
            // 先頭が0でない10進の数字だけ。`01` が `1` と同じチャンネルに当たらないようにする（PA-16 ②）
            if (! PositiveDigits::matches($value)) {
                throw (new ModelNotFoundException)->setModel(Channel::class);
            }

            return Channel::query()->onlyPublic()->findOrFail($value);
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
