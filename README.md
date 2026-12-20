# Star Document Markup for Receipt Printer

Converts [Star Document Markup][markup] to a receipt of
[`laulamanapps/receipt-printer`](https://github.com/LauLamanApps/receipt-printer), and back. Written in PHP, so
no [CPUtil][CPUtil] or [.NET][dotnet] is needed. The receipt prints on every printer the core package supports.

## Installation

```bash
composer require laulamanapps/receipt-printer-star-document-markup
```

## Usage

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
```

And from a receipt to markup:

```php
use LauLamanApps\ReceiptPrinter\Domain\Enum\Alignment;
use LauLamanApps\ReceiptPrinter\Domain\Enum\FontType;
use LauLamanApps\ReceiptPrinter\Domain\ReceiptBuilder;

$receipt = ReceiptBuilder::create()
    ->align(Alignment::CENTER)
        ->bold()->magnify(3, text: 'Wi-Fi')->end()
        ->newline()
        ->separator()
        ->font(FontType::B)->underline('Valid until 2026-02-06')->end()
    ->end()
    ->cut(partial: true)
    ->build();

echo MarkupTransformer::toMarkup($receipt);
```

```txt
[align: middle]\
[bold: on]\
[magnify: width 3; height 3]\
Wi-Fi[magnify]\
[bold]\

----------------------------------------
[font: b]\
[underline: on]\
Valid until 2026-02-06[underline]\
[font]\
[align]\
[cut: partial]
```

Paste it in the [Star Document Markup Designer][designer] to see what it prints.

## Supported tags

| Tag | Notes |
|---|---|
| `align`, `bold`, `font`, `invert`, `negative`, `underline`, `upperline`, `magnify` (`mag`), `plain` | Styles; `[tag]` without parameters closes it, `[plain]` closes all |
| `column` (`col`) | `left`, `right`, `short`, `indent` |
| `barcode` (`bc`) | `type` (`qr`, `pdf417`, `code39`, `code93`, `code128`, `ean8`, `ean13`, `upca`, `upce`, `itf`), `data`; QR: `cell`, `level` |
| `image` | See [Images](#images) |
| `logo`, `cut`, `feed`, `space` (`sp`), `drawer` | |

A line of at least three `-`, `=`, `_`, `*`, `#`, `~` or `.` is a separator. A `\` at the end of a line
joins it with the next line. Tags that are not supported are left out.

Put a value with a `;` or `]` in quotes, and escape `"` and `\` in it with a `\`. `toMarkup()` does this for you:

```txt
[barcode: type qr; data "WIFI:T:nopass;S:SSID;;"]
```

## Limitations

* `toMarkup()` does not write the size and error correction of QR codes, the size of barcodes, or
  `PrintDensity`, `PrintSpeed` and sound commands.

## Images

The [`[image]` tag](https://star-m.jp/products/s_print/sdk/StarDocumentMarkup/manual/en/tag-reference/image/index.html) is converted
to an `ImageUrl` command and back:

```txt
[image: url https://example.com/logo.png; width 60%; min-width 48mm]\
```

Downloading images is off by default, see
[Images from a URL](https://github.com/LauLamanApps/receipt-printer-driver-star-micronics#images-from-a-url). Markup has no local
images, so converting an `ImageFile` to markup throws an `InvalidArgumentException`.

## License

[MIT](LICENSE)

<!--- Links -->
[markup]: https://star-m.jp/products/s_print/sdk/StarDocumentMarkup/manual/en/index.html
[CPUtil]: https://star-m.jp/products/s_print/sdk/StarCloudPRNT/manual/en/cputil.html
[dotnet]: https://star-m.jp/products/s_print/sdk/StarCloudPRNT/manual/en/api-guide.html
[designer]: https://star-document-markup-designer.smcs.site/main/index#designer
