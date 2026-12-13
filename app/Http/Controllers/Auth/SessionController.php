<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ログイン（SC-01 / F-02）とログアウト（F-03）。
 */
class SessionController extends Controller
{
    public const MESSAGE_FAILED = 'メールアドレスまたはパスワードが正しくありません';

    public const MESSAGE_THROTTLED = 'ログインの試行回数が上限に達したため、しばらくしてからやり直してください';

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        // 空のままの送信も、認証の失敗と同じ扱いにする（SD-13）ので、入力チェックはしない
        $email = Text::normalizeEmail($request->input('email')) ?? '';
        $password = $request->input('password');
        $password = is_string($password) ? $password : '';

        // 失敗の数は、メールアドレスと IP の組ごと（PA-08）。登録の有無で応答を変えない
        $key = $email.'|'.$request->ip();
        $maxAttempts = config('chat.login.max_attempts');

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $this->fail(self::MESSAGE_THROTTLED);
        }

        // 72バイトを超える入力は、前半が正しくても通さない（SD-23）
        $withinLimit = strlen($password) <= config('chat.limits.password_max_bytes');

        if ($email === '' || $password === '' || ! $withinLimit
            || ! Auth::attempt(['email' => $email, 'password' => $password])) {
            RateLimiter::hit($key, config('chat.login.decay_seconds'));

            $this->fail(self::MESSAGE_FAILED);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        // ログイン前に開こうとしていた URL には戻さない（Q-05）
        $request->session()->forget('url.intended');

        return redirect(RouteServiceProvider::HOME);
    }

    /** ログアウトは POST だけ（PA-07） */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * ログインの入力エラーは、パスワード欄の下に出す。入力したメールアドレスは残し、パスワードは残さない。
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['password' => $message])
            ->redirectTo(route('login'));
    }
}
