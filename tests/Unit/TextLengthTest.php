<?php

namespace Tests\Unit;

use App\Support\Text;
use PHPUnit\Framework\TestCase;

/**
 * 文字数の数え方（Text::length）のテスト。
 * docs/design/acceptance.md TP-4-18、screens.md 4-1・SD-20。
 */
class TextLengthTest extends TestCase
{
    /** TP-4-18: 改行は1文字（CRLF・CR も LF にそろえて1文字） */
    public function test_改行は1文字と数える(): void
    {
        $this->assertSame(3, Text::length("あ\nい"));
        $this->assertSame(3, Text::length("あ\r\nい"));
        $this->assertSame(3, Text::length("あ\rい"));
    }

    /** TP-4-18: ふつうの絵文字は1文字（コードポイントで数える） */
    public function test_絵文字は1文字と数える(): void
    {
        $this->assertSame(1, Text::length('😀'));
        $this->assertSame(1000, Text::length(str_repeat('😀', 1000)));
    }

    /** null・空は0文字 */
    public function test_nullと空は0文字(): void
    {
        $this->assertSame(0, Text::length(null));
        $this->assertSame(0, Text::length(''));
    }
}
