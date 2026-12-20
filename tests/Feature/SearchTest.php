<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * メッセージの検索（SC-09 / F-22・F-23）のテスト。
 * docs/design/acceptance.md AC-6-1〜6-3、TP-6-01〜08・11・13・14・16・17、screens.md SC-09・SD-03・SD-12・SD-24・SD-29・4-3、
 * data.md 3-2・DD-09、questions.md Q-31〜Q-34。
 */
class SearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['name' => '検索する人']);
        $this->channel = Channel::factory()->create(['name' => '開発']);
    }

    private function write(string $body, ?Channel $channel = null, ?Carbon $at = null, ?Message $parent = null): Message
    {
        $factory = $parent === null ? Message::factory() : Message::factory()->replyTo($parent);

        return $factory->create([
            'channel_id' => ($channel ?? $this->channel)->id,
            'user_id' => User::factory()->create(['name' => '投稿者'.fake()->unique()->numberBetween(1, 99999)])->id,
            'body' => $body,
            'created_at' => $at ?? now(),
        ]);
    }

    private function search(string $q, array $query = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->get(route('search', ['q' => $q] + $query));
    }

    private function link(Message $message): string
    {
        return 'href="'.route('messages.show', $message).'"';
    }

    // ---- TP-6-01〜04: 探し方 ----

    public function test_メッセージと返信の本文が部分一致で見つかる(): void
    {
        $message = $this->write('9月リリースの日程を決めます');
        $reply = $this->write('リリース前に確認します', parent: $message);
        $other = $this->write('関係のない話');

        $response = $this->search('リリース')->assertOk();

        $response->assertSee('「リリース」の検索結果　2件');
        $response->assertSee($this->link($message), false);
        $response->assertSee($this->link($reply), false);
        $response->assertDontSee($this->link($other), false);
    }

    public function test_チャンネル名と人の名前では見つからない(): void
    {
        $channel = Channel::factory()->create(['name' => 'ほげ部屋']);
        $this->write('ふつうの話', $channel);

        $this->search('ほげ部屋')->assertSee('「ほげ部屋」に一致するメッセージはありません');
        $this->search('検索する人')->assertSee('「検索する人」に一致するメッセージはありません');
        $this->search('投稿者')->assertSee('「投稿者」に一致するメッセージはありません');
    }

    public function test_英字の大文字小文字は区別しない(): void
    {
        $message = $this->write('API の仕様を確認');

        $this->search('api')->assertSee($this->link($message), false);
        $this->search('Api')->assertSee($this->link($message), false);
    }

    public function test_ひらがなとカタカナ_全角と半角は区別する(): void
    {
        $this->write('リリースの日程');
        $this->write('ＡＰＩの仕様');
        $this->write('ｱｲｳｴｵ');

        $this->search('りりーす')->assertSee('に一致するメッセージはありません');
        $this->search('API')->assertSee('に一致するメッセージはありません');
        $this->search('アイウエオ')->assertSee('に一致するメッセージはありません');
        // 同じ幅の英字の大文字小文字は同じ（全角でも）
        $this->search('ａｐｉ')->assertSee('「ａｐｉ」の検索結果　1件');
    }

    public function test_空白で区切った複数のキーワードは_すべてを含むものだけが出る(): void
    {
        $both = $this->write('リリースの前に、テストを終える');
        $reversed = $this->write('テストが終わってからリリースする');
        $onlyOne = $this->write('リリースの話だけ');

        foreach (['リリース テスト', 'テスト リリース', 'リリース　テスト', "リリース\tテスト"] as $q) {
            $response = $this->search($q);
            $response->assertSee($this->link($both), false);
            $response->assertSee($this->link($reversed), false);
            $response->assertDontSee($this->link($onlyOne), false);
        }
    }

    public function test_パーセント_アンダースコア_バックスラッシュは_ただの文字として探す(): void
    {
        $percent = $this->write('進捗は50%です');
        $underscore = $this->write('変数名は user_id です');
        $backslash = $this->write('パスは C:\\temp です');
        $plain = $this->write('進捗は50倍です。user-id と C:temp');

        $response = $this->search('50%');
        $response->assertSee($this->link($percent), false);
        $response->assertDontSee($this->link($plain), false);

        $response = $this->search('user_id');
        $response->assertSee($this->link($underscore), false);
        $response->assertDontSee($this->link($plain), false);

        $response = $this->search('C:\\temp');
        $response->assertSee($this->link($backslash), false);
        $response->assertDontSee($this->link($plain), false);

        // ワイルドカードとして働かない
        $this->search('%')->assertSee('「%」の検索結果　1件');
        $this->search('_')->assertSee('「_」の検索結果　1件');
    }

    // ---- TP-6-05・06: キーワードの入力チェック ----

    public function test_キーワードが空_空白だけなら欄の下にエラーが出て_結果は出ない(): void
    {
        $this->write('何か');

        foreach (['', '   ', '　　', "\t"] as $q) {
            $response = $this->search($q)->assertOk();
            $response->assertSee('キーワードを入力してください');
            $response->assertDontSee('の検索結果');
            $response->assertDontSee('に一致するメッセージはありません');
        }
    }

    public function test_エラーは検索画面の欄の下に出て_上部バーには出ない(): void
    {
        $html = $this->search('')->getContent();

        $this->assertSame(1, substr_count($html, 'キーワードを入力してください'));
        // 検索画面の欄（form.field.is-error）の中に出ている
        $this->assertMatchesRegularExpression('#<form[^>]*class="field is-error"[^>]*>.*<div class="err">キーワードを入力してください</div>.*</form>#s', $html);
        // 上部バーの検索欄は、エラーでも空のまま
        $topbar = substr($html, strpos($html, '<header'), strpos($html, '</header>') - strpos($html, '<header'));
        $this->assertStringNotContainsString('キーワードを入力してください', $topbar);
    }

    public function test_キーワードは100文字ちょうどで検索でき_101文字でエラーになる(): void
    {
        $this->search(str_repeat('あ', 100))->assertDontSee('キーワードは100文字以内で入力してください');

        $response = $this->search(str_repeat('あ', 101));
        $response->assertSee('キーワードは100文字以内で入力してください');
        $response->assertDontSee('の検索結果');
        // 入れた値は残る
        $response->assertSee('value="'.str_repeat('あ', 101).'"', false);
    }

    public function test_100文字の数え方は_空白を含む全体で_前後の空白は除く(): void
    {
        // 間の空白を含めて 50 + 1 + 50 = 101 文字
        $response = $this->search(str_repeat('あ', 50).' '.str_repeat('い', 50));
        $response->assertSee('キーワードは100文字以内で入力してください');

        // 前後の空白は除いて数える
        $this->search('  '.str_repeat('あ', 100).'  ')->assertDontSee('キーワードは100文字以内で入力してください');
        // 絵文字は1文字
        $this->search(str_repeat('😀', 100))->assertDontSee('キーワードは100文字以内で入力してください');
    }

    public function test_キーワードが文字列でないときは_空と同じエラー(): void
    {
        $this->actingAs($this->user)->get('/search?q[]=a')
            ->assertOk()
            ->assertSee('キーワードを入力してください');
    }

    public function test_utf8として不正なキーワードは_空と同じエラーで_全件が出ない(): void
    {
        $this->write('何か');
        $this->write('別の話');

        foreach (['%FF', '%C3%28', '%80abc'] as $q) {
            $response = $this->actingAs($this->user)->get('/search?q='.$q)->assertOk();
            $response->assertSee('キーワードを入力してください');
            $response->assertDontSee('の検索結果');
            $this->assertSame(0, substr_count($response->getContent(), 'class="row"'));
        }
    }

    public function test_qなしで開くと_欄だけが出て_エラーは出ない(): void
    {
        $this->write('何か');

        $response = $this->actingAs($this->user)->get(route('search'))->assertOk();

        $response->assertSee('メッセージを検索');
        $response->assertSee('name="q"', false);
        $response->assertDontSee('キーワードを入力してください');
        $response->assertDontSee('の検索結果');
        $response->assertDontSee('に一致するメッセージはありません');
    }

    public function test_検索画面の欄には_送ったキーワードが入り_サイドバーは選択なし(): void
    {
        $response = $this->search('リリース');

        $response->assertSee('name="q" value="リリース"', false);
        // 薄い文字は、上部バーの検索欄だけ（SC-09 の欄にはない。SD-29 ⑧）
        $this->assertSame(1, substr_count($response->getContent(), 'placeholder="メッセージを検索"'));
        $response->assertDontSee('is-selected', false);
    }

    // ---- TP-6-07・08: 並び・ページ ----

    public function test_新しい順で_同じ日時は_idの新しい順に並ぶ(): void
    {
        $oldest = $this->write('古い キーワード', at: now()->subDays(2));
        $sameFirst = $this->write('同時刻の1 キーワード', at: now()->subDay());
        $sameSecond = $this->write('同時刻の2 キーワード', at: now()->subDay());
        $newest = $this->write('新しい キーワード', at: now());

        $this->search('キーワード')->assertSeeInOrder([
            $this->link($newest), $this->link($sameSecond), $this->link($sameFirst), $this->link($oldest),
        ], false);
    }

    public function test_20件までは切り替えが出ず_21件で次のページが出る(): void
    {
        foreach (range(1, 20) as $i) {
            $this->write("ページ検証 {$i}", at: now()->subMinutes(100 - $i));
        }

        $this->search('ページ検証')->assertSee('「ページ検証」の検索結果　20件')->assertDontSee('次のページ')->assertDontSee('前のページ');

        $this->write('ページ検証 21', at: now()->subMinutes(200));

        // 1ページ目: 「次のページ」だけ。件数は全体の数
        $first = $this->search('ページ検証');
        $first->assertSee('「ページ検証」の検索結果　21件');
        $first->assertSee('次のページ')->assertDontSee('前のページ');
        $this->assertSame(20, substr_count($first->getContent(), 'class="row"'));

        // 2ページ目: 1件。「前のページ」だけ
        $second = $this->search('ページ検証', ['page' => 2]);
        $second->assertSee('「ページ検証」の検索結果　21件');
        $second->assertSee('前のページ')->assertDontSee('次のページ');
        $this->assertSame(1, substr_count($second->getContent(), 'class="row"'));
        $second->assertSee('href="'.route('search', ['q' => 'ページ検証']).'"', false);
    }

    public function test_不正なページや最後のページを超えるときは_1ページ目を出す(): void
    {
        foreach (range(1, 21) as $i) {
            $this->write("ページ検証 {$i}", at: now()->subMinutes(100 - $i));
        }
        $newest = Message::query()->orderByDesc('created_at')->first();
        $oldest = Message::query()->orderBy('created_at')->first();

        foreach ([0, -1, 'abc', 3, 999, '1abc'] as $page) {
            $response = $this->search('ページ検証', ['page' => $page])->assertOk();
            $response->assertSee($this->link($newest), false);
            $response->assertDontSee($this->link($oldest), false);
            $response->assertDontSee('前のページ');
        }
    }

    // ---- TP-6-11: 結果の行 ----

    public function test_結果の行に_チャンネル名_投稿者_日時が出て_返信には印が付く(): void
    {
        $private = Channel::factory()->private()->create(['name' => '採用', 'created_by' => $this->user->id]);
        $private->members()->attach($this->user->id);
        $author = User::factory()->create(['name' => '鈴木 花子']);

        $message = Message::factory()->create([
            'channel_id' => $this->channel->id, 'user_id' => $author->id,
            'body' => '本文にキーワードがある', 'created_at' => '2026-08-17 09:12:00',
        ]);
        $reply = Message::factory()->replyTo($message)->create([
            'user_id' => $author->id, 'body' => '返信にもキーワード', 'created_at' => '2026-08-17 09:30:00',
        ]);
        Message::factory()->create([
            'channel_id' => $private->id, 'user_id' => $author->id,
            'body' => '鍵のチャンネルのキーワード', 'created_at' => '2026-08-16 10:00:00',
        ]);

        $html = $this->search('キーワード')->getContent();

        $this->assertStringContainsString('開発', $html);
        $this->assertStringContainsString('鈴木 花子', $html);
        $this->assertStringContainsString('2026/08/17 09:12', $html);
        $this->assertStringContainsString('2026/08/17 09:30', $html);
        // プライベートは鍵（公開は # ではなく、記号なし）
        $this->assertStringContainsString('aria-label="プライベート"', $html);
        // 返信の行にだけ「返信」の印
        $this->assertSame(1, substr_count($html, '<span class="badge">返信</span>'));
        $replyRow = strstr($html, $this->link($reply));
        $this->assertLessThan(strpos($replyRow, '</a>'), strpos($replyRow, '<span class="badge">返信</span>'));
    }

    public function test_本文の記号は文字のまま出て_強調はエスケープのあとに付く(): void
    {
        $this->write('<script>alert(1)</script> と <b>太字</b>');

        $html = $this->search('script')->getContent();

        $this->assertStringContainsString('&lt;<mark>script</mark>&gt;alert(1)&lt;/<mark>script</mark>&gt;', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
    }

    // ---- TP-6-13・14: 見られないもの・削除済み ----

    public function test_見られないプライベートの内容は_結果にも件数にも出ない(): void
    {
        $private = Channel::factory()->private()->create();
        $hidden = $this->write('秘密のキーワード', $private);
        $visible = $this->write('公開のキーワード');

        $response = $this->search('キーワード');

        $response->assertSee('「キーワード」の検索結果　1件');
        $response->assertSee($this->link($visible), false);
        $response->assertDontSee($this->link($hidden), false);
        $response->assertDontSee('秘密');

        // そのチャンネルだけに一致するときは、0件の表示（件数は出ない）
        $this->search('秘密')->assertSee('「秘密」に一致するメッセージはありません')->assertDontSee('の検索結果');
    }

    public function test_メンバーのプライベートは出る(): void
    {
        $private = Channel::factory()->private()->create();
        $private->members()->attach($this->user->id);
        $message = $this->write('メンバーだけのキーワード', $private);

        $this->search('キーワード')->assertSee($this->link($message), false)->assertSee('1件');
    }

    public function test_削除されたメッセージは_結果にも件数にも出ない(): void
    {
        $deleted = $this->write('消すキーワード');
        $deleted->softDeleteWithBody();
        $this->write('残るキーワード');
        Message::factory()->deleted()->create(['channel_id' => $this->channel->id]);

        $response = $this->search('キーワード');

        $response->assertSee('「キーワード」の検索結果　1件');
        $response->assertDontSee($this->link($deleted), false);
        $response->assertDontSee('消す');
    }

    public function test_削除された元メッセージの下の返信は_返信自身が削除されていなければ出る(): void
    {
        $parent = $this->write('元のメッセージ');
        $reply = $this->write('生きている返信のキーワード', parent: $parent);
        $parent->softDeleteWithBody();

        $this->search('キーワード')->assertSee($this->link($reply), false)->assertSee('1件');
    }

    // ---- TP-6-16・17: ログイン・0件 ----

    public function test_未ログインで開くとログイン画面へ送られる(): void
    {
        $this->get(route('search', ['q' => 'a']))->assertRedirect(route('login'));
        $this->get(route('search'))->assertRedirect(route('login'));
    }

    public function test_0件はエラーではなく_決めた表示になる(): void
    {
        $this->write('何か');

        $response = $this->search('議事録')->assertOk();

        $response->assertSee('「議事録」に一致するメッセージはありません');
        $response->assertSee('別のキーワードで試すか、キーワードを短くしてください。');
        $response->assertDontSee('の検索結果');
        $response->assertDontSee('class="err"', false);
        $response->assertSee('empty__title', false);
    }

    // ---- 上部バー ----

    public function test_上部バーの検索欄は_検索画面へ_getで送る(): void
    {
        $response = $this->actingAs($this->user)->get(route('channels.index'))->assertOk();

        $response->assertSee('<form class="topbar__search" method="GET" action="'.route('search').'"', false);
        $response->assertSee('<input type="text" name="q" placeholder="メッセージを検索"', false);
    }

    public function test_上部バーの検索欄は_検索画面でも空のまま(): void
    {
        $response = $this->search('リリース');

        $this->assertMatchesRegularExpression('#<input type="text" name="q" placeholder="メッセージを検索"[^>]*>#', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('#placeholder="メッセージを検索"[^>]*value=#', $response->getContent());
    }

    // ---- 初期データでの受け入れ条件（AC-6-1〜6-3） ----

    public function test_初期データ_佐藤太郎の検索は3件で_開発_全体連絡_採用プロジェクトの順(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sato = User::where('email', 'sato@example.com')->firstOrFail();

        $response = $this->search('リリース', as: $sato)->assertOk();

        $response->assertSee('「リリース」の検索結果　3件');
        $response->assertSeeInOrder(['開発', '全体連絡', '採用プロジェクト'], false);
        $this->assertSame(3, substr_count($response->getContent(), 'class="row"'));
        $this->assertSame(3, substr_count($response->getContent(), '<mark>リリース</mark>'));
    }

    public function test_初期データ_高橋健の検索は2件で_採用プロジェクトは出ない(): void
    {
        $this->seed(DatabaseSeeder::class);
        $takahashi = User::where('email', 'takahashi@example.com')->firstOrFail();

        $response = $this->search('リリース', as: $takahashi)->assertOk();

        $response->assertSee('「リリース」の検索結果　2件');
        $response->assertDontSee('採用プロジェクト');
        $this->assertSame(2, substr_count($response->getContent(), 'class="row"'));
    }

    public function test_初期データ_議事録は0件_空のキーワードはエラー(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sato = User::where('email', 'sato@example.com')->firstOrFail();

        $this->search('議事録', as: $sato)->assertSee('「議事録」に一致するメッセージはありません');
        $this->search('', as: $sato)->assertSee('キーワードを入力してください');
    }
}
