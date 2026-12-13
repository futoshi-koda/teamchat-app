<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ログアウト（F-03）とログイン必須の制御（F-04）のテスト。
 * docs/design/acceptance.md AC-1-4、TP-1-11・TP-1-13・TP-1-14、permissions-api.md PA-05・PA-07、behavior.md E-01・E-14・BH-04。
 */
class AuthGuardTest extends TestCase
{
    use RefreshDatabase;

    /** AC-1-4 */
    public function test_ログアウトするとログイン画面に戻り_チャンネル一覧の_ur_lを開いてもログイン画面に送られる(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
        $this->get(route('channels.index'))->assertRedirect(route('login'));
    }

    /** AC-1-4: 上部バーに「ログアウト」があり、押すと POST で送る */
    public function test_上部バーのログアウトは_pos_tで送るフォームになっている(): void
    {
        $this->actingAs(User::factory()->create(['name' => '鈴木 花子']));

        $response = $this->get(route('channels.index'))->assertOk();

        $response->assertSee('鈴木 花子');
        $response->assertSee('<form method="POST" action="'.route('logout').'">', false);
        $response->assertSee('ログアウト');
    }

    /** TP-1-13 */
    public function test_ログアウトは_pos_tだけで_ge_tでは何も起きない(): void
    {
        $this->actingAs(User::factory()->create());

        // GET の /logout というルートはないので、存在しない URL と同じ扱い（404）になる
        $this->get('/logout')->assertNotFound();

        $this->assertAuthenticated();
    }

    /** TP-1-13: 未ログインの人が GET で開いても、ログイン画面へ送られるだけで何も起きない */
    public function test_未ログインでログアウトの_ur_lを_ge_tで開いてもログイン画面へ送られる(): void
    {
        $this->get('/logout')->assertRedirect(route('login'));
    }

    /** TP-1-11・E-01 */
    public function test_未ログインで画面の_ur_lを開くとログイン画面へ送られる(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/channels')->assertRedirect(route('login'));
        $this->get('/channels/1')->assertRedirect(route('login'));
    }

    /** TP-1-11・PA-05: 存在しないURLも、404ではなくログイン画面へ送る */
    public function test_未ログインで存在しない_ur_lを開いてもログイン画面へ送られる(): void
    {
        $this->get('/no-such-page')->assertRedirect(route('login'));
        $this->get('/no/such/deep/page')->assertRedirect(route('login'));
    }

    public function test_未ログインでログアウトを送ってもログイン画面へ送られる(): void
    {
        $this->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_ログイン済みで_を開くとチャンネル一覧へ移る(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/')->assertRedirect('/channels');
    }

    /** PA-05: ログイン済みで存在しないURLを開くと 404 */
    public function test_ログイン済みで存在しない_ur_lを開くと404(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/no-such-page')->assertNotFound();
    }

    /** 実際の CSRF の確認を有効にする（テストでは既定で外れているため） */
    private function enableCsrf(): void
    {
        $this->app->bind(VerifyCsrfToken::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends VerifyCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    /** TP-1-14・E-14: CSRF トークンの期限切れ（419）で、ログイン画面へ移る */
    public function test_csr_fトークンがないとき_419ではなくログイン画面へ移る(): void
    {
        $this->enableCsrf();

        $this->post(route('login'), ['email' => 'sato@example.com', 'password' => 'password'])
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    /** TP-1-14・BH-04: ログイン中にセッションが切れた画面から送ると、ログイン画面へ移る */
    public function test_セッション切れの画面から送ると_ログイン画面へ移る(): void
    {
        $this->enableCsrf();

        // セッションがなく、古いトークンを持ったまま送る
        $this->withHeader('X-CSRF-TOKEN', 'expired-token')
            ->post(route('logout'))
            ->assertRedirect(route('login'));
    }

    /** TP-1-14: 正しいトークンなら通る（確認を有効にした状態でも、普通に登録できる） */
    public function test_正しい_csr_fトークンがあれば送信できる(): void
    {
        $this->enableCsrf();

        $this->withSession(['_token' => 'valid-token'])
            ->post(route('register'), [
                '_token' => 'valid-token',
                'name' => '佐藤 太郎',
                'email' => 'new@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect(route('channels.index'));

        $this->assertAuthenticated();
    }
}
