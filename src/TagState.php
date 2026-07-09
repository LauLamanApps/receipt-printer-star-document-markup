<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\StarDocumentMarkup;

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

/**
 * State tracker for processing Star Document Markup tags
 *
 * Maintains a stack of open formatting tags and manages their nesting,
 * ensuring proper closure and content assignment.
 */
final class TagState
{
    private array $stack = [];
    private array $output = [];

    public function openTag(string $tagName, array $params = []): void
    {
        $this->stack[] = [
            'tag' => $tagName,
            'params' => $params,
            'content' => []
        ];
    }

    public function closeTag(string $tagName): void
    {
        // Find the matching open tag
        for ($i = count($this->stack) - 1; $i >= 0; $i--) {
            if ($this->stack[$i]['tag'] === $tagName) {
                $item = array_splice($this->stack, $i, 1)[0];
                $command = self::createCommand($item['tag'], $item['params'], $item['content']);

                if ($command !== null) {
                    $this->addContent($command);
                }
                return;
            }
        }
    }

    public function closePlain(): void
    {
        // Close all open formatting tags
        while (!empty($this->stack)) {
            $item = array_pop($this->stack);
            $command = self::createCommand($item['tag'], $item['params'], $item['content']);

            if ($command !== null) {
                $this->addContent($command);
            }
        }
    }

    public function addContent(Command $command): void
    {
        if (!empty($this->stack)) {
            // Add to innermost open tag
            $this->stack[count($this->stack) - 1]['content'][] = $command;
        } else {
            // Add to output
            $this->output[] = $command;
        }
    }

    public function flush(): array
    {
        // Close any remaining open tags
        while (!empty($this->stack)) {
            $item = array_pop($this->stack);
            $command = self::createCommand($item['tag'], $item['params'], $item['content']);

            if ($command !== null) {
                $this->output[] = $command;
            }
        }

        return $this->output;
    }

    private static function createCommand(string $tagName, array $params, array $content): ?Command
    {
        return match($tagName) {
            'bold' => new Bold(...$content),
            'font' => new Font($params['fontType'] ?? FontType::B, ...$content),
            'invert' => new Invert(...$content),
            'negative' => new Negative(...$content),
            'underline' => new Underline(...$content),
            'upperline' => new Upperline(...$content),
            'magnify' => new Magnify(
                $params['width'] ?? 1,
                $params['height'] ?? null,
                ...$content
            ),
            'align' => new Align($params['alignment'] ?? Alignment::LEFT, ...$content),
            default => null,
        };
    }
}
