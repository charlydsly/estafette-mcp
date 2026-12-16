<?php

declare(strict_types=1);

namespace Estafette\Events;

/** Offline comparison with independently recorded IMAP deposits and consumer receipts. */
final class Validation
{
    /** @param resource $input */
    public static function report($input, int $now): array
    {
        $start = $end = null;
        $latest = 0;
        $consumers = $deposits = $removed = $events = $acks = $resumes = [];
        for ($line = 1; ($raw = fgets($input, 8193)) !== false; ++$line) {
            $row = json_decode($raw, true, 8);
            $type = $row['type'] ?? null;
            $at = $row['at'] ?? null;
            $id = $row['id'] ?? '';
            $error = "Invalid validation record at line $line.";
            if (!is_int($at) || $at < 1 || $at > $now || $line > 100000 || strlen($raw) >= 8192) {
                throw new \RuntimeException($error);
            }
            if ($line === 1 && $type === 'start') {
                $start = $at;
                $consumers = $row['consumers'] ?? null;
                if (!is_array($consumers) || !array_is_list($consumers) || !$consumers || count($consumers) > 10) {
                    throw new \RuntimeException($error);
                }
                foreach ($consumers as $name) {
                    if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $name) || isset($acks[$name])) {
                        throw new \RuntimeException($error);
                    }
                    $acks[$name] = [];
                }
                continue;
            }
            if ($start === null || $end !== null) {
                throw new \RuntimeException($error);
            }
            if ($type === 'event' && $at < $start) {
                continue; // An export can include older, unrelated events.
            }
            if ($at < $start) {
                throw new \RuntimeException($error);
            }
            $latest = max($latest, $at);
            if ($type === 'end' && $at >= $latest) {
                $end = $at;
                continue;
            }
            if ($type === 'resume' && count($resumes) < 100) {
                $resumes[] = $at;
                continue;
            }
            if (!is_string($id) || !preg_match('/^mail_[0-9a-f]{32}$/D', $id)) {
                throw new \RuntimeException($error);
            }
            if ($type === 'deposit' && !isset($deposits[$id])) {
                $deposits[$id] = $at;
            } elseif ($type === 'removed' && !isset($removed[$id])) {
                $removed[$id] = $at;
            } elseif ($type === 'event' && is_int($row['seq'] ?? null) && $row['seq'] > 0) {
                $seq = $row['seq'];
                if (isset($events[$id][$seq]) && $events[$id][$seq] !== $at) {
                    throw new \RuntimeException($error);
                }
                $events[$id][$seq] = $at;
            } elseif ($type === 'ack' && is_string($row['consumer'] ?? null) && isset($acks[$row['consumer']])) {
                $acks[$row['consumer']][$id][] = $at;
            } else {
                throw new \RuntimeException($error);
            }
        }
        if (!feof($input) || !$end || !$deposits || array_diff_key($removed, $deposits)) {
            throw new \RuntimeException('Expected a complete log with start, deposits and end.');
        }

        $expected = $days = [];
        foreach ($deposits as $id => $at) {
            if (isset($removed[$id])) {
                if ($removed[$id] < $at || isset($events[$id])) {
                    throw new \RuntimeException('Inconsistent removal record.');
                }
                continue;
            }
            $days[intdiv($at - $start, 86400)] = true;
            $expected[$id] = $at;
        }
        $covered = $end - $start >= 7 * 86400 && !array_diff(range(0, 6), array_keys($days));
        sort($resumes);
        $observed = self::measure($expected, $events, $resumes);
        $ok = $covered && !$observed['missing'] && !$observed['duplicates'];
        $results = [];
        foreach ($acks as $consumer => $receipts) {
            foreach ($receipts as $id => $times) {
                if (!isset($events[$id], $expected[$id]) || min($times) < min($events[$id])) {
                    throw new \RuntimeException('Receipt without a matching earlier control event.');
                }
            }
            $result = self::measure($expected, $receipts, $resumes);
            $results[$consumer] = $result;
            $ok = $ok && !$result['missing'] && !$result['duplicates'];
        }

        return [
            'ok' => $ok, 'seven_days_covered' => $covered, 'duration_seconds' => $end - $start,
            'deposits' => count($deposits), 'removed_before_observation' => count($removed),
            'events' => $observed, 'consumers' => $results,
        ];
    }

    private static function measure(array $expected, array $records, array $resumes): array
    {
        $delays = $recovery = [];
        $duplicates = 0;
        foreach ($expected as $id => $at) {
            if (!isset($records[$id])) {
                continue;
            }
            $first = min($records[$id]);
            if ($first < $at) {
                throw new \RuntimeException('Observation precedes deposit. Check clocks.');
            }
            $delays[] = $first - $at;
            $duplicates += count($records[$id]) - 1;
            foreach ($resumes as $resume) {
                if ($resume > $first) {
                    break;
                }
                if ($resume >= $at) {
                    $recovery[] = $first - $resume;
                    break;
                }
            }
        }
        sort($delays);
        $n = count($delays);

        return [
            'unique' => $n, 'missing' => count($expected) - $n, 'duplicates' => $duplicates,
            'median_seconds' => $n ? ($delays[intdiv($n - 1, 2)] + $delays[intdiv($n, 2)]) / 2 : null,
            'p95_seconds' => $n ? $delays[(int) ceil(0.95 * $n) - 1] : null,
            'caught_up' => count($recovery), 'max_catch_up_seconds' => $recovery ? max($recovery) : null,
        ];
    }
}
