<?php

declare(strict_types=1);

namespace Estafette\OAuth;

/**
 * The password the mailbox owner types on the consent page to let an agent
 * in. It is not the mailbox password: it is chosen with
 * "php bin/estafette password" and only its hash is kept.
 */
final class OwnerPassword
{
    public const MIN_LENGTH = 12;

    public function __construct(private readonly string $path)
    {
    }

    public function isSet(): bool
    {
        return is_file($this->path) && trim((string) file_get_contents($this->path)) !== '';
    }

    public function verify(string $password): bool
    {
        if (!$this->isSet()) {
            return false;
        }

        return password_verify($password, trim((string) file_get_contents($this->path)));
    }

    public function set(string $password): void
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            throw new \InvalidArgumentException(sprintf('The password must be at least %d characters long.', self::MIN_LENGTH));
        }
        $dir = dirname($this->path);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!\Estafette\PrivateFile::replace($this->path, $hash . "\n")) {
            throw new \RuntimeException('Unable to store the Estafette password.');
        }
    }
}
