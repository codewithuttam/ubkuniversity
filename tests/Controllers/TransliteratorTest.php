<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class TransliteratorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(\Behat\Transliterator\Transliterator::class, false)) {
            require APPPATH . 'libraries/Transliterator.php';
        }
    }

    public function testSeemsUtf8AcceptsAscii(): void
    {
        $this->assertTrue(\Behat\Transliterator\Transliterator::seemsUtf8('abc'));
    }

    public function testSeemsUtf8RejectsInvalidUtf8Sequence(): void
    {
        $this->assertFalse(\Behat\Transliterator\Transliterator::seemsUtf8("\xC3\x28"));
    }

    public function testUnaccentReturnsSameStringWhenNoHighBytes(): void
    {
        $this->assertSame('Hello', \Behat\Transliterator\Transliterator::unaccent('Hello'));
    }

    public function testUnaccentReplacesAccentedLetters(): void
    {
        $this->assertSame('Cafe', \Behat\Transliterator\Transliterator::unaccent('Café'));
    }
}

