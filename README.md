# Star Document Markup for Receipt Printer

Converts [Star Document Markup](https://star-m.jp/products/s_print/sdk/StarDocumentMarkup/manual/en/index.html) to a
receipt of [`receipt-printer`](https://github.com/LauLamanApps/receipt-printer), and back. In PHP, so without the CPUtil tool of Star.

The language comes from Star, but you do not need a Star printer: it works with every driver that supports the same
commands.

**[Full documentation](https://laulamanapps.github.io/receipt-printer/)** · [Star Document Markup](https://laulamanapps.github.io/receipt-printer/markup/)

## Installation

```bash
composer require laulamanapps/receipt-printer-star-document-markup
```

## Quick reference

```php
use LauLamanApps\ReceiptPrinter\StarDocumentMarkup\MarkupTransformer;

$receipt = MarkupTransformer::fromMarkup(<<<'MARKUP'
    [align: middle]\
    [magnify: width 2; height 2]\
    Wi-Fi
    [magnify]\
    [align]\
    [column: left Coffee; right 2.50]
    [barcode: type qr; data https://example.com; cell 6]
    [cut: partial]
    MARKUP);

$printer->print($receipt);

echo MarkupTransformer::toMarkup($receipt); // and back
```

| Tag | |
|---|---|
| `align`, `bold`, `font`, `invert`, `negative`, `underline`, `upperline`, `magnify` | Without parameters it ends the style; `[plain]` ends all |
| `column` | `left`, `right`, `short`, `indent` |
| `barcode` | `type`, `data`; for QR also `cell` and `level` |
| `image` | `url`, `width`, `min-width`; first [allow images from a URL](https://laulamanapps.github.io/receipt-printer/star-driver/#images-from-a-url) |
| `logo`, `cut`, `feed`, `space`, `drawer` | |

- A `\` at the end of a line joins it with the next line.
- Put a value with a `;` or `]` in quotes: `data "WIFI:T:nopass;S:SSID;;"`.
- Tags that are not supported are left out.

What `toMarkup()` cannot write is in the [documentation](https://laulamanapps.github.io/receipt-printer/markup/#a-receipt-to-markup).

## Tests

```bash
composer install
composer test
```

## License

[MIT](LICENSE)
