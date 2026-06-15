<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ExampleTest extends TestCase
{
    public function testNumberToWordsHelperWorks(): void
    {
        require_once __DIR__ . '/../../application/helpers/number_to_words_helper.php';

        $helper = new Number_to_words_helper();

        $this->assertSame('one', $helper->indianCurrencyWords(1));
        $this->assertSame('ten', $helper->indianCurrencyWords(10));
    }
}
