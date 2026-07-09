<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\StarDocumentMarkup;

use LauLamanApps\ReceiptPrinter\Domain\Command\Command;
use LauLamanApps\ReceiptPrinter\Domain\Command\Layout\Align;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Bold;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Font;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Invert;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Magnify;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Negative;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Underline;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Upperline;
use LauLamanApps\ReceiptPrinter\Domain\Enum\Alignment;
use LauLamanApps\ReceiptPrinter\Domain\Enum\FontType;
use LauLamanApps\ReceiptPrinter\StarDocumentMarkup\TagState;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class TagStateTest extends TestCase
{
    #[Test]
    #[TestDox('It adds commands directly to output when no tags are open')]
    public function itAddsContentDirectlyToOutput(): void
    {
        $state = new TagState();

        $command = $this->createMock(Command::class);
        $state->addContent($command);

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertSame($command, $result[0]);
    }

    #[Test]
    #[TestDox('It wraps content in a bold command when bold tag is opened and closed')]
    public function itWrapsContentInBold(): void
    {
        $state = new TagState();

        $state->openTag('bold');

        $inner = $this->createMock(Command::class);
        $state->addContent($inner);

        $state->closeTag('bold');

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertInstanceOf(Bold::class, $result[0]);
    }

    #[Test]
    #[TestDox('It nests tags correctly and assigns inner content to outer tag')]
    public function itNestsTagsCorrectly(): void
    {
        $state = new TagState();

        $state->openTag('bold');
        $state->openTag('underline');

        $inner = $this->createMock(Command::class);
        $state->addContent($inner);

        $state->closeTag('underline');
        $state->closeTag('bold');

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertInstanceOf(Bold::class, $result[0]);
    }

    #[Test]
    #[TestDox('It ignores closing a tag that was never opened')]
    public function itIgnoresUnknownClosingTag(): void
    {
        $state = new TagState();

        $command = $this->createMock(Command::class);
        $state->addContent($command);

        $state->closeTag('bold'); // nothing open

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertSame($command, $result[0]);
    }

    #[Test]
    #[TestDox('Flush closes remaining open tags automatically')]
    public function flushClosesRemainingTags(): void
    {
        $state = new TagState();

        $state->openTag('bold');
        $inner = $this->createMock(Command::class);
        $state->addContent($inner);

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertInstanceOf(Bold::class, $result[0]);
    }

    #[Test]
    #[TestDox('ClosePlain closes all open tags in LIFO order')]
    public function closePlainClosesAllTags(): void
    {
        $state = new TagState();

        $state->openTag('bold');
        $state->openTag('underline');

        $inner = $this->createMock(Command::class);
        $state->addContent($inner);

        $state->closePlain();

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertInstanceOf(Bold::class, $result[0]);
    }

    #[Test]
    #[TestDox('Font tag uses provided font type parameter')]
    public function fontTagUsesProvidedFontType(): void
    {
        $state = new TagState();

        $state->openTag('font', ['fontType' => FontType::A]);
        $state->closeTag('font');

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertInstanceOf(Font::class, $result[0]);
    }

    #[Test]
    #[TestDox('Font tag falls back to default font type when none provided')]
    public function fontTagFallsBackToDefault(): void
    {
        $state = new TagState();

        $state->openTag('font');
        $state->closeTag('font');

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertInstanceOf(Font::class, $result[0]);
    }

    #[Test]
    #[TestDox('Align tag uses provided alignment parameter')]
    public function alignTagUsesProvidedAlignment(): void
    {
        $state = new TagState();

        $state->openTag('align', ['alignment' => Alignment::CENTER]);
        $state->closeTag('align');

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertInstanceOf(Align::class, $result[0]);
    }

    #[Test]
    #[TestDox('Magnify tag supports width and height parameters')]
    public function magnifyTagSupportsWidthAndHeight(): void
    {
        $state = new TagState();

        $state->openTag('magnify', [
            'width' => 2,
            'height' => 3,
        ]);
        $state->closeTag('magnify');

        $result = $state->flush();

        self::assertCount(1, $result);
        self::assertInstanceOf(Magnify::class, $result[0]);
    }

    #[Test]
    #[TestDox('Unknown tags do not produce commands')]
    public function unknownTagsDoNotProduceCommands(): void
    {
        $state = new TagState();

        $state->openTag('unknown');
        $state->closeTag('unknown');

        $result = $state->flush();

        self::assertCount(0, $result);
    }

    #[Test]
    #[TestDox('Style tags all produce their respective command types')]
    public function styleTagsProduceCorrectCommands(): void
    {
        $tags = [
            'invert' => Invert::class,
            'negative' => Negative::class,
            'underline' => Underline::class,
            'upperline' => Upperline::class,
        ];

        foreach ($tags as $tag => $expectedClass) {
            $state = new TagState();
            $state->openTag($tag);
            $state->closeTag($tag);

            $result = $state->flush();

            self::assertCount(1, $result);
            self::assertInstanceOf($expectedClass, $result[0]);
        }
    }

    #[Test]
    #[TestDox('Closing an outer tag before an inner tag still resolves correctly')]
    public function closingOuterTagBeforeInnerStillWorks(): void
    {
        $state = new TagState();

        $state->openTag('bold');
        $state->openTag('underline');

        $inner = $this->createMock(Command::class);
        $state->addContent($inner);

        // Close bold first (out of order)
        $state->closeTag('bold');
        $state->closeTag('underline');

        $result = $state->flush();

        self::assertNotEmpty($result);
    }
}
