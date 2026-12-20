<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\StarDocumentMarkup;

use LauLamanApps\ReceiptPrinter\Domain\Command\Action\Cut;
use LauLamanApps\ReceiptPrinter\Domain\Command\Action\Feed;
use LauLamanApps\ReceiptPrinter\Domain\Command\Action\OpenDrawer;
use LauLamanApps\ReceiptPrinter\Domain\Command\Command;
use LauLamanApps\ReceiptPrinter\Domain\Command\ContainerCommand;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Barcode;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Column;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\GS1DataBarExpanded;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\ImageFile;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\ImageUrl;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Logo;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Pdf417;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\QRCode;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Separator;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Space;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Text;
use LauLamanApps\ReceiptPrinter\Domain\Command\Layout\Align;
use LauLamanApps\ReceiptPrinter\Domain\Command\Layout\NewLine;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Bold;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Font;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Invert;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Magnify;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Negative;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Underline;
use LauLamanApps\ReceiptPrinter\Domain\Command\Style\Upperline;
use LauLamanApps\ReceiptPrinter\Domain\Enum\Alignment;
use LauLamanApps\ReceiptPrinter\Domain\Enum\BarcodeType;
use LauLamanApps\ReceiptPrinter\Domain\Enum\FontType;
use LauLamanApps\ReceiptPrinter\Domain\Receipt;

/**
 * Serializes Receipt domain objects into Star Document Markup
 */
final class MarkupSerializer
{
    public static function serialize(Receipt $receipt): string
    {
        $markup = [];

        foreach ($receipt->getCommands() as $command) {
            $cmd = self::commandToMarkup($command);
            if ($cmd !== null) {
                $markup[] = $cmd;
            }
        }

        return implode('', $markup);
    }

    private static function commandToMarkup(Command $command): ?string
    {
        return match(true) {
            $command instanceof Text => self::escapeText($command->value),
            $command instanceof Bold => self::boldToMarkup($command),
            $command instanceof Font => self::fontToMarkup($command),
            $command instanceof Invert => self::invertToMarkup($command),
            $command instanceof Negative => self::negativeToMarkup($command),
            $command instanceof Underline => self::underlineToMarkup($command),
            $command instanceof Upperline => self::upperlineToMarkup($command),
            $command instanceof Magnify => self::magnifyToMarkup($command),
            $command instanceof Align => self::alignToMarkup($command),
            $command instanceof Separator => self::separatorToMarkup($command)."\n",
            $command instanceof Space => self::spaceToMarkup($command),
            $command instanceof Column => self::columnToMarkup($command). "\n",
            $command instanceof Cut => self::cutToMarkup($command),
            $command instanceof NewLine => "\n",
            $command instanceof Feed => '[feed: length ' . ($command->lines * 4) . "mm]\\\n",
            $command instanceof OpenDrawer => "[drawer]\\n",
            $command instanceof Logo => '[logo: key ' . str_pad((string)$command->number, 2, '0', STR_PAD_LEFT) . '; s ' . $command->scale . "]\n",
            $command instanceof ImageUrl => self::imageToMarkup($command),
            $command instanceof ImageFile => throw new \InvalidArgumentException(sprintf(
                'Image file "%s" cannot be converted to Star Document Markup, which only supports images from a URL. Use ImageUrl instead.',
                $command->filePath
            )),
            $command instanceof QRCode => '[barcode: type qr; data ' . self::escapeValue($command->data) . ']',
            $command instanceof Barcode => self::barcodeToMarkup($command),
            $command instanceof Pdf417 => '[barcode: type pdf417; data ' . self::escapeValue($command->data) . ']',
            $command instanceof GS1DataBarExpanded => '[barcode: type gs1databar-expanded; data ' . self::escapeValue($command->data) . ']',
            default => null,
        };
    }

    private static function boldToMarkup(Bold $command): string
    {
        $children = self::getChildrenText($command);
        return "[bold: on]\\\n" . $children . "[bold]\\\n";
    }

    private static function fontToMarkup(Font $command): string
    {
        $children = self::getChildrenText($command);
        $fontName = $command->type === FontType::B ? 'b' : 'a';
        return '[font: ' . $fontName . "]\\\n" . $children . "[font]\\\n";
    }

    private static function invertToMarkup(Invert $command): string
    {
        $children = self::getChildrenText($command);
        return "[invert: on]\\\n" . $children . "[invert]\\\n";
    }

    private static function negativeToMarkup(Negative $command): string
    {
        $children = self::getChildrenText($command);
        return "[negative: on]\\\n" . $children . "[negative]\\\n";
    }

    private static function underlineToMarkup(Underline $command): string
    {
        $children = self::getChildrenText($command);
        return "[underline: on]\\\n" . $children . "[underline]\\\n";
    }

    private static function upperlineToMarkup(Upperline $command): string
    {
        $children = self::getChildrenText($command);
        return "[upperline: on]\\\n" . $children . "[upperline]\\\n";
    }

    private static function magnifyToMarkup(Magnify $command): string
    {
        $width = $command->width ?? 1;
        $height = $command->height ?? $width;
        $children = self::getChildrenText($command);

        return '[magnify: width ' . $width . '; height ' . $height . "]\\\n" . $children . "[magnify]\\\n";
    }

    private static function alignToMarkup(Align $command): string
    {
        $alignment = match($command->mode) {
            Alignment::LEFT => 'left',
            Alignment::CENTER => 'middle',
            Alignment::RIGHT => 'right',
        };

        $children = array_map(
            fn($child) => self::commandToMarkup($child),
            $command->children()
        );

        return '[align: ' . $alignment . "]\\\n" . implode('', array_filter($children)) . "[align]\\\n";
    }

    private static function separatorToMarkup(Separator $command): string
    {
        // Get the separator character (default to '-')
        $char = $command->char ?? '-';

        // Output a line of 40 characters (standard receipt width approximation)
        return str_repeat($char, 40);
    }

    private static function spaceToMarkup(Space $command): string
    {
        // Get the space count (default to 1)
        $count = $command->count ?? 1;

        // For single space, use short form
        if ($count === 1) {
            return '[space]';
        }

        // For multiple spaces, use explicit count
        return '[space: count ' . $count . ']';
    }

    private static function columnToMarkup(Column $command): string
    {
        $column = '[column: left ' . self::escapeValue(implode('', array_map(fn($c) => self::flattenText($c), $command->left)));
        $column .= '; right ' . self::escapeValue(implode('', array_map(fn($c) => self::flattenText($c), $command->right)));

        if ($command->short) {
            $column .= '; short ' . self::escapeValue(implode('', array_map(fn($c) => self::flattenText($c), $command->short)));
        }

        if ($command->indent) {
            $column .= '; indent ' . $command->indent * 12;
        }

        $column .= ']';
        return $column;
    }

    private static function flattenText(Command $command): string
    {
        return match (true) {
            $command instanceof Text => $command->value,
            $command instanceof ContainerCommand => implode('', array_map(fn($c) => self::flattenText($c), $command->children())),
            default => '',
        };
    }

    private static function imageToMarkup(ImageUrl $command): string
    {
        // These characters have a meaning in markup. Data URLs need their ; and never contain brackets.
        $url = strncasecmp($command->url, 'data:', 5) === 0
            ? $command->url
            : str_replace([';', '[', ']', '\\'], ['%3B', '%5B', '%5D', '%5C'], $command->url);

        $markup = '[image: url ' . $url;
        if ($command->width !== null) {
            $markup .= '; width ' . $command->width;
        }
        if ($command->minWidth !== null) {
            $markup .= '; min-width ' . $command->minWidth;
        }

        // The paper already moves to the next line after an image
        return $markup . "]\\\n";
    }

    private static function cutToMarkup(Cut $command): string
    {
        if ($command->partial) {
            return '[cut: partial]';
        }
        return '[cut]';
    }

    private static function barcodeToMarkup(Barcode $command): string
    {
        $type = match($command->type) {
            BarcodeType::CODE39 => 'code39',
            BarcodeType::CODE93 => 'code93',
            BarcodeType::CODE128 => 'code128',
            BarcodeType::EAN13 => 'ean13',
            BarcodeType::EAN8 => 'ean8',
            BarcodeType::UPC_A => 'upca',
            BarcodeType::UPC_E => 'upce',
            BarcodeType::ITF => 'itf',
            default => null,
        };

        $hri = $command->hri ? '; hri' : '';
        return '[barcode: type ' . $type . '; data ' . self::escapeValue($command->data) . $hri . ']';
    }

    private static function getChildrenText($command): string
    {
        if (!$command instanceof ContainerCommand) {
            return '';
        }

        $children = $command->children();
        $texts = [];

        foreach ($children as $child) {
            $texts[] = self::commandToMarkup($child) ?? '';
        }

        return implode('', $texts);
    }

    /** Puts a parameter value in quotes when it has characters with a meaning in a tag */
    private static function escapeValue(string $value): string
    {
        if (!preg_match('/[;\[\]"\\\\]|^\s|\s$/', $value)) {
            return $value;
        }

        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    private static function escapeText(string $text): string
    {
        return str_replace(['\\', '[', ']'], ['\\\\', '\\[', '\\]'], $text);
    }
}