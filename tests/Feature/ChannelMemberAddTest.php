<?php

namespace Tests\Feature;

use App\Http\Requests\StoreChannelMemberRequest;
use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * メンバー追加（SC-08 / F-13）のテスト。
 * docs/design/acceptance.md AC-3-1・AC-3-2、TP-3-02〜TP-3-06、screens.md 4-3・SD-07・SD-28、
 * questions.md Q-04・Q-15・Q-17、data.md DD-09、permissions-api.md PA-13。
 * 「検索にも出る」（TP-3-06）は、検索ができる実装単位6のテストで確かめる。
 */
class ChannelMemberAddTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private User $takahashi;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->creator = User::factory()->create(['name' => '佐藤 太郎', 'email' => 'sato@example.com']);
        $this->takahashi = User::factory()->create(['name' => '高橋 健', 'email' => 'takahashi@example.com']);
        $this->channel = Channel::factory()->private()->create(['created_by' => $this->creator->id]);
        $this->channel->members()->attach($this->creator->id);
    }

    private function add(string $input, ?User $as = null, ?Channel $channel = null)
    {
        return $this->actingAs($as ?? $this->creator)
            ->from(route('channels.members.index', $channel ?? $this->channel))
            ->post(route('channels.members.store', $channel ?? $this->channel), ['member' => $input]);
    }

    private function memberIds(?Channel $channel = null): array
    {
        return ($channel ?? $this->channel)->members()->orderBy('users.id')->pluck('users.id')->all();
    }

    /** AC-3-1・TP-3-02: 表示名で追加でき、メンバー一覧に氏名とメールアドレスが加わる */
    public function test_表示名で追加できる(): void
    {
        $this->add('高橋 健')->assertRedirect(route('channels.members.index', $this->channel))->assertSessionHasNoErrors();

        $this->assertSame([$this->creator->id, $this->takahashi->id], $this->memberIds());
        $this->actingAs($this->creator)->get(route('channels.members.index', $this->channel))
            ->assertSee('メンバー　2人')->assertSee('高橋 健')->assertSee('takahashi@example.com');
    }

    /** TP-3-02: メールアドレスでも追加でき、前後の空白（全角を含む）は無視する */
    public function test_メールアドレスで追加でき_前後の空白は無視する(): void
    {
        $this->add("　 takahashi@example.com \n")->assertSessionHasNoErrors();

        $this->assertSame([$this->creator->id, $this->takahashi->id], $this->memberIds());
    }

    /** TP-3-03: メールアドレスの大文字小文字は区別しない */
    public function test_メールアドレスは大文字小文字を区別しない(): void
    {
        $this->add('Takahashi@EXAMPLE.com')->assertSessionHasNoErrors();

        $this->assertSame([$this->creator->id, $this->takahashi->id], $this->memberIds());
    }

    /** TP-3-03・DD-09: アクセントの違い・全角半角は、別の文字として不一致（列の照合順序なら一致してしまう） */
    public function test_メールアドレスのアクセント違いと全角は不一致になる(): void
    {
        foreach (['takahashí@example.com', 'ｔakahashi@example.com'] as $input) {
            $this->add($input)->assertSessionHasErrors(['member' => StoreChannelMemberRequest::NOT_FOUND]);
        }

        $this->assertSame([$this->creator->id], $this->memberIds());
    }

    /** TP-3-03: 表示名は文字どおり。英字の大文字小文字が違えば不一致 */
    public function test_表示名は大文字小文字が違えば不一致になる(): void
    {
        User::factory()->create(['name' => 'Ken Tanaka', 'email' => 'ken@example.com']);

        $this->add('ken tanaka')->assertSessionHasErrors(['member' => StoreChannelMemberRequest::NOT_FOUND]);
        $this->add('Ken Tanaka')->assertSessionHasNoErrors();
    }

    /** TP-3-04・AC-3-2: 空・空白だけは「入力してください」。入力値は残り、人数は変わらない */
    public function test_空は入力エラーになる(): void
    {
        foreach (['', "  \n　"] as $input) {
            $this->add($input)
                ->assertRedirect(route('channels.members.index', $this->channel))
                ->assertSessionHasErrors(['member' => '表示名またはメールアドレスを入力してください']);
        }

        $this->assertSame([$this->creator->id], $this->memberIds());
    }

    /** TP-3-04・AC-3-2: 一致する人がいないと「見つかりません」。入力値を残して SC-08 に戻る */
    public function test_いない人はエラーになり_入力値が残る(): void
    {
        $this->add('いない人')
            ->assertRedirect(route('channels.members.index', $this->channel))
            ->assertSessionHasErrors(['member' => '該当する人が見つかりません'])
            ->assertSessionHasInput('member', 'いない人');

        $this->assertSame([$this->creator->id], $this->memberIds());

        // 画面にもエラー文と入力値が出る
        $this->followingRedirects()->actingAs($this->creator)
            ->from(route('channels.members.index', $this->channel))
            ->post(route('channels.members.store', $this->channel), ['member' => 'いない人'])
            ->assertSee('該当する人が見つかりません')->assertSee('value="いない人"', false);
    }

    /** TP-3-04・AC-3-2: すでにメンバー（作成者を入れても同じ）は「すでにメンバーです」。人数は変わらない */
    public function test_すでにメンバーの人はエラーになる(): void
    {
        $this->channel->members()->attach($this->takahashi->id);

        foreach (['高橋 健', 'takahashi@example.com', '佐藤 太郎', 'sato@example.com'] as $input) {
            $this->add($input)->assertSessionHasErrors(['member' => 'この人はすでにメンバーです']);
        }

        $this->assertSame([$this->creator->id, $this->takahashi->id], $this->memberIds());
    }

    /** TP-3-05・Q-04: 同じ表示名の2人は「複数」。メールアドレスを入れれば追加できる */
    public function test_同じ表示名の2人は複数のエラーになり_メールアドレスなら追加できる(): void
    {
        $twin = User::factory()->create(['name' => '高橋 健', 'email' => 'takahashi2@example.com']);

        $this->add('高橋 健')->assertSessionHasErrors(['member' => '該当する人が複数いるため、メールアドレスで指定してください']);
        $this->assertSame([$this->creator->id], $this->memberIds());

        $this->add('takahashi2@example.com')->assertSessionHasNoErrors();
        $this->assertSame([$this->creator->id, $twin->id], $this->memberIds());
    }

    /** TP-3-05・SD-28 ③: ある人の表示名が別の人のメールアドレスと一致したときも「複数」。メンバーが含まれていても「複数」を先に出す */
    public function test_表示名が別の人のメールアドレスと一致したときも複数になる(): void
    {
        User::factory()->create(['name' => 'takahashi@example.com', 'email' => 'other@example.com']);

        $this->add('takahashi@example.com')->assertSessionHasErrors(['member' => StoreChannelMemberRequest::AMBIGUOUS]);

        // 一致した2人のうち1人がすでにメンバーでも、「複数」が先
        $this->channel->members()->attach($this->takahashi->id);
        $this->add('takahashi@example.com')->assertSessionHasErrors(['member' => StoreChannelMemberRequest::AMBIGUOUS]);
    }

    /** AC-3-1・TP-3-06: 追加された人は、追加前のメッセージも読め、サイドバーにそのチャンネルが出る */
    public function test_追加された人は追加前のメッセージも読める(): void
    {
        $this->channel->update(['name' => '採用プロジェクト']);
        Message::factory()->create(['channel_id' => $this->channel->id, 'user_id' => $this->creator->id, 'body' => '追加される前の書き込み']);

        $this->actingAs($this->takahashi)->get(route('channels.show', $this->channel))->assertNotFound();

        $this->add('高橋 健')->assertSessionHasNoErrors();

        $this->actingAs($this->takahashi)->get(route('channels.show', $this->channel))
            ->assertOk()
            ->assertSee('追加される前の書き込み')
            // サイドバーにも一覧にも出る
            ->assertSee('採用プロジェクト');
        $this->actingAs($this->takahashi)->get(route('channels.index'))->assertSee('採用プロジェクト');
    }

    /** E-15・BH-05: 二重に送られた2回目は、500にならず「すでにメンバー」の入力エラーになる（二重押しの防止は作らない）。メンバーは1行のまま */
    public function test_同じ人を二重に追加すると2回目はすでにメンバーのエラーになる(): void
    {
        $this->add('高橋 健')->assertSessionHasNoErrors();
        $this->add('高橋 健')
            ->assertRedirect(route('channels.members.index', $this->channel))
            ->assertSessionHasErrors(['member' => StoreChannelMemberRequest::ALREADY_MEMBER]);

        $this->assertSame([$this->creator->id, $this->takahashi->id], $this->memberIds());
    }

    /** PA-01・PA-13: 作成者以外は、入力チェックより先に 404（エラー文で他の人の存在が分からない）。何も追加されない */
    public function test_作成者以外の追加は入力チェックより先に404になる(): void
    {
        $member = User::factory()->create();
        $this->channel->members()->attach($member->id);
        $stranger = User::factory()->create();

        foreach ([$member, $stranger] as $user) {
            $this->add('高橋 健', $user)->assertNotFound()->assertSessionHasNoErrors();
            $this->add('いない人', $user)->assertNotFound()->assertSessionHasNoErrors();
            $this->add('', $user)->assertNotFound()->assertSessionHasNoErrors();
        }

        $this->assertSame([$this->creator->id, $member->id], $this->memberIds());
    }

    /** F-12: 公開チャンネルにはメンバーを足せない（作成者でも 404）。メンバーの行は作られない */
    public function test_公開チャンネルにはメンバーを追加できない(): void
    {
        $public = Channel::factory()->create(['created_by' => $this->creator->id]);

        $this->add('高橋 健', channel: $public)->assertNotFound();

        $this->assertSame([], $this->memberIds($public));
    }
}
