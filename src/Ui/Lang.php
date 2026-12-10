<?php

declare(strict_types=1);

namespace Estafette\Ui;

use Estafette\Http\Request;

/**
 * The words of the pages, one file per language in resources/lang/.
 *
 * Adding a language means copying en.php to <code>.php and translating
 * it: it then appears in the language menu. A sentence missing from a
 * translation is shown in English.
 */
final class Lang
{
    public const FALLBACK = 'en';
    public const COOKIE = 'estafette_lang';

    /** @var array<string, array<string, mixed>> */
    private static array $loaded = [];

    public function __construct(public readonly string $code, public readonly bool $picked = false)
    {
    }

    /**
     * The language asked in the address (?lang=), then the one chosen
     * before (cookie), then the browser's, then $default.
     */
    public static function detect(Request $request, string $default = self::FALLBACK): self
    {
        $available = self::available();
        foreach ([$request->query['lang'] ?? null, $request->header('cookie') !== null ? self::cookie((string) $request->header('cookie')) : null] as $asked) {
            if (is_string($asked) && isset($available[strtolower($asked)])) {
                return new self(strtolower($asked), $asked === ($request->query['lang'] ?? null));
            }
        }
        $best = null;
        $bestWeight = -1.0;
        foreach (explode(',', (string) $request->header('accept-language')) as $i => $part) {
            $pieces = explode(';', trim($part));
            $code = strtolower(substr(trim($pieces[0]), 0, 2));
            $weight = 1.0 - $i / 100;
            if (isset($pieces[1]) && preg_match('/q=([0-9.]+)/', $pieces[1], $m)) {
                $weight = (float) $m[1] - $i / 100;
            }
            if (isset($available[$code]) && $weight > $bestWeight) {
                $best = $code;
                $bestWeight = $weight;
            }
        }

        return new self($best ?? (isset($available[$default]) ? $default : self::FALLBACK));
    }

    /** @return array<string, string> code => name of the language in itself */
    public static function available(): array
    {
        $languages = [];
        foreach (glob(self::dir() . '/*.php') ?: [] as $file) {
            $code = basename($file, '.php');
            if (preg_match('/^[a-z]{2}$/', $code) === 1) {
                $languages[$code] = (string) (self::words($code)['_name'] ?? $code);
            }
        }
        ksort($languages);

        return $languages;
    }

    /**
     * A sentence, with {name} placeholders filled in.
     *
     * @param array<string, string|int> $params
     */
    public function t(string $key, array $params = []): string
    {
        $value = self::words($this->code)[$key] ?? self::words(self::FALLBACK)[$key] ?? $key;
        $value = is_string($value) ? $value : $key;
        foreach ($params as $name => $param) {
            $value = str_replace('{' . $name . '}', (string) $param, $value);
        }

        return $value;
    }

    /** A list of sentences (steps). @return list<string> */
    public function list(string $key): array
    {
        $value = self::words($this->code)[$key] ?? self::words(self::FALLBACK)[$key] ?? [];

        return is_array($value) ? array_values(array_map('strval', $value)) : [];
    }

    /** Header asking the browser to remember the language picked in the menu. */
    public static function cookieHeader(string $code): string
    {
        return self::COOKIE . '=' . $code . '; Path=/; Max-Age=31536000; SameSite=Lax; Secure';
    }

    private static function cookie(string $header): ?string
    {
        foreach (explode(';', $header) as $pair) {
            [$name, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($name === self::COOKIE) {
                return $value;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private static function words(string $code): array
    {
        if (!isset(self::$loaded[$code])) {
            $file = self::dir() . '/' . $code . '.php';
            $words = preg_match('/^[a-z]{2}$/', $code) === 1 && is_file($file) ? require $file : [];
            self::$loaded[$code] = is_array($words) ? $words : [];
        }

        return self::$loaded[$code];
    }

    private static function dir(): string
    {
        return dirname(__DIR__, 2) . '/resources/lang';
    }
}
