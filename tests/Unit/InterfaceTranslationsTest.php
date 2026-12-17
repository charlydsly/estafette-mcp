<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class InterfaceTranslationsTest extends TestCase
{
    public function testFrenchAndEnglishHaveMatchingKeysAndPlaceholders(): void
    {
        $path = dirname(__DIR__, 2) . '/resources/lang/';
        self::assertSame(
            $this->placeholders(require $path . 'en.php'),
            $this->placeholders(require $path . 'fr.php'),
        );
    }

    private function placeholders(array $messages): array
    {
        ksort($messages);
        foreach ($messages as $key => $value) {
            if (is_array($value)) {
                $messages[$key] = $this->placeholders($value);
                continue;
            }
            preg_match_all('/\{\w+\}|%[sd]/', $value, $matches);
            sort($matches[0]);
            $messages[$key] = $matches[0];
        }
        return $messages;
    }
}
