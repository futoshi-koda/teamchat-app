<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 公開API（`api` グループ）を、`Accept` に関係なく JSON で返す（permissions-api.md 3-1・3-5、PA-06・PA-12）。
 *
 * - リクエストの `Accept` を `application/json` に固定する。`Accept` がないと、入力エラーが「前の画面へ戻す」
 *   リダイレクトになるなど、画面向けの動きになるため。
 * - 応答が JSON なら、日本語を `\uXXXX` にせず、そのまま出す（`JSON_UNESCAPED_UNICODE`）。
 *
 * ルートに当たらない `/api/...` では、この middleware が動かない。そちらは `Handler` が同じことを担保する。
 */
class ForceJson
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        $response = $next($request);

        if ($response instanceof JsonResponse) {
            $response->setEncodingOptions($response->getEncodingOptions() | JSON_UNESCAPED_UNICODE);
        }

        return $response;
    }
}
