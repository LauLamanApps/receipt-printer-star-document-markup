<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\StarDocumentMarkup;

use LauLamanApps\ReceiptPrinter\Domain\Command\Action\Cut;
use LauLamanApps\ReceiptPrinter\Domain\Command\Action\Feed;
use LauLamanApps\ReceiptPrinter\Domain\Command\Action\OpenDrawer;
use LauLamanApps\ReceiptPrinter\Domain\Command\Command;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Barcode;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Column;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\QRCode;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Separator;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Space;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Text;
use LauLamanApps\ReceiptPrinter\Domain\Command\Layout\NewLine;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Bold;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Font;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Magnify;
use LauLamanApps\ReceiptPrinter\Domain\Enum\BarcodeType;
use LauLamanApps\ReceiptPrinter\Domain\Enum\FontType;
use LauLamanApps\ReceiptPrinter\Domain\Enum\QRCodeErrorCorrection;
use LauLamanApps\ReceiptPrinter\StarDocumentMarkup\MarkupParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class MarkupParserTest extends TestCase
{
    #[Test]
    #[TestDox('It parses escaped text correctly')]
    public function itParsesEscapedText(): void
    {
        $markup = "Hello \\[World\\] \\\\ test";
        $receipt = MarkupParser::parse($markup);
        $commands = $receipt->getCommands();

        self::assertCount(1, $commands);
        self::assertInstanceOf(Text::class, $commands[0]);
        self::assertSame('Hello [World] \\ test', $commands[0]->value);
    }

    #[Test]
    #[TestDox('It parses style container commands')]
    #[DataProvider('styleProvider')]
    public function itParsesStyles(string $markup, array $expected): void
    {
        $receipt = MarkupParser::parse($markup);
        $commands = $receipt->getCommands();

        self::assertCount(count($expected), $commands);

        foreach ($expected as $i => $expectedCommand) {
            self::assertEquals($expectedCommand, $commands[$i]);
        }
    }

    public static function styleProvider(): iterable
    {
        yield 'bold' => [
            "[bold: on]\\nX[bold]\\n",
            [new Bold(new Text('X'))]
        ];

        yield 'bold and newline' => [
            "[bold: on]\\nX\n[bold]\\n",
            [new Bold(new Text('X'), New NewLine())]
        ];

        yield 'font a' => [
            "[font: a]\\nA[font]\\n",
            [new Font(FontType::A, new Text('A'))]
        ];

        yield 'magnify 2x3' => [
            "[magnify: width 2; height 3]\\nM[magnify]\\n",
            [new Magnify(2, 3, new Text('M'))]
        ];
    }

    #[Test]
    #[TestDox('It parses action commands')]
    #[DataProvider('actionProvider')]
    public function itParsesActions(string $markup, Command $expected): void
    {
        $receipt = MarkupParser::parse($markup);
        $commands = $receipt->getCommands();

        self::assertCount(1, $commands);
        self::assertEquals($expected, $commands[0]);
    }

    public static function actionProvider(): iterable
    {
        yield 'cut full' => [
            "[cut]",
            new Cut(true, false)
        ];

        yield 'cut partial' => [
            "[cut: partial]",
            new Cut(true, true)
        ];

        yield 'drawer' => [
            "[drawer]",
            new OpenDrawer()
        ];

        yield 'feed 2 lines' => [
            "[feed: length 8mm]\\n",
            new Feed(2)
        ];
    }

    #[Test]
    #[TestDox('It parses barcodes and QR codes')]
    #[DataProvider('barcodeProvider')]
    public function itParsesBarcodes(string $markup, Command $expected): void
    {
        $receipt = MarkupParser::parse($markup);
        $commands = $receipt->getCommands();

        self::assertCount(1, $commands);
        self::assertEquals($expected, $commands[0]);
    }

    public static function barcodeProvider(): iterable
    {
        yield 'barcode code39' => [
            '[barcode: type code39; data 123; hri]',
            new Barcode('123', BarcodeType::CODE39, 1, 80, true)
        ];

        yield 'barcode code128' => [
            '[barcode: type code128; data ABC; hri]',
            new Barcode('ABC', BarcodeType::CODE128, 1, 80, true)
        ];

        yield 'qr code' => [
            '[barcode: type qr; data QRDATA]',
            new QRCode('QRDATA', 5, QRCodeErrorCorrection::MEDIUM)
        ];
    }

    #[Test]
    #[TestDox('It parses columns correctly')]
    public function itParsesColumns(): void
    {
        $markup = '[column: left L; right R]';
        $receipt = MarkupParser::parse($markup);
        $commands = $receipt->getCommands();

        self::assertCount(1, $commands);
        self::assertInstanceOf(Column::class, $commands[0]);
        self::assertSame('L', $commands[0]->left[0]->value);
        self::assertSame('R', $commands[0]->right[0]->value);
    }

    #[Test]
    #[TestDox('It parses separators and spaces')]
    #[DataProvider('drawProvider')]
    public function itParsesDrawElements(string $markup, Command $expected): void
    {
        $receipt = MarkupParser::parse($markup);
        $commands = $receipt->getCommands();

        self::assertCount(1, $commands);
        self::assertEquals($expected, $commands[0]);
    }

    public static function drawProvider(): iterable
    {
        yield 'separator' => [
            str_repeat('-', 40),
            new Separator('-')
        ];

        yield 'space default' => [
            '[space]',
            new Space(1)
        ];

        yield 'space 4' => [
            '[space: count 4]',
            new Space(4)
        ];
    }

    #[Test]
    #[TestDox('It parses multiple commands in sequence')]
    public function itParsesMultipleCommands(): void
    {
        $markup = "A[bold: on]\\nB[bold]\\n\nC";
        $receipt = MarkupParser::parse($markup);
        $commands = $receipt->getCommands();

        self::assertCount(4, $commands);
        self::assertEquals(new Text('A'), $commands[0]);
        self::assertEquals(new Bold(new Text('B')), $commands[1]);
        self::assertInstanceOf(NewLine::class, $commands[2]);
        self::assertEquals(new Text('C'), $commands[3]);
    }
}
