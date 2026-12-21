<?php

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        // DB の例外は、メッセージに SQL と入れた値（メッセージの本文・パスワードのハッシュ）が入る。
        // ログには、例外のクラス名・SQLSTATE・エラーコードだけを書く（E-18、BH-06、Q-27）。標準の報告は止める。
        // ビューの描画中に起きた DB の例外は ViewException に包まれ、そのメッセージにも SQL と値が入る。
        // 型で QueryException だけを拾うと包まれたものを逃すので、例外の連なり（getPrevious）をたどって探す。
        $this->reportable(function (Throwable $e) {
            for ($query = $e; $query !== null; $query = $query->getPrevious()) {
                if ($query instanceof QueryException) {
                    Log::error('データベースの例外', [
                        'exception' => $query::class,
                        'sqlstate' => $query->errorInfo[0] ?? null,
                        'code' => $query->errorInfo[1] ?? null,
                    ]);

                    return false; // 標準のログ出力は使わない
                }
            }
            // QueryException を含まない例外は、これまでどおり標準の報告に任せる
        });

        // セッション切れ・CSRF トークンの期限切れ（419）は、ログイン画面へ移す（E-14、BH-04）。
        // TokenMismatchException は、この時点では HttpException(419) に変わっている。
        $this->renderable(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419 && ! $request->expectsJson()) {
                return redirect()->route('login');
            }
        });
    }

    /**
     * 公開API（`api` と `api/*`）のエラーは、画面とは別の形で返す（permissions-api.md 3-5、PA-15 ③）。
     * 画面（Web）の動きは変えない。
     *
     * 注意: `api/*` では、例外自身の `render()`・`Responsable`・`register()` の `renderable`（419 など Web 向け）は
     * 使わない。返すのは、`renderApi` が作る固定の応答だけ。API に例外を足すときは、`renderApi` を直す。
     */
    public function render($request, Throwable $e)
    {
        if ($request->is('api', 'api/*')) {
            return $this->renderApi($request, $e);
        }

        return parent::render($request, $e);
    }

    /**
     * 常に JSON で、日本語は `\uXXXX` にしない。ルートに当たらない `/api/...` は middleware（ForceJson）が
     * 動かないので、ここで同じことを担保する。
     *
     * - HTTP の例外（404・405・429 など）: 状態ごとの固定の文言。例外が持つヘッダー（`Allow`・`Retry-After`・
     *   `X-RateLimit-*`）は残す。ModelNotFound 由来の 404 も、本文にクラス名・ID を入れない。
     * - 入力エラー（422）: Laravel 標準の `message` と `errors`。
     * - それ以外: `APP_DEBUG` に関係なく、内部の情報を出さない 500。
     */
    private function renderApi(Request $request, Throwable $e): Response
    {
        $e = $this->mapException($e);

        if ($e instanceof HttpResponseException) {
            return $e->getResponse();
        }

        if ($e instanceof ValidationException) {
            return $this->apiJson(['message' => $e->getMessage(), 'errors' => $e->errors()], $e->status);
        }

        $e = $this->prepareException($e);

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return $this->apiJson(['message' => match ($status) {
                404 => 'Not Found',
                405 => 'Method Not Allowed',
                429 => 'Too Many Requests',
                default => Response::$statusTexts[$status] ?? 'Error',
            }], $status, $e->getHeaders());
        }

        return $this->apiJson(['message' => 'Server Error'], 500);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    private function apiJson(array $data, int $status, array $headers = []): JsonResponse
    {
        return new JsonResponse($data, $status, $headers, JSON_UNESCAPED_UNICODE);
    }
}
