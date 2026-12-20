<?php

declare(strict_types=1);

namespace Tests\Integration\LauLamanApps\ReceiptPrinter\StarDocumentMarkup;

use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Column;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Pdf417;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\QRCode;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Text;
use LauLamanApps\ReceiptPrinter\Domain\Receipt;
use LauLamanApps\ReceiptPrinter\StarDocumentMarkup\MarkupTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ParameterValueTest extends TestCase
{
    #[Test]
    public function itWritesDataWithASemicolonInQuotes(): void
    {
        self::assertSame(
            '[barcode: type qr; data "WIFI:T:nopass;S:SSID;;"]',
            MarkupTransformer::toMarkup(new Receipt([], [new QRCode('WIFI:T:nopass;S:SSID;;')]))
        );
    }

    #[Test]
    #[DataProvider('values')]
    public function itKeepsValuesWhenConvertingToMarkupAndBack(string $value): void
    {
        $markup = MarkupTransformer::toMarkup(new Receipt([], [
            new QRCode($value),
            new Column([new Text($value)], [new Text($value)], [new Text($value)]),
        ]));
        $commands = MarkupTransformer::fromMarkup($markup)->getCommands();

        self::assertSame($value, $commands[0]->data);
        self::assertSame([$value, $value, $value], [
            $commands[1]->left[0]->value,
            $commands[1]->right[0]->value,
            $commands[1]->short[0]->value,
        ]);
    }

    public static function values(): iterable
    {
        yield 'plain' => ['https://example.com/?a=b'];
        yield 'semicolons' => ['WIFI:T:WPA;S:My net;P:a\;b;;'];
        yield 'brackets' => ['a]b[c'];
        yield 'quotes' => ['"quoted"'];
        yield 'one quote' => ['5" pizza'];
        yield 'backslash at the end' => ['C:\\'];
        yield 'backslash before a bracket' => ['\\]'];
        yield 'spaces around' => [' x '];
    }

    #[Test]
    public function itReadsTheExampleOfTheManual(): void
    {
        $commands = MarkupTransformer::fromMarkup(
            '[barcode: type pdf417; data "1234567890!\"#$%&\'()=~|-^\\\\`{@[+*};:]<>?_,./"]after'
        )->getCommands();

        self::assertInstanceOf(Pdf417::class, $commands[0]);
        self::assertSame('1234567890!"#$%&\'()=~|-^\\`{@[+*};:]<>?_,./', $commands[0]->data);
        self::assertSame('after', $commands[1]->value);
    }

    #[Test]
    public function itReadsQuotesThatAreNotAroundTheWholeValue(): void
    {
        $commands = MarkupTransformer::fromMarkup('[column: left "Deluxe" room; right 5]')->getCommands();

        self::assertSame('"Deluxe" room', $commands[0]->left[0]->value);
        self::assertSame('5', $commands[0]->right[0]->value);
    }
}
