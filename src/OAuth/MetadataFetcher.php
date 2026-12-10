<?php

declare(strict_types=1);

namespace Estafette\OAuth;

/** Fetches a client's metadata document (CIMD) from its HTTPS URL. */
interface MetadataFetcher
{
    /**
     * @return array{body: string, max_age: ?int}
     * @throws OAuthError when the document cannot be fetched safely
     */
    public function fetch(string $url): array;
}
