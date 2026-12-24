<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * Plain PHP stream socket: works on shared hosting without the `imap` extension.
 */
final class SocketTransport implements Transport
{
    /** @var resource|null */
    private $stream;

    /**
     * @param string $encryption "ssl" (implicit TLS, port 993), "starttls" (port 143) or "none"
     */
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $encryption = 'ssl',
        private readonly bool $verifyPeer = true,
        private readonly int $timeout = 30,
    ) {
        $scheme = $encryption === 'ssl' ? 'ssl' : 'tcp';
        $context = stream_context_create(['ssl' => $this->sslOptions()]);
        $errno = 0;
        $errstr = '';
        $stream = @stream_socket_client(
            sprintf('%s://%s:%d', $scheme, $host, $port),
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context,
        );
        if ($stream === false) {
            throw new ConnectionException(sprintf(
                'Cannot connect to %s:%d (%s). Check the host name, the port and that outgoing connections are allowed.',
                $host,
                $port,
                $errstr !== '' ? $errstr : 'error ' . $errno,
            ));
        }
        stream_set_timeout($stream, $timeout);
        $this->stream = $stream;
    }

    public function readLine(): string
    {
        // fgets allocates its whole length up front, even for short replies.
        $line = '';
        while (strlen($line) < 8_388_608) {
            $chunk = fgets($this->stream(), min(16_384, 8_388_608 - strlen($line)) + 1);
            if ($chunk === false || $chunk === '') {
                $this->failRead();
            }
            $line .= $chunk;
            if (str_ends_with($chunk, "\n")) {
                return $line;
            }
            if (stream_get_meta_data($this->stream())['timed_out'] ?? false) {
                $this->failRead();
            }
        }
        $this->close();
        throw new ConnectionException('Oversized IMAP response line.');
    }

    public function readBytes(int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($this->stream(), min(65536, $length - strlen($data)));
            if ($chunk === false || ($chunk === '' && feof($this->stream()))) {
                $this->failRead();
            }
            if ($chunk === '' && stream_get_meta_data($this->stream())['timed_out']) {
                $this->failRead();
            }
            $data .= $chunk;
        }

        return $data;
    }

    public function write(string $data): void
    {
        $written = 0;
        $length = strlen($data);
        while ($written < $length) {
            $result = fwrite($this->stream(), substr($data, $written));
            if ($result === false || $result === 0) {
                throw new ConnectionException('The connection to the IMAP server was lost while sending a command.');
            }
            $written += $result;
        }
    }

    public function enableTls(): void
    {
        foreach ($this->sslOptions() as $key => $value) {
            stream_context_set_option($this->stream(), 'ssl', $key, $value);
        }
        $ok = @stream_socket_enable_crypto(
            $this->stream(),
            true,
            STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        );
        if ($ok !== true) {
            throw new ImapException('STARTTLS failed: the server certificate could not be verified or TLS is not supported.');
        }
    }

    public function waitReadable(float $seconds): bool
    {
        $stream = $this->stream();
        // Data already decrypted and buffered by PHP is invisible to select().
        if ((stream_get_meta_data($stream)['unread_bytes'] ?? 0) > 0) {
            return true;
        }
        $read = [$stream];
        $write = $except = null;
        $sec = (int) floor($seconds);
        $ready = @stream_select($read, $write, $except, $sec, (int) (($seconds - $sec) * 1_000_000));

        return $ready !== false && $ready > 0;
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
        $this->stream = null;
    }

    public function __destruct()
    {
        $this->close();
    }

    /** @return array<string, mixed> */
    private function sslOptions(): array
    {
        return [
            'peer_name' => $this->host,
            'verify_peer' => $this->verifyPeer,
            'verify_peer_name' => $this->verifyPeer,
            'allow_self_signed' => !$this->verifyPeer,
            'SNI_enabled' => true,
        ];
    }

    /** @return resource */
    private function stream()
    {
        if (!is_resource($this->stream)) {
            throw new ConnectionException('The IMAP connection is closed.');
        }

        return $this->stream;
    }

    private function failRead(): never
    {
        $timedOut = is_resource($this->stream) && stream_get_meta_data($this->stream)['timed_out'];
        throw new ConnectionException($timedOut
            ? 'The IMAP server did not answer in time.'
            : 'The connection to the IMAP server was closed.');
    }
}
