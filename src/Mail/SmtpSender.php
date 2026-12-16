<?php

declare(strict_types=1);

namespace Estafette\Mail;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

/**
 * Sends through the mailbox's own SMTP server (Symfony Mailer).
 */
final class SmtpSender
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $encryption,
        private readonly string $username,
        private readonly string $password,
        private readonly bool $verifyPeer = true,
        private readonly int $timeout = 30,
    ) {
    }

    /**
     * Connects and authenticates without sending anything.
     *
     * @throws SendException
     */
    public function test(): void
    {
        $transport = $this->transport();
        try {
            $transport->start();
        } catch (TransportExceptionInterface $e) {
            throw new SendException('SMTP connection failed: ' . $this->clean($e->getMessage()), 0, $e);
        } finally {
            try {
                $transport->stop();
            } catch (\Throwable) {
            }
        }
    }

    /**
     * @throws SendException with a message safe to show (never the password)
     */
    public function send(Email $email): void
    {
        $transport = $this->transport();
        try {
            $transport->send($email);
        } catch (TransportExceptionInterface $e) {
            if (!SendException::refused($e)) {
                throw new SendException('SMTP outcome unknown. Check delivery before retrying.', 0, $e);
            }
            throw new SendException('The SMTP server refused the message: ' . $this->clean($e->getMessage()), 0, $e);
        } finally {
            try {
                $transport->stop();
            } catch (\Throwable) {
            }
        }
    }

    private function clean(string $message): string
    {
        $message = str_replace([$this->password, base64_encode($this->password)], '***', $message);

        return mb_strimwidth($message, 0, 300, '…');
    }

    private function transport(): EsmtpTransport
    {
        $transport = new EsmtpTransport($this->host, $this->port, $this->encryption === 'ssl');
        if ($this->encryption === 'none') {
            $transport->setAutoTls(false);
        } elseif ($this->encryption === 'starttls') {
            $transport->setRequireTls(true);
        }
        $transport->setUsername($this->username);
        $transport->setPassword($this->password);
        $stream = $transport->getStream();
        $stream->setTimeout($this->timeout);
        if (method_exists($stream, 'setStreamOptions')) {
            $stream->setStreamOptions(['ssl' => [
                'verify_peer' => $this->verifyPeer,
                'verify_peer_name' => $this->verifyPeer,
                'allow_self_signed' => !$this->verifyPeer,
            ]]);
        }

        return $transport;
    }
}
