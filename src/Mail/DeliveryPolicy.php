<?php

declare(strict_types=1);

namespace Estafette\Mail;

use Estafette\Config;
use Estafette\OAuth\Store;
use Symfony\Component\Mime\Email;

final class DeliveryPolicy
{
    /** @param \Closure(): Store $store */
    public function __construct(
        private readonly Config $config,
        private readonly ?string $family,
        private readonly \Closure $store,
    ) {
    }

    public function needsApproval(): bool
    {
        return $this->config->get('delivery.require_approval', false) !== false;
    }

    public function blocksDirectForward(): bool
    {
        return $this->config->get('delivery.allow_forward', true) !== true;
    }

    public function limitsRecipients(): bool
    {
        return $this->config->get('delivery.allowed_recipients', []) !== [];
    }

    public function draftOnly(Outgoing $message, string $tool): bool
    {
        if ($tool === 'forward_message' && $this->blocksDirectForward()) {
            return true;
        }
        $allowed = $this->config->get('delivery.allowed_recipients', []);
        if ($allowed === []) {
            return false;
        }
        if (!is_array($allowed)) {
            return true;
        }
        $rules = array_map('strtolower', array_filter($allowed, 'is_string'));
        foreach ($message->allRecipients() as $address) {
            $address = strtolower($address);
            if (!in_array($address, $rules, true) && !in_array(strrchr($address, '@'), $rules, true)) {
                return true;
            }
        }

        return false;
    }

    /** Date, Message-ID and MIME boundaries are generated for each attempt. */
    public function approval(Outgoing $message, Email $email, string $tool, ?string $key): string
    {
        if (!$this->needsApproval()) {
            return 'granted';
        }
        if (!extension_loaded('pdo_sqlite') || $key === null || trim($key) === '') {
            return 'key_required';
        }
        $preview = [
            'tool' => $tool,
            'from' => $email->getFrom()[0]->toString(),
            'to' => $message->to,
            'cc' => $message->cc,
            'bcc' => $message->bcc,
            'subject' => $message->subject,
            'in_reply_to' => $message->inReplyTo,
            'references' => $message->references,
            'text' => $email->getTextBody(),
            'html' => $email->getHtmlBody(),
            'attachments' => array_map(static fn (array $file): array => [
                'name' => $file['filename'],
                'type' => $file['content_type'],
                'bytes' => strlen($file['data']),
                'sha256' => hash('sha256', $file['data']),
            ], $message->attachments),
        ];
        $json = json_encode($preview, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return ($this->store)()->claimApproval($this->family, $key, hash('sha256', $json), $json);
    }
}
