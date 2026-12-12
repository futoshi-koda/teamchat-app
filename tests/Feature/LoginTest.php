<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\SessionController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ログイン（SC-01 / F-02）のテスト。
 * docs/design/acceptance.md AC-1-2、TP-1-08・TP-1-11・TP-1-12・TP-1-15、screens.md 4-3・SD-13・SD-23。
 */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['name' => '佐藤 太郎', 'email' => 'sato@example.com']);
    }

    /** @param  array<string, string>  $input */
    private function login(array $input)
    {
        return $this->from(route('login'))->post(route('login'), $input);
    }

    public function test_ログイン画面にメールアドレスとパスワードの欄と新規登録のリンクが出る(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('ログイン')
            ->assertSee('メールアドレス')
            ->assertSee('パスワード')
            ->assertSee('アカウントをお持ちでない方は')
            ->assertSee(route('register'))
            // パスワードの再設定・「ログイン状態を保つ」は作らない（Q-06、mock: login.html）
            ->assertDontSee('忘れ')
            ->assertDontSee('保つ');
    }

    /** AC-1-2 */
    public function test_正しいメールアドレスとパスワードでログインするとチャンネル一覧が開く(): void
    {
        $this->user();

        $this->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));

        $this->assertAuthenticated();
        $this->get(route('channels.index'))->assertOk()->assertSee('佐藤 太郎');
    }

    public function test_メールアドレスの大文字小文字と前後の空白は無視してログインできる(): void
    {
        $this->user();

        $this->login(['email' => '  SATO@Example.COM ', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));

        $this->assertAuthenticated();
    }

    /** AC-1-2・TP-1-08 */
    public function test_パスワードを間違えると_パスワード欄の下に失敗の文言が出てログインできない(): void
    {
        $this->user();

        $this->login(['email' => 'sato@example.com', 'password' => 'wrong-password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['password' => 'メールアドレスまたはパスワードが正しくありません'])
            ->assertSessionDoesntHaveErrors(['email']);

        $this->assertGuest();

        $this->get(route('login'))
            ->assertSee('メールアドレスまたはパスワードが正しくありません');
    }

    /** TP-1-08: 未登録のメールアドレス・誤ったパスワード・空のままの送信で、文言が同じ */
    public function test_ログイン失敗の文言は_未登録_誤り_空のままで同じ(): void
    {
        $this->user();

        $cases = [
            '未登録のメールアドレス' => ['email' => 'nobody@example.com', 'password' => 'password'],
            '誤ったパスワード' => ['email' => 'sato@example.com', 'password' => 'wrong-password'],
            '空のままの送信' => ['email' => '', 'password' => ''],
            'メールアドレスだけ空' => ['email' => '', 'password' => 'password'],
            'パスワードだけ空' => ['email' => 'sato@example.com', 'password' => ''],
        ];

        foreach ($cases as $label => $input) {
            $this->login($input)
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors(['password' => SessionController::MESSAGE_FAILED], null, 'default');
            $this->assertGuest();
            // 空のままの送信も数えるので、次の入力に影響しないよう回数をリセットする
            $this->app->make('cache')->flush();
        }
    }

    /** F-27・SD-13: 入力したメールアドレスは残り、パスワードは残らない */
    public function test_ログイン失敗で戻ったとき_メールアドレスは残りパスワードは空になる(): void
    {
        $this->user();

        $this->login(['email' => 'sato@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasInput('email', 'sato@example.com')
            ->assertSessionMissing('_old_input.password');

        $this->get(route('login'))
            ->assertSee('value="sato@example.com"', false)
            ->assertDontSee('wrong-password');
    }

    /** TP-1-15・SD-23: 72バイトを超える入力は、前半72バイトが正しくても認証の失敗 */
    public function test_72バイトを超えるパスワードは_前半が正しくても失敗する(): void
    {
        $password = str_repeat('a', 72);
        User::factory()->create(['email' => 'long@example.com', 'password' => $password]);

        $this->login(['email' => 'long@example.com', 'password' => $password.'b'])
            ->assertSessionHasErrors(['password' => SessionController::MESSAGE_FAILED]);
        $this->assertGuest();

        // 72バイトちょうどなら入れる
        $this->login(['email' => 'long@example.com', 'password' => $password])
            ->assertRedirect(route('channels.index'));
        $this->assertAuthenticated();
    }

    /** TP-1-11: ログイン後は、ログイン前に開こうとしていたURLに戻らず、チャンネル一覧へ移る（Q-05） */
    public function test_ログイン前に開こうとした_ur_lには戻らず_チャンネル一覧へ移る(): void
    {
        $this->user();

        $this->get('/channels/1')->assertRedirect(route('login'));

        $this->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));
    }

    /** TP-1-12 */
    public function test_ログイン済みでログイン画面を開くとチャンネル一覧へ移る(): void
    {
        $this->actingAs($this->user());

        $this->get(route('login'))->assertRedirect(route('channels.index'));
        $this->post(route('login'), ['email' => 'sato@example.com', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));
    }
}
