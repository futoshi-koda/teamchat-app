<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * 新規登録（SC-02 / F-01）のテスト。
 * docs/design/acceptance.md AC-1-1、TP-1-01〜TP-1-07・TP-1-12・TP-1-16、screens.md 4-3。
 */
class RegisterTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'name' => '佐藤 太郎',
            'email' => 'new@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    /** @param  array<string, string>  $overrides */
    private function register(array $overrides = [])
    {
        return $this->from(route('register'))->post(route('register'), $this->input($overrides));
    }

    public function test_登録画面に4つの入力欄と登録するボタンが出る(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('新規登録')
            ->assertSee('表示名')
            ->assertSee('メールアドレス')
            ->assertSee('パスワード（確認用）')
            ->assertSee('8文字以上で入力してください。')
            ->assertSee('登録する')
            ->assertSee(route('login'));
    }

    /** TP-1-01・AC-1-1 */
    public function test_4項目で登録でき_ログイン状態のままチャンネル一覧が開き_上部バーに表示名が出る(): void
    {
        $this->register()->assertRedirect(route('channels.index'));

        $this->assertAuthenticated();

        $this->get(route('channels.index'))
            ->assertOk()
            ->assertSee('佐藤 太郎')
            ->assertSee('ログアウト');
    }

    /** TP-1-01 */
    public function test_パスワードはハッシュで保存され_確認用は保存されない(): void
    {
        $this->register();

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertNotSame('password123', $user->password);
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertArrayNotHasKey('password_confirmation', $user->getAttributes());
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->remember_token);
    }

    /** TP-1-02 */
    public function test_表示名が他の人と同じでも登録できる(): void
    {
        User::factory()->create(['name' => '佐藤 太郎']);

        $this->register(['email' => 'another@example.com'])->assertRedirect(route('channels.index'));

        $this->assertSame(2, User::where('name', '佐藤 太郎')->count());
    }

    /** SD-20: 前後の空白（半角・全角）は取り除いて保存する */
    public function test_表示名とメールアドレスの前後の空白は取り除いて保存する(): void
    {
        $this->register(['name' => " 　佐藤 太郎　\t", 'email' => '  New@Example.COM '])
            ->assertRedirect(route('channels.index'));

        $user = User::firstOrFail();
        $this->assertSame('佐藤 太郎', $user->name);
        $this->assertSame('new@example.com', $user->email);
    }

    /** TP-1-03: 境界値（OK の側） */
    public function test_表示名30文字_パスワード8文字_メールアドレス255文字ちょうどで登録できる(): void
    {
        // 255文字: ローカル部64 + @ + ドメイン190（ラベルは62文字以内。63文字ぴったりだと email ルールが長すぎると判定する）
        $email255 = str_repeat('a', 64).'@'.str_repeat('b', 62).'.'.str_repeat('c', 62).'.'.str_repeat('d', 60).'.com';
        $this->assertSame(255, strlen($email255));

        $this->register([
            'name' => str_repeat('あ', 30),
            'email' => $email255,
            'password' => 'abcdefgh',
            'password_confirmation' => 'abcdefgh',
        ])->assertRedirect(route('channels.index'));

        $this->assertAuthenticated();
    }

    /** TP-1-03: 絵文字は1文字、Unicode のコードポイントで数える（SD-20） */
    public function test_表示名は絵文字を1文字と数える(): void
    {
        $this->register(['name' => str_repeat('😀', 30)])->assertRedirect(route('channels.index'));

        $this->assertSame(30, mb_strlen(User::firstOrFail()->name));
    }

    /** TP-1-03: 境界値（NG の側） */
    public function test_表示名31文字は上限のエラーになる(): void
    {
        $this->register(['name' => str_repeat('あ', 31)])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['name' => '表示名は30文字以内で入力してください']);

        $this->assertGuest();
    }

    /** TP-1-03 */
    public function test_パスワード7文字は下限のエラーになる(): void
    {
        $this->register(['password' => 'abcdefg', 'password_confirmation' => 'abcdefg'])
            ->assertSessionHasErrors(['password' => 'パスワードは8文字以上で入力してください']);
    }

    /** TP-1-03 */
    public function test_メールアドレス256文字は上限のエラーになる(): void
    {
        $email256 = str_repeat('a', 64).'@'.str_repeat('b', 62).'.'.str_repeat('c', 62).'.'.str_repeat('d', 61).'.com';
        $this->assertSame(256, strlen($email256));

        $this->register(['email' => $email256])
            ->assertSessionHasErrors(['email' => 'メールアドレスは255文字以内で入力してください']);
    }

    /** TP-1-03・SD-23: 72バイトちょうどは登録できる（半角72文字・全角24文字） */
    public function test_パスワードは72バイトちょうどで登録できる(): void
    {
        $this->register(['password' => str_repeat('a', 72), 'password_confirmation' => str_repeat('a', 72)])
            ->assertRedirect(route('channels.index'));

        $this->assertAuthenticated();
    }

    public function test_パスワードは全角24文字_72バイトちょうどで登録できる(): void
    {
        $password = str_repeat('あ', 24);
        $this->assertSame(72, strlen($password));

        $this->register(['password' => $password, 'password_confirmation' => $password])
            ->assertRedirect(route('channels.index'));
    }

    /** TP-1-03・SD-23: 73バイト以上はエラー */
    public function test_パスワード73バイトはエラーになる(): void
    {
        $this->register(['password' => str_repeat('a', 73), 'password_confirmation' => str_repeat('a', 73)])
            ->assertSessionHasErrors(['password' => 'パスワードは72バイト以内で入力してください']);

        $this->assertGuest();
    }

    public function test_パスワード全角25文字_75バイトはエラーになる(): void
    {
        $password = str_repeat('あ', 25);

        $this->register(['password' => $password, 'password_confirmation' => $password])
            ->assertSessionHasErrors(['password' => 'パスワードは72バイト以内で入力してください']);
    }

    /** TP-1-04: 各欄が空のとき、決めた文言が出る */
    public function test_各欄が空のとき_決めた文言が出る(): void
    {
        $this->register(['name' => '', 'email' => '', 'password' => '', 'password_confirmation' => ''])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors([
                'name' => '表示名を入力してください',
                'email' => 'メールアドレスを入力してください',
                'password' => 'パスワードを入力してください',
                'password_confirmation' => 'パスワード（確認用）を入力してください',
            ]);

        $this->assertDatabaseCount('users', 0);
    }

    /** TP-1-04・SD-20: 空白だけの表示名は空 */
    public function test_空白だけの表示名は空として扱う(): void
    {
        $this->register(['name' => " 　\t "])
            ->assertSessionHasErrors(['name' => '表示名を入力してください']);
    }

    /** TP-1-04 */
    public function test_メールアドレスの形式が不正のとき_文言が出る(): void
    {
        $this->register(['email' => 'not-an-email'])
            ->assertSessionHasErrors(['email' => 'メールアドレスの形式が正しくありません']);
    }

    /** TP-1-04 */
    public function test_確認用がパスワードと違うとき_確認用の欄に文言が出る(): void
    {
        $this->register(['password_confirmation' => 'different123'])
            ->assertSessionHasErrors(['password_confirmation' => 'パスワードが一致しません'])
            ->assertSessionDoesntHaveErrors(['password']);
    }

    /** TP-1-04: 1つの欄に出るのは最初に当たった1つだけ */
    public function test_1つの欄に出るエラーは最初に当たった1つだけ(): void
    {
        // 順番は 空 → 上限・下限 → 形式 → 重複。メールアドレスは「300文字（上限超え）かつ形式も不正」なので、
        // 先に当たる上限のエラーだけが出る
        $email = str_repeat('x', 300);
        $response = $this->register(['email' => $email, 'password' => 'abc', 'password_confirmation' => 'abc']);

        $errors = session('errors');
        $this->assertSame(['メールアドレスは255文字以内で入力してください'], $errors->get('email'));
        $this->assertSame(['パスワードは8文字以上で入力してください'], $errors->get('password'));
        $response->assertRedirect(route('register'));
    }

    /** TP-1-05 */
    public function test_エラーで戻ったとき_入力値は残り_パスワード欄は空になる(): void
    {
        $this->register(['name' => '鈴木 花子', 'email' => 'suzuki@example.com', 'password_confirmation' => 'different123'])
            ->assertRedirect(route('register'));

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('value="鈴木 花子"', false)
            ->assertSee('value="suzuki@example.com"', false)
            ->assertDontSee('password123')
            ->assertDontSee('different123');
    }

    /** TP-1-06 */
    public function test_メールアドレスの重複は_大文字小文字と前後の空白が違っても弾く(): void
    {
        User::factory()->create(['email' => 'taro@example.com']);

        $this->register(['email' => '  Taro@Example.COM '])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['email' => 'このメールアドレスはすでに登録されています']);

        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    /** TP-1-07・E-12: 確認と保存のあいだに同じメールアドレスが登録されても、500 にならず入力エラーになる */
    public function test_確認と保存のあいだに同じメールアドレスが登録されても_入力エラーになる(): void
    {
        $inserted = false;
        User::creating(function (User $user) use (&$inserted) {
            if ($inserted) {
                return;
            }
            $inserted = true;
            // 検証を通ったあと、保存の直前に別の人が同じメールアドレスで登録した状況
            DB::table('users')->insert([
                'name' => '先に登録した人',
                'email' => $user->email,
                'password' => 'x',
            ]);
        });

        $this->register(['email' => 'race@example.com'])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['email' => 'このメールアドレスはすでに登録されています']);

        $this->assertGuest();
        $this->assertSame(1, User::where('email', 'race@example.com')->count());
    }

    /** TP-1-12: ログイン済みで開くとチャンネル一覧へ移る */
    public function test_ログイン済みで登録画面を開くとチャンネル一覧へ移る(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('register'))->assertRedirect(route('channels.index'));
        $this->post(route('register'), $this->input())->assertRedirect(route('channels.index'));
        $this->assertDatabaseCount('users', 1);
    }

    /** TP-1-16・SD-16: DNS の確認をしないので、引けないドメインでも登録できる */
    public function test_存在しないドメインのメールアドレスでも登録できる(): void
    {
        $this->register(['email' => 'taro@no-such-domain.invalid'])
            ->assertRedirect(route('channels.index'));

        $this->assertDatabaseHas('users', ['email' => 'taro@no-such-domain.invalid']);
    }
}
