<?php

namespace Tests\Unit;

use App\Support\SearchExcerpt;
use App\Support\SearchKeywords;
use PHPUnit\Framework\TestCase;

/**
 * 検索結果の抜粋と強調（SearchExcerpt）・キーワードの分け方（SearchKeywords）のテスト。
 * docs/design/acceptance.md TP-6-04・TP-6-09・TP-6-10・TP-6-19、screens.md SC-09 No.6・SD-21、questions.md Q-20・Q-32・Q-35。
 */
class SearchExcerptTest extends TestCase
{
    private function excerpt(string $body, array $keywords, int $length = 100): string
    {
        return (string) SearchExcerpt::html($body, $keywords, $length);
    }

    /** 「…」と強調の印を除いた、見えている文字数 */
    private function visibleLength(string $html): int
    {
        $text = html_entity_decode(strip_tags($html));

        return mb_strlen(str_replace('…', '', $text));
    }

    public function test_100文字以内は全文で_一致部分が強調される(): void
    {
        $this->assertSame('9月<mark>リリース</mark>の日程', $this->excerpt('9月リリースの日程', ['リリース']));
    }

    public function test_ちょうど100文字なら_全文で省略の印は付かない(): void
    {
        $body = str_repeat('あ', 99).'い';

        $html = $this->excerpt($body, ['い']);

        $this->assertSame(str_repeat('あ', 99).'<mark>い</mark>', $html);
    }

    public function test_改行は空白1つに畳む(): void
    {
        $this->assertSame('1行目 2行目 <mark>3</mark>行目', $this->excerpt("1行目\n2行目\n\n3行目", ['3']));
        $this->assertSame('a b', $this->excerpt("a\r\nb", ['zzz']));
    }

    public function test_英字の大文字小文字は区別せず_元の文字のまま強調する(): void
    {
        $this->assertSame('<mark>API</mark> と <mark>api</mark>', $this->excerpt('API と api', ['Api']));
    }

    public function test_一致が先頭にあるときは_先頭から100文字で_後ろだけに省略の印が付く(): void
    {
        $html = $this->excerpt('リリース'.str_repeat('あ', 200), ['リリース']);

        $this->assertStringStartsWith('<mark>リリース</mark>', $html);
        $this->assertStringEndsWith('…', $html);
        $this->assertSame(100, $this->visibleLength($html));
    }

    public function test_一致が末尾にあるときは_末尾までの100文字で_前だけに省略の印が付く(): void
    {
        $html = $this->excerpt(str_repeat('あ', 200).'リリース', ['リリース']);

        $this->assertStringStartsWith('…', $html);
        $this->assertStringEndsWith('<mark>リリース</mark>', $html);
        $this->assertSame(100, $this->visibleLength($html));
    }

    public function test_一致がちょうど100文字目にあるときも_見えている範囲に入る(): void
    {
        // 101文字（100文字目が「い」、あとに1文字）
        $body = str_repeat('あ', 99).'い'.'う';
        $html = $this->excerpt($body, ['い']);

        $this->assertStringContainsString('<mark>い</mark>', $html);
        $this->assertSame(100, $this->visibleLength($html));

        // 前にも後ろにも十分な長さがある
        $body = str_repeat('あ', 99).'い'.str_repeat('う', 150);
        $html = $this->excerpt($body, ['い']);
        $this->assertStringContainsString('<mark>い</mark>', $html);
        $this->assertStringStartsWith('…', $html);
        $this->assertStringEndsWith('…', $html);
        $this->assertSame(100, $this->visibleLength($html));
    }

    public function test_複数のキーワードは_一番前の一致を中心にして_見えている範囲の全部を強調する(): void
    {
        // 後ろの「bar」のほうが先に並んでいても、本文の中で一番前にあるのは foo
        $body = str_repeat('x', 150).' foo '.str_repeat('y', 5).' bar '.str_repeat('z', 150);

        $html = $this->excerpt($body, ['bar', 'foo']);

        $this->assertStringContainsString('<mark>foo</mark>', $html);
        $this->assertStringContainsString('<mark>bar</mark>', $html);
        $this->assertSame(100, $this->visibleLength($html));
    }

    public function test_見えている範囲の外の一致は_強調しない(): void
    {
        $body = 'foo '.str_repeat('x', 300).' bar';

        $html = $this->excerpt($body, ['foo', 'bar']);

        $this->assertStringContainsString('<mark>foo</mark>', $html);
        $this->assertStringNotContainsString('bar', $html);
    }

    public function test_重なる一致と隣り合う一致は_1つの強調にまとまり_入れ子にならない(): void
    {
        // 重なる（リリース・スの日）
        $this->assertSame('9月<mark>リリースの日</mark>程', $this->excerpt('9月リリースの日程', ['リリース', 'スの日']));
        // 隣り合う
        $this->assertSame('<mark>abcd</mark>', $this->excerpt('abcd', ['ab', 'cd']));
        // 一方が他方を含む
        $this->assertSame('<mark>リリース</mark>', $this->excerpt('リリース', ['リリース', 'リリ']));
        // 同じ語が何度出ても、入れ子にならない
        $html = $this->excerpt('aaaa', ['a', 'aa']);
        $this->assertSame('<mark>aaaa</mark>', $html);
        $this->assertStringNotContainsString('<mark><mark>', $html);
    }

    public function test_離れた一致は別々に強調される(): void
    {
        $this->assertSame('<mark>a</mark> b <mark>a</mark>', $this->excerpt('a b a', ['a']));
    }

    public function test_本文の記号はエスケープされ_強調はそのあとの文字に付く(): void
    {
        $this->assertSame(
            '&lt;<mark>b</mark>&gt;太字&lt;/<mark>b</mark>&gt; &amp; &quot;q&quot;',
            $this->excerpt('<b>太字</b> & "q"', ['b']),
        );
        $this->assertSame('a <mark>&amp;</mark> b', $this->excerpt('a & b', ['&']));
    }

    public function test_エスケープ後の文字列の中には一致しない(): void
    {
        // 「&」は「&amp;」に変わるが、「amp」や「lt」は本文にないので探せない
        $this->assertSame('a &amp; &lt; b', $this->excerpt('a & < b', ['amp', 'lt']));
    }

    public function test_小文字にすると長さが変わる文字があっても_位置がずれない(): void
    {
        // 「İ」は小文字にすると2文字になる
        $this->assertSame('İİ<mark>リリース</mark>', $this->excerpt('İİリリース', ['リリース']));
    }

    // ---- SearchKeywords ----

    public function test_キーワードは空白_全角空白_タブで分け_同じ語は1つにまとめる(): void
    {
        $this->assertSame(['リリース', 'テスト'], SearchKeywords::split("リリース　テスト\t リリース  "));
        $this->assertSame(['Api'], SearchKeywords::split('Api api API'));
        $this->assertSame([], SearchKeywords::split('   '));
        $this->assertSame([], SearchKeywords::split(null));
    }

    public function test_like用の記号はエスケープされる(): void
    {
        $this->assertSame('50\\%', SearchKeywords::escapeLike('50%'));
        $this->assertSame('a\\_b', SearchKeywords::escapeLike('a_b'));
        $this->assertSame('C:\\\\temp', SearchKeywords::escapeLike('C:\\temp'));
    }
}
