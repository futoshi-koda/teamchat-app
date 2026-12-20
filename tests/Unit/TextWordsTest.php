<?php

namespace Tests\Unit;

use App\Support\Text;
use PHPUnit\Framework\TestCase;

/**
 * 空白の定義（前後の空白を除く `Text::normalize` と、語に分ける `Text::words` が同じ空白を使う）と、改行の LF 化のテスト。
 * docs/design/acceptance.md TP-6-03・TP-4-18、screens.md 4-1・SD-20・SD-29 ⑥。
 */
class TextWordsTest extends TestCase
{
    public function test_語は半角と全角の空白_タブ_改行で分かれ_空は除かれる(): void
    {
        $this->assertSame(['あ', 'い', 'う', 'え', 'お'], Text::words("あ い　う\tえ\nお"));
        $this->assertSame(['あ'], Text::words('  あ  '));
        $this->assertSame([], Text::words('   '));
        $this->assertSame([], Text::words(''));
    }

    /** 前後から取り除く空白と、語を分ける空白は、同じもの（空白だけの文字列は、どちらでも「何もない」） */
    public function test_前後を除く空白と_語を分ける空白は同じ(): void
    {
        foreach ([' ', '　', "\t", "\n", "\u{00A0}", "\u{2003}", "\u{3000}"] as $space) {
            $this->assertSame('', Text::normalize($space.$space));
            $this->assertSame([], Text::words($space.$space));
            $this->assertSame(['あ', 'い'], Text::words('あ'.$space.'い'));
            $this->assertSame('あ'.$space.'い', Text::normalize($space.'あ'.$space.'い'.$space));
        }
    }

    public function test_utf8として不正な文字列は_語に分けられず空になる(): void
    {
        $this->assertSame([], Text::words("\xFF"));
    }

    public function test_改行はcrlfもcrもlfにそろう(): void
    {
        $this->assertSame("あ\nい\nう", Text::normalizeNewlines("あ\r\nい\rう"));
        $this->assertSame("あ\nい", Text::normalize("\r\n あ\r\nい \r"));
    }
}
