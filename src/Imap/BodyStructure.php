<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * Lists attachments from a parsed BODYSTRUCTURE, without downloading them.
 *
 * Each attachment carries its IMAP part number ("2", "1.3"…), which
 * get_attachment uses to fetch only that part.
 */
final class BodyStructure
{
    /** Prefer plain text, never descend into attached messages or named documents. */
    public static function readable(array $part, string $path = ''): ?array
    {
        if (is_array($part[0] ?? null)) {
            $n = 0;
            while (is_array($part[$n] ?? null)) {
                ++$n;
            }
            if (strtolower((string) ($part[$n + 2][0] ?? '')) === 'attachment') {
                return null;
            }
            $html = null;
            for ($i = 0; $i < $n; ++$i) {
                $child = self::readable($part[$i], ($path === '' ? '' : "$path.") . ($i + 1));
                if (($child['type'] ?? '') === 'plain') {
                    return $child;
                }
                $html ??= $child;
            }

            return $html;
        }
        $type = strtolower((string) ($part[1] ?? ''));
        if (strtolower((string) ($part[0] ?? '')) !== 'text' || !in_array($type, ['plain', 'html'], true)
            || strtolower((string) ($part[9][0] ?? '')) === 'attachment'
            || isset(self::pairs($part[2] ?? null)['name']) || isset(self::pairs($part[9][1] ?? null)['filename'])) {
            return null;
        }

        return ['part' => $path ?: '1', 'type' => $type, 'size' => (int) ($part[6] ?? 0)];
    }

    /**
     * @param list<mixed> $structure the BODYSTRUCTURE value from FETCH
     * @return list<array{part: string, filename: string, content_type: string, size: int, inline: bool}>
     */
    public static function attachments(array $structure): array
    {
        return array_map(
            static fn (array $a): array => array_diff_key($a, ['encoding' => true, 'charset' => true, 'encoded_size' => true]),
            self::details($structure),
        );
    }

    /**
     * One attachment by part number, with what is needed to decode it.
     *
     * @param list<mixed> $structure
     * @return array{part: string, filename: string, content_type: string, size: int, inline: bool, encoding: string, charset: ?string, encoded_size: int}|null
     */
    public static function find(array $structure, string $part): ?array
    {
        foreach (self::details($structure) as $attachment) {
            if ($attachment['part'] === $part) {
                return $attachment;
            }
        }

        return null;
    }

    /**
     * @param list<mixed> $structure
     * @return list<array{part: string, filename: string, content_type: string, size: int, inline: bool, encoding: string, charset: ?string, encoded_size: int}>
     */
    private static function details(array $structure): array
    {
        $out = [];
        self::walk($structure, '', $out);

        return $out;
    }

    /**
     * @param list<mixed> $part
     * @param list<array<string, mixed>> $out
     */
    private static function walk(array $part, string $path, array &$out): void
    {
        if ($part === []) {
            return;
        }
        if (is_array($part[0])) {
            // Multipart: child parts first, then the subtype and extensions.
            $n = 0;
            foreach ($part as $child) {
                if (!is_array($child)) {
                    break; // the subtype: what follows are extensions, not parts
                }
                $n++;
                self::walk($child, $path === '' ? (string) $n : $path . '.' . $n, $out);
            }

            return;
        }
        $type = strtolower((string) ($part[0] ?? ''));
        $subtype = strtolower((string) ($part[1] ?? ''));
        $params = self::pairs($part[2] ?? null);
        $encoding = strtolower((string) ($part[5] ?? ''));
        $size = (int) ($part[6] ?? 0);
        $dispositionIndex = match (true) {
            $type === 'text' => 9,
            $type === 'message' && $subtype === 'rfc822' => 11,
            default => 8,
        };
        $disposition = is_array($part[$dispositionIndex] ?? null) ? $part[$dispositionIndex] : [];
        $dispositionType = strtolower((string) ($disposition[0] ?? ''));
        $dispositionParams = self::pairs($disposition[1] ?? null);

        $filename = $dispositionParams['filename'] ?? $params['name'] ?? null;
        $isAttachment = $dispositionType === 'attachment'
            || ($filename !== null && $type !== 'text')
            || ($type !== 'text' && $type !== 'multipart' && $dispositionType !== 'inline' && !($type === 'message' && $subtype === 'delivery-status'));
        if (!$isAttachment) {
            return;
        }

        $out[] = [
            'part' => $path === '' ? '1' : $path,
            'filename' => $filename !== null ? self::decode($filename) : 'attachment-' . (count($out) + 1),
            'content_type' => $type . '/' . $subtype,
            'size' => $encoding === 'base64' ? intdiv($size * 3, 4) : $size,
            'inline' => $dispositionType === 'inline',
            'encoding' => $encoding,
            'charset' => $params['charset'] ?? null,
            'encoded_size' => $size,
        ];
    }

    /** @return array<string, string> lower-cased keys */
    private static function pairs(mixed $list): array
    {
        if (!is_array($list)) {
            return [];
        }
        $out = [];
        $continuations = [];
        for ($i = 0; $i + 1 < count($list); $i += 2) {
            $key = strtolower((string) $list[$i]);
            $value = (string) $list[$i + 1];
            // RFC 2231: filename*=utf-8''caf%C3%A9.pdf, or split as filename*0*, filename*1*…
            if (preg_match('/^([a-z0-9_-]+)\*(\d+)?\*?$/', $key, $m)) {
                $continuations[$m[1]][(int) ($m[2] ?? 0)] = $value;
                continue;
            }
            $out[$key] = $value;
        }
        foreach ($continuations as $key => $parts) {
            ksort($parts);
            $joined = implode('', $parts);
            if (preg_match("/^([A-Za-z0-9_-]+)'[^']*'(.*)$/s", $joined, $m)) {
                $decoded = rawurldecode($m[2]);
                $converted = @mb_convert_encoding($decoded, 'UTF-8', $m[1]);
                $joined = is_string($converted) ? $converted : $decoded;
            }
            $out[$key] = $joined;
        }

        return $out;
    }

    private static function decode(string $value): string
    {
        if (str_contains($value, '=?')) {
            $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if (is_string($decoded) && $decoded !== '') {
                return $decoded;
            }
        }

        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
    }
}
