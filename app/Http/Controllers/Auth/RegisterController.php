<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 新規登録（SC-02 / F-01）。登録したらそのままログイン状態でチャンネル一覧へ移す。
 */
class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        try {
            // 確認用のパスワードは保存しない（照合だけに使う。Q-02）
            $user = User::create($request->safe()->only(['name', 'email', 'password']));
        } catch (UniqueConstraintViolationException) {
            // 確認と保存のあいだに同じメールアドレスが登録された場合。500 にせず入力エラーにする（E-12）
            throw ValidationException::withMessages(['email' => RegisterRequest::EMAIL_TAKEN])
                ->redirectTo(route('register'));
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect(RouteServiceProvider::HOME);
    }
}
