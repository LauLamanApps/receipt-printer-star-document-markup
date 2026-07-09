<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\StarDocumentMarkup;

use LauLamanApps\ReceiptPrinter\Domain\Command\Action\Cut;
use LauLamanApps\ReceiptPrinter\Domain\Command\Action\Feed;
use LauLamanApps\ReceiptPrinter\Domain\Command\Action\OpenDrawer;
use LauLamanApps\ReceiptPrinter\Domain\Command\Command;
use LauLamanApps\ReceiptPrinter\Domain\Command\ContainerCommand;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Barcode;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Column;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\QRCode;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Separator;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Space;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Text;
use LauLamanApps\ReceiptPrinter\Domain\Command\Layout\Align;
use LauLamanApps\ReceiptPrinter\Domain\Command\Layout\NewLine;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Bold;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Font;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Magnify;
use LauLamanApps\ReceiptPrinter\Domain\Enum\Alignment;
use LauLamanApps\ReceiptPrinter\Domain\Enum\BarcodeType;
use LauLamanApps\ReceiptPrinter\Domain\Enum\FontType;
use LauLamanApps\ReceiptPrinter\Domain\Receipt;
use LauLamanApps\ReceiptPrinter\StarDocumentMarkup\MarkupSerializer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class MarkupSerializerTest extends TestCase
{
    #[Test]
    #[TestDox('It escapes special characters in text')]
    public function itEscapesText(): void
    {
        $receipt = new Receipt([], [
            new Text('Hello [World] \\ test')
        ]);

        $result = MarkupSerializer::serialize($receipt);

        self::assertSame('Hello \\[World\\] \\\\ test', $result);
    }

    #[Test]
    #[TestDox('It serializes style and layout container commands')]
    #[DataProvider('containerProvider')]
    public function itSerializesContainers(Command $command, string $expected): void
    {
        $receipt = new Receipt([], [$command]);

        self::assertSame($expected, MarkupSerializer::serialize($receipt));
    }

    public static function containerProvider(): iterable
    {
        yield 'bold' => [
            new Bold(new Text('X')),
            "[bold: on]\\\nX[bold]\\\n"
        ];

        yield 'font a' => [
            new Font(FontType::A, new Text('A')),
            "[font: a]\\\nA[font]\\\n"
        ];

        yield 'magnify 2x3' => [
            new Magnify(2, 3, new Text('M')),
            "[magnify: width 2; height 3]\\\nM[magnify]\\\n"
        ];

        yield 'align center' => [
            new Align(Alignment::CENTER, new Text('C')),
            "[align: middle]\\\nC[align]\\\n"
        ];
    }

    #[Test]
    #[TestDox('It serializes draw commands')]
    #[DataProvider('drawProvider')]
    public function itSerializesDrawCommands(Command $command, string $expected): void
    {
        $receipt = new Receipt([], [$command]);

        self::assertSame($expected, MarkupSerializer::serialize($receipt));
    }

    public static function drawProvider(): iterable
    {
        yield 'separator default' => [
            new Separator(),
            str_repeat('-', 40) . "\n"
        ];

        yield 'space single' => [
            new Space(1),
            '[space]'
        ];

        yield 'space multiple' => [
            new Space(4),
            '[space: count 4]'
        ];

        yield 'qr code' => [
            new QRCode('abc'),
            '[barcode: type qr; data abc]'
        ];

        yield 'column simple' => [
            new Column(
                left: [new Text('L')],
                right: [new Text('R')]
            ),
            '[column: left L; right R]' . "\n"
        ];
    }

    #[Test]
    #[TestDox('It serializes action and control commands')]
    #[DataProvider('actionProvider')]
    public function itSerializesActions(Command $command, string $expected): void
    {
        $receipt = new Receipt([], [$command]);

        self::assertSame($expected, MarkupSerializer::serialize($receipt));
    }

    public static function actionProvider(): iterable
    {
        yield 'newline' => [
            new NewLine(),
            "\n"
        ];

        yield 'feed 2 lines' => [
            new Feed(2),
            "[feed: length 8mm]\\\n"
        ];

        yield 'drawer' => [
            new OpenDrawer(),
            "[drawer]\\n"
        ];
    }

    #[Test]
    #[TestDox('It serializes cut variants correctly')]
    #[DataProvider('cutProvider')]
    public function itSerializesCuts(Cut $cut, string $expected): void
    {
        $receipt = new Receipt([], [$cut]);

        self::assertSame($expected, MarkupSerializer::serialize($receipt));
    }

    public static function cutProvider(): iterable
    {
        yield 'default cut' => [
            new Cut(),
            '[cut]',
        ];

        yield 'explicit full cut' => [
            new Cut(true, false),
            '[cut]',
        ];

        yield 'partial with feed' => [
            new Cut(true, true),
            '[cut: partial]',
        ];

        yield 'partial without feed' => [
            new Cut(false, true),
            '[cut: partial]',
        ];
    }

    #[Test]
    #[TestDox('It serializes barcode variants correctly')]
    #[DataProvider('barcodeProvider')]
    public function itSerializesBarcodes(Barcode $barcode, string $expected): void
    {
        $receipt = new Receipt([], [$barcode]);

        self::assertSame($expected, MarkupSerializer::serialize($receipt));
    }

    public static function barcodeProvider(): iterable
    {
        yield 'default barcode' => [
            new Barcode('123'),
            '[barcode: type code39; data 123; hri]',
        ];

        yield 'code128 with hri' => [
            new Barcode('ABC', BarcodeType::CODE128, hri: true),
            '[barcode: type code128; data ABC; hri]',
        ];

        yield 'ean13 without hri' => [
            new Barcode('1234567890123', BarcodeType::EAN13, hri: false),
            '[barcode: type ean13; data 1234567890123]',
        ];

        yield 'upce custom size ignored' => [
            new Barcode('42', BarcodeType::UPC_E, width: 5, height: 200, hri: true),
            '[barcode: type upce; data 42; hri]',
        ];
    }

    #[Test]
    #[TestDox('It serializes multiple commands in correct order')]
    public function itSerializesMultipleCommands(): void
    {
        $receipt = new Receipt([], [
            new Text('A'),
            new Bold(new Text('B')),
            new NewLine(),
            new Text('C'),
        ]);

        $result = MarkupSerializer::serialize($receipt);

        self::assertSame(
            "A[bold: on]\\\nB[bold]\\\n\nC",
            $result
        );
    }

    #[Test]
    #[TestDox('It serializes nested containers correctly')]
    public function itSerializesNestedContainers(): void
    {
        $receipt = new Receipt([], [
            new Bold(
                new Font(FontType::B,
                    new Text('X')
                )
            )
        ]);

        $result = MarkupSerializer::serialize($receipt);

        self::assertSame(
            "[bold: on]\\\n[font: b]\\\nX[font]\\\n[bold]\\\n",
            $result
        );
    }
}
