<?php

declare(strict_types=1);

namespace Estafette;

/**
 * Reads the installation settings from config.php (never versioned).
 *
 * The mailbox password can also come from the ESTAFETTE_IMAP_PASSWORD
 * environment variable, so it never has to be written in a file.
 */
final class Config
{
    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function defaultPath(): string
    {
        $env = getenv('ESTAFETTE_CONFIG');

        return is_string($env) && $env !== '' ? $env : dirname(__DIR__) . '/config.php';
    }

    public static function load(?string $path = null): self
    {
        $path ??= self::defaultPath();
        if (!is_file($path)) {
            throw new \RuntimeException(sprintf('No configuration found at %s. Run "php bin/estafette init" first.', $path));
        }
        $values = require $path;
        if (!is_array($values)) {
            throw new \RuntimeException(sprintf('%s must return an array.', $path));
        }

        return new self($values);
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /** Every setting, as written in config.php (to rewrite it). @return array<string, mixed> */
    public function all(): array
    {
        return $this->values;
    }

    public function get(string $path, mixed $default = null): mixed
    {
        $value = $this->values;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return $default;
            }
            $value = $value[$key];
        }

        return $value;
    }

    public function imapHost(): string
    {
        return $this->required('imap.host');
    }

    public function imapPort(): int
    {
        return (int) $this->get('imap.port', 993);
    }

    public function imapEncryption(): string
    {
        $value = strtolower((string) $this->get('imap.encryption', 'ssl'));
        if (!in_array($value, ['ssl', 'starttls', 'none'], true)) {
            throw new \RuntimeException('imap.encryption must be "ssl", "starttls" or "none".');
        }

        return $value;
    }

    public function imapUsername(): string
    {
        return (string) ($this->get('imap.username') ?? $this->required('account.email'));
    }

    public function imapPassword(): string
    {
        $env = getenv('ESTAFETTE_IMAP_PASSWORD');
        if (is_string($env) && $env !== '') {
            return $env;
        }

        return $this->required('imap.password');
    }

    public function verifyPeer(): bool
    {
        return (bool) $this->get('imap.verify_peer', true);
    }

    public function timeout(): int
    {
        return (int) $this->get('imap.timeout', 30);
    }

    public function smtpHost(): string
    {
        $host = $this->get('smtp.host');

        return is_string($host) && $host !== '' ? $host : $this->imapHost();
    }

    public function smtpPort(): int
    {
        return (int) $this->get('smtp.port', $this->smtpEncryption() === 'starttls' ? 587 : 465);
    }

    public function smtpEncryption(): string
    {
        $value = strtolower((string) $this->get('smtp.encryption', 'ssl'));
        if (!in_array($value, ['ssl', 'starttls', 'none'], true)) {
            throw new \RuntimeException('smtp.encryption must be "ssl", "starttls" or "none".');
        }

        return $value;
    }

    public function smtpUsername(): string
    {
        $value = $this->get('smtp.username');

        return is_string($value) && $value !== '' ? $value : $this->imapUsername();
    }

    public function smtpPassword(): string
    {
        $env = getenv('ESTAFETTE_SMTP_PASSWORD');
        if (is_string($env) && $env !== '') {
            return $env;
        }
        $value = $this->get('smtp.password');

        return is_string($value) && $value !== '' ? $value : $this->imapPassword();
    }

    public function email(): string
    {
        $email = $this->get('account.email');

        return is_string($email) && $email !== '' ? $email : $this->imapUsername();
    }

    public function name(): ?string
    {
        $name = $this->get('account.name');

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    private function required(string $path): string
    {
        $value = $this->get($path);
        if (!is_string($value) || $value === '') {
            throw new \RuntimeException(sprintf('Missing setting "%s" in the configuration.', $path));
        }

        return $value;
    }
}
