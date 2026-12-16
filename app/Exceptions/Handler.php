<?php

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;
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
}
