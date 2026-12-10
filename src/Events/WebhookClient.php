<?php

declare(strict_types=1);

namespace Estafette\Events;

/** Sends one webhook request. */
interface WebhookClient
{
    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string}
     * @throws WebhookException when the endpoint cannot be reached
     */
    public function post(string $url, array $headers, string $body): array;
}
