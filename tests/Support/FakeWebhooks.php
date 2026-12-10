<?php

declare(strict_types=1);

namespace Estafette\Tests\Support;

use Estafette\Events\WebhookClient;
use Estafette\Events\WebhookException;

/**
 * Webhook receiver for tests: records each request, answers the
 * verification challenge, and returns the scripted statuses.
 */
final class FakeWebhooks implements WebhookClient
{
    /** @var list<array{url: string, headers: array<string, string>, body: string}> */
    public array $requests = [];
    /** @var list<int|string> statuses (or a WebhookException reason) for the next event deliveries */
    public array $script = [];
    public bool $echoChallenge = true;

    public function post(string $url, array $headers, string $body): array
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers, 'body' => $body];
        $decoded = json_decode($body, true);
        if (($decoded['type'] ?? null) === 'verification') {
            return ['status' => 200, 'body' => (string) json_encode(['challenge' => $this->echoChallenge ? $decoded['challenge'] : 'wrong'])];
        }
        $next = array_shift($this->script) ?? 200;
        if (is_string($next)) {
            throw new WebhookException($next, 'scripted failure');
        }

        return ['status' => $next, 'body' => ''];
    }

    /** @return list<array<string, mixed>> the event bodies received */
    public function events(): array
    {
        $out = [];
        foreach ($this->requests as $request) {
            $decoded = json_decode($request['body'], true);
            if (!isset($decoded['type'])) {
                $out[] = $decoded;
            }
        }

        return $out;
    }
}
