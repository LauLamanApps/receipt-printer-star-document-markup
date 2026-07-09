<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\StarDocumentMarkup;

use LauLamanApps\ReceiptPrinter\Domain\Receipt;

final readonly class MarkupTransformer
{
    public static function fromMarkup(string $markup): Receipt
    {
        return MarkupParser::parse($markup);
    }

    public static function toMarkup(Receipt $receipt): string
    {
        return MarkupSerializer::serialize($receipt);
    }
}
