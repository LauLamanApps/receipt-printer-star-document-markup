<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\StarDocumentMarkup;

use LauLamanApps\ReceiptPrinter\Domain\Command\Action\Cut;
use LauLamanApps\ReceiptPrinter\Domain\Command\Action\Feed;
use LauLamanApps\ReceiptPrinter\Domain\Command\Action\OpenDrawer;
use LauLamanApps\ReceiptPrinter\Domain\Command\Command;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Barcode;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Column;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\ImageUrl;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\ImageWidth;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Logo;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Pdf417;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\QRCode;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Separator;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Space;
use LauLamanApps\ReceiptPrinter\Domain\Command\Draw\Text;
use LauLamanApps\ReceiptPrinter\Domain\Command\Layout\NewLine;
use LauLamanApps\ReceiptPrinter\Domain\Enum\Alignment;
use LauLamanApps\ReceiptPrinter\Domain\Enum\BarcodeType;
use LauLamanApps\ReceiptPrinter\Domain\Enum\FontType;
use LauLamanApps\ReceiptPrinter\Domain\Enum\QRCodeErrorCorrection;
use LauLamanApps\ReceiptPrinter\Domain\Receipt;

/**
 * Parses Star Document Markup into Receipt domain objects
 */
final class MarkupParser
{
    private const QUOTED_VALUE = '"(?:[^"\\\\]|\\\\.)*+"';

    /** "name", "name value" or "name "quoted value"". The ; before base64 belongs to a data URL. */
    private const PARAMETER = '\s*+[^\s;\]]++\s++' . self::QUOTED_VALUE . '\s*+(?=[;\]]|$)|(?:[^;\]\\\\]|\\\\.|\\\\$|;(?=base64,))++';

    public static function parse(string $markup): Receipt
    {
        $lines = explode("\n", $markup);
        $state = new TagState();

        foreach ($lines as $i => $line) {
            $isLastLine = $i === count($lines) - 1;
            self::processLine($line, $state, $isLastLine);
        }

        // Flush any remaining content
        $commands = $state->flush();

        return new Receipt([], $commands);
    }

    private static function processLine(string $line, TagState $state, bool $isLastLine): void
    {
        // Remove all \n escape sequences (they're just for formatting, not semantic)
        $line = str_replace("\\n", "", $line);

        $line = trim($line);

        // An empty line is a line feed
        if ($line === '') {
            if (!$isLastLine) {
                $state->addContent(new NewLine());
            }
            return;
        }

        // A single \ at the end escapes the line feed; \\ is an escaped backslash
        $trailingBackslashes = strlen($line) - strlen(rtrim($line, '\\'));
        $escapesLineFeed = $trailingBackslashes % 2 === 1;
        if ($escapesLineFeed) {
            $line = substr($line, 0, -1);
            if ($line === '') {
                return;
            }
        }

        // Check if line is a separator (repeated character)
        if (self::isSeparatorLine($line)) {
            $char = $line[0];
            $state->addContent(new Separator($char));
            // Separators don't automatically add newlines
            return;
        }

        // Parse tags and text with state tracking
        $tokens = self::tokenizeLine($line);
        foreach ($tokens as $token) {
            if ($token["type"] === "tag") {
                self::processTag($token["content"], $state);
            } else {
                // Plain text
                $text = self::unescapeText($token["content"]);
                if ($text !== '') {
                    $state->addContent(new Text($text));
                }
            }
        }

        // Add NewLine at end of line unless:
        // 1. It's the last line
        // 2. The line feed is escaped
        // 3. Line only contains a column tag
        if (!$isLastLine && !$escapesLineFeed) {
            if (count($tokens) === 1 && $tokens[0]["type"] === "tag") {
                $parts = self::parseTagParts($tokens[0]["content"]);
                $tagName = self::normalizeTag($parts["name"]);
                if ($tagName === "column") {
                    return;
                }
            }
            $state->addContent(new NewLine());
        }
    }

    private static function isSeparatorLine(string $line): bool
    {
        // Must be at least 3 characters
        if (strlen($line) < 3) {
            return false;
        }

        // Get first character
        $firstChar = $line[0];

        // Common separator characters
        $separatorChars = ['-', '=', '_', '*', '#', '~', '.'];

        if (!in_array($firstChar, $separatorChars)) {
            return false;
        }

        // Check if entire line is the same character
        return strlen(ltrim($line, $firstChar)) === 0;
    }

    private static function processTag(string $tagContent, TagState $state): void
    {
        $parts = self::parseTagParts($tagContent);
        $tagName = self::normalizeTag($parts['name']);
        $params = $parts['params'];

        // Special case: drawer
        if ($tagName === 'drawer') {
            $state->addContent(self::parseDrawer($params));
            return;
        }

        // Handle closing tags (tags with no params or with 'off' param)
        if (empty($params) || isset($params['off'])) {
            if ($tagName === 'plain') {
                $state->closePlain();
                return;
            } elseif (!in_array($tagName, ['cut', 'feed', 'space', 'separator', 'logo', 'barcode', 'column', 'image'])) {
                // Only close container tags, not action/draw tags
                $state->closeTag($tagName);
                return;
            }
        }

        // Handle opening tags for container commands
        if (in_array($tagName, ['bold', 'font', 'invert', 'negative', 'underline', 'upperline', 'magnify', 'align'])) {
            if (isset($params['on']) || self::isOpeningTag($tagName, $params)) {
                $state->openTag($tagName, self::prepareParams($tagName, $params));
            }
            return;
        }

        // Handle other non-container commands
        $command = self::createNonContainerCommand($tagName, $params);
        if ($command !== null) {
            $state->addContent($command);
        }
    }


    private static function isOpeningTag(string $tagName, array $params): bool
    {
        return match($tagName) {
            'magnify' => isset($params['width']) || isset($params['height']) || isset($params['w']) || isset($params['h']),
            'align' => isset($params['left']) || isset($params['middle']) || isset($params['center']) || isset($params['centre']) || isset($params['right']),
            'font' => isset($params['b']) || isset($params['a']) || isset($params['name']),
            default => true,
        };
    }

    private static function prepareParams(string $tagName, array $params): array
    {
        return match($tagName) {
            'magnify' => [
                'width' => (int)($params['width'] ?? $params['w'] ?? 1),
                'height' => (int)($params['height'] ?? $params['h'] ?? ($params['width'] ?? $params['w'] ?? 1)),
            ],
            'align' => [
                'alignment' => self::parseAlignment($params),
            ],
            'font' => [
                'fontType' => self::parseFontType($params),
            ],
            default => [],
        };
    }

    private static function parseAlignment(array $params): Alignment
    {
        if (isset($params['left'])) {
            return Alignment::LEFT;
        } elseif (isset($params['middle']) || isset($params['centre']) || isset($params['center'])) {
            return Alignment::CENTER;
        } elseif (isset($params['right'])) {
            return Alignment::RIGHT;
        }
        return Alignment::LEFT;
    }

    private static function parseFontType(array $params): FontType
    {
        if (isset($params['b']) || (isset($params['name']) && $params['name'] === 'b')) {
            return FontType::B;
        }
        return FontType::A;
    }

    private static function createNonContainerCommand(string $tagName, array $params): ?Command
    {
        return match($tagName) {
            'column' => self::parseColumn($params),
            'separator' => new Separator(),
            'space' => self::parseSpace($params),
            'cut' => self::parseCut($params),
            'feed' => self::parseFeed($params),
            'logo' => self::parseLogo($params),
            'image' => self::parseImage($params),
            'barcode' => self::parseBarcode($params),
            default => null,
        };
    }

    private static function parseDrawer(array $params): OpenDrawer
    {
        $id = isset($params['id']) ? (int)$params['id'] : null;

        // Support aliases p -> pulse, d -> delay
        $pulse = isset($params['pulse']) ? (int)$params['pulse'] : (isset($params['p']) ? (int)$params['p'] : null);
        $delay = isset($params['delay']) ? (int)$params['delay'] : (isset($params['d']) ? (int)$params['d'] : null);

        return new OpenDrawer(
            id: $id,
            pulse: $pulse,
            delay: $delay
        );
    }

    private static function parseColumn(array $params): ?Command
    {
        $left = isset($params['left']) ? (string) $params['left'] : '';
        $right = isset($params['right']) ? (string) $params['right'] : '';
        $short = isset($params['short']) ? (string) $params['short'] : null;
        $indent = isset($params['indent']) ? (int) $params['indent'] : null;

        return new Column(
            $left !== '' ? [new Text($left)] : [],
            $right !== '' ? [new Text($right)] : [],
            $short !== null && $short !== '' ? [new Text($short)] : null,
            $indent
        );
    }

    private static function parseSpace(array $params): Command
    {
        if (empty($params)) {
            return new Space(1);
        }
        $count = $params['count'] ?? $params['c'] ?? 1;
        return new Space((int)$count);
    }

    private static function parseCut(array $params): ?Command
    {
        $partial = isset($params['partial']);
        return new Cut(!isset($params['nofeed']), $partial);
    }

    private static function parseFeed(array $params): ?Command
    {
        if (isset($params['length'])) {
            $mm = (float)str_replace('mm', '', $params['length']);
            $lines = max(1, (int)round($mm / 4));
            return new Feed($lines);
        }
        return new Feed(1);
    }

    private static function parseLogo(array $params): ?Command
    {
        $key = isset($params['key']) ? (int)$params['key'] : 1;
        $scale = isset($params['s']) ? (int)$params['s'] : 1;
        return new Logo($key, $scale);
    }

    private static function parseImage(array $params): ImageUrl
    {
        $url = $params['url'] ?? null;
        if (!is_string($url)) {
            throw new \InvalidArgumentException('An [image] tag needs a url.');
        }

        $width = $params['width'] ?? $params['w'] ?? null;
        $minWidth = $params['min-width'] ?? null;

        return new ImageUrl(
            $url,
            $width === null ? null : ImageWidth::fromString((string) $width),
            $minWidth === null ? null : ImageWidth::fromString((string) $minWidth),
        );
    }

    private static function parseBarcode(array $params): ?Command
    {
        if (!isset($params['type']) || !isset($params['data'])) {
            return null;
        }

        $type = strtolower($params['type']);
        $data = $params['data'];

        if ($type === 'qr') {
            $size = isset($params['cell']) ? (int)$params['cell'] : 5;
            $ec = isset($params['level']) ?
                self::parseQRErrorCorrection($params['level']) :
                QRCodeErrorCorrection::MEDIUM;
            return new QRCode($data, $size, $ec);
        }

        if ($type === 'pdf417') {
            return new Pdf417($data);
        }

        $barcodeType = self::parseBarcodeType($type);
        if ($barcodeType === null) {
            return null;
        }

        $width = isset($params['module']) ? (int)$params['module'] : 1;
        $height = isset($params['height']) ? (int)str_replace('mm', '', $params['height']) * 8 : 80;
        $hri = isset($params['hri']);

        return new Barcode($data, $barcodeType, $width, $height, $hri);
    }

    private static function parseBarcodeType(string $type): ?BarcodeType
    {
        return match(strtoupper($type)) {
            'CODE39' => BarcodeType::CODE39,
            'CODE93' => BarcodeType::CODE93,
            'CODE128' => BarcodeType::CODE128,
            'EAN13' => BarcodeType::EAN13,
            'EAN8' => BarcodeType::EAN8,
            'UPCA' => BarcodeType::UPC_A,
            'UPCE' => BarcodeType::UPC_E,
            'ITF' => BarcodeType::ITF,
            default => null,
        };
    }

    private static function parseQRErrorCorrection(string $level): QRCodeErrorCorrection
    {
        return match(strtoupper($level)) {
            'L' => QRCodeErrorCorrection::LOW,
            'M' => QRCodeErrorCorrection::MEDIUM,
            'Q' => QRCodeErrorCorrection::QUARTILE,
            'H' => QRCodeErrorCorrection::HIGH,
            default => QRCodeErrorCorrection::MEDIUM,
        };
    }

    private static function tokenizeLine(string $line): array
    {
        $tokens = [];
        $length = strlen($line);
        $buffer = '';

        for ($i = 0; $i < $length; $i++) {
            $char = $line[$i];

            if ($char === '\\' && $i + 1 < $length) {
                $next = $line[$i + 1];
                if ($next === '[' || $next === ']' || $next === '\\') {
                    $buffer .= '\\' . $next; // Keep the escape sequence for unescapeText
                    $i++;
                    continue;
                }
            }

            if ($char === '[') {
                if ($buffer !== '') {
                    $tokens[] = ['type' => 'text', 'content' => $buffer];
                    $buffer = '';
                }

                $tagStart = $i + 1;
                $i++;
                $i += self::tagLength(substr($line, $tagStart));

                if ($i >= $length) {
                    $buffer .= '[' . substr($line, $tagStart);
                    break;
                }

                $tagContent = substr($line, $tagStart, $i - $tagStart);
                $tokens[] = ['type' => 'tag', 'content' => $tagContent];
                continue;
            }

            $buffer .= $char;
        }

        if ($buffer !== '') {
            $tokens[] = ['type' => 'text', 'content' => $buffer];
        }

        return $tokens;
    }

    private static function normalizeTag(string $tag): string
    {
        $aliases = [
            'barcode' => ['bc'],
            'column' => ['col', '2col', 'two-column'],
            'magnify' => ['mag'],
            'space' => ['sp'],
        ];

        $tag = strtolower($tag);

        foreach ($aliases as $canonical => $alts) {
            if (in_array($tag, $alts, true)) {
                return $canonical;
            }
        }

        return $tag;
    }

    private static function parseTagParts(string $tagContent): array
    {
        $tagContent = trim($tagContent);
        $colonPos = strpos($tagContent, ':');

        if ($colonPos === false) {
            return ['name' => $tagContent, 'params' => []];
        }

        $name = trim(substr($tagContent, 0, $colonPos));
        $paramsString = trim(substr($tagContent, $colonPos + 1));

        $params = [];
        preg_match_all('/(?:' . self::PARAMETER . ')/i', $paramsString, $matches);

        foreach ($matches[0] as $pair) {
            $pair = trim($pair);
            if (empty($pair)) continue;

            $spacePos = strpos($pair, ' ');
            if ($spacePos === false) {
                $params[$pair] = true;
            } else {
                $key = trim(substr($pair, 0, $spacePos));
                $value = trim(substr($pair, $spacePos + 1));
                $params[$key] = self::unescapeValue($value);
            }
        }

        return ['name' => $name, 'params' => $params];
    }

    /** Length of the tag up to its ], which can also be part of a quoted or escaped value */
    private static function tagLength(string $tag): int
    {
        preg_match('/^(?:[^:;\]\\\\]*:)?(?:' . self::PARAMETER . '|;)*/i', $tag, $matches);

        return strlen($matches[0]);
    }

    private static function unescapeValue(string $value): string
    {
        if (preg_match('/^' . self::QUOTED_VALUE . '$/', $value)) {
            $value = substr($value, 1, -1);
        }

        return preg_replace('/\\\\([\\\\\[\]"])/', '$1', $value);
    }

    private static function unescapeText(string $text): string
    {
        return preg_replace('/\\\\([\\\\\[\]])/', '$1', $text);
    }
}