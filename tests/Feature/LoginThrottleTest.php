<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\SessionController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ログイン失敗の回数制限のテスト。
 * docs/design/acceptance.md AC-1-3、TP-1-09・TP-1-10、permissions-api.md PA-08、behavior.md E-19。
 */
class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create(['email' => 'sato@example.com']);
    }

    /** @param  array<string, string>  $input */
    private function login(array $input)
    {
        return $this->from(route('login'))->post(route('login'), $input);
    }

    private function failLogin(string $email = 'sato@example.com', int $times = 1): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->login(['email' => $email, 'password' => 'wrong-password']);
        }
    }

    /** AC-1-3・TP-1-09 */
    public function test_5回続けて間違えたあとは_正しいパスワードでも上限のエラーになる(): void
    {
        $this->failLogin(times: 5);

        $this->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['password' => SessionController::MESSAGE_THROTTLED]);

        $this->assertGuest();

        $this->get(route('login'))
            ->assertSee('ログインの試行回数が上限に達したため、しばらくしてからやり直してください');
    }

    /** TP-1-09: 失敗5回目までは通常の失敗 */
    public function test_失敗5回目までは通常の失敗の文言で_6回目から上限の文言になる(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->login(['email' => 'sato@example.com', 'password' => 'wrong-password'])
                ->assertSessionHasErrors(['password' => SessionController::MESSAGE_FAILED]);
        }

        $this->login(['email' => 'sato@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['password' => SessionController::MESSAGE_THROTTLED]);
    }

    /** TP-1-09: 上限のときの応答は、登録済み・未登録のメールアドレスで変わらない */
    public function test_上限のときの応答は_登録済みでも未登録でも変わらない(): void
    {
        $this->failLogin('sato@example.com', 5);
        $this->failLogin('nobody@example.com', 5);

        $registered = $this->login(['email' => 'sato@example.com', 'password' => 'password']);
        $unregistered = $this->login(['email' => 'nobody@example.com', 'password' => 'password']);

        $registered->assertSessionHasErrors(['password' => SessionController::MESSAGE_THROTTLED]);
        $unregistered->assertSessionHasErrors(['password' => SessionController::MESSAGE_THROTTLED]);
        $this->assertSame($registered->getStatusCode(), $unregistered->getStatusCode());
        $this->assertSame($registered->headers->get('Location'), $unregistered->headers->get('Location'));
    }

    /** TP-1-10: 空のままの送信も失敗として数える（SD-13、PA-08） */
    public function test_空のままの送信も失敗として数える(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->login(['email' => '', 'password' => '']);
        }

        $this->login(['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['password' => SessionController::MESSAGE_THROTTLED]);
    }

    /** TP-1-10: 数える単位は、前後の空白を除き小文字にしたメールアドレスとIPの組 */
    public function test_メールアドレスは前後の空白と大文字小文字を無視して数える(): void
    {
        $this->failLogin('sato@example.com', 2);
        $this->failLogin('  SATO@Example.com ', 2);
        $this->failLogin('Sato@example.com', 1);

        $this->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['password' => SessionController::MESSAGE_THROTTLED]);
    }

    /** TP-1-10: 別のメールアドレスには影響しない */
    public function test_別のメールアドレスには影響しない(): void
    {
        User::factory()->create(['email' => 'suzuki@example.com']);
        $this->failLogin('sato@example.com', 5);

        $this->login(['email' => 'suzuki@example.com', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));

        $this->assertAuthenticated();
    }

    /** TP-1-10: IPアドレスの組なので、別のIPには影響しない */
    public function test_別の_i_pアドレスには影響しない(): void
    {
        $this->failLogin(times: 5);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));

        $this->assertAuthenticated();
    }

    /** TP-1-10: 成功すると数え直す */
    public function test_ログインに成功すると失敗の数を数え直す(): void
    {
        $this->failLogin(times: 4);

        $this->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));

        $this->post(route('logout'));

        // 数え直していなければ、ここで4＋4で上限になる
        $this->failLogin(times: 4);
        $this->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));
        $this->assertAuthenticated();
    }

    /** TP-1-10: 1分たつと再び試せる */
    public function test_1分たつと再びログインを試せる(): void
    {
        $this->failLogin(times: 5);
        $this->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['password' => SessionController::MESSAGE_THROTTLED]);

        $this->travel(59)->seconds();
        $this->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['password' => SessionController::MESSAGE_THROTTLED]);

        $this->travel(2)->seconds();
        $this->login(['email' => 'sato@example.com', 'password' => 'password'])
            ->assertRedirect(route('channels.index'));
        $this->assertAuthenticated();
    }
}
