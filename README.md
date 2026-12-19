# Star Document Markup to Printer Control Commands

Convert print data created in Star Document Markup format into printer control commands supported by `laulamanapps/receipt-printer`
Fully written in PHP so no [CPUtil][CPUtil] or [.NET][dotnet] needed

This library can be used with all printers supported by `laulamanapps/receipt-printer`.



example:

```php

$receipt = new Receipt(
    [], // settings
    [
        new Align(
            Alignment::CENTER,
            new Bold(new Magnify(3, text: new Text("Wi-Fi"))), new NewLine(),
            new Magnify(2, text: new Text("YourWifi")), new NewLine(),
            new Separator(),
            new Magnify(2, text: new Negative(new Text("12345-67890"))), new NewLine(),
            new Font(FontType::B, new Underline(new Text("Valid until {$date}"))), new NewLine(),
            new Separator("."),
            new QRCode("WIFI:T:nopass;S:SSID;;", 8, QRCodeErrorCorrection::MEDIUM)
        ),
        new Cut(partial: true)
    ]
);

$markupTransformer = new MarkupTransformer();
$markup = $markupTransformer->toMarkup($receipt);
```
The output:

```txt
[align: middle]\
[bold: on]\
[magnify: width 3; height 3]\
Wi-Fi[magnify]\
[bold]\

[magnify: width 2; height 2]\
YourWifi[magnify]\

----------------------------------------
[magnify: width 2; height 2]\
[negative: on]\
12345-67890[negative]\
[magnify]\

[font: b]\
[underline: on]\
Valid until 2026-02-06[underline]\
[font]\

........................................
[barcode: type qr; data WIFI:T:nopass;S:SSID;;][align]\
[cut: partial]
```

This can be pasted in to the [star document markup designer][designer] tool.

and convert it back to a receipt:

```php
$transformer = new MarkupTransformer();
$receipt = $transformer->toReceipt($markup);
```



<!--- Links -->
[CPUtil]: https://star-m.jp/products/s_print/sdk/StarCloudPRNT/manual/en/cputil.html
[dotnet]: https://star-m.jp/products/s_print/sdk/StarCloudPRNT/manual/en/api-guide.html
[designer]: https://star-document-markup-designer.smcs.site/main/index#designer

## License

[MIT](LICENSE)
