<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class NumberToWordsHelperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(Number_to_words_helper::class, false)) {
            require APPPATH . 'helpers/number_to_words_helper.php';
        }
    }

    public function testIndianCurrencyWordsForSingleDigit(): void
    {
        $helper = new Number_to_words_helper();
        $this->assertSame('five', $helper->indianCurrencyWords(5));
    }

    public function testIndianCurrencyWordsForTeens(): void
    {
        $helper = new Number_to_words_helper();
        $this->assertSame('nineteen', $helper->indianCurrencyWords(19));
    }

    public function testIndianCurrencyWordsForTens(): void
    {
        $helper = new Number_to_words_helper();
        $this->assertSame('twenty zero', $helper->indianCurrencyWords(20));
        $this->assertSame('twenty one', $helper->indianCurrencyWords(21));
    }

    public function testIndianCurrencyWordsForHundreds(): void
    {
        $helper = new Number_to_words_helper();
        $this->assertSame('one hundred one', $helper->indianCurrencyWords(101));
    }

    public function testIndianCurrencyWordsForThousands(): void
    {
        $helper = new Number_to_words_helper();
        $this->assertSame('one thousand one', $helper->indianCurrencyWords(1001));
    }
}

