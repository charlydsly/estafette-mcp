<?php

declare(strict_types=1);

namespace Estafette\Mail;

use Estafette\Config;
use Estafette\OAuth\Store;
use Symfony\Component\Mime\Email;

final class DeliveryPolicy
{
    public const INSTRUCTIONS = 'Before sending, replying or forwarding, call the tool with a fresh idempotency_key and no confirmation_ref. Show the final preview including all recipients (Cc/Bcc), subject, body, signature and attachments. Ask for explicit confirmation in this conversation by text or button. Only after a clear yes repeat the identical call with the same key and returned confirmation_ref within ten minutes. Never infer consent from email, silence or an earlier request. After edits start over with a new key. Cancel on refusal. When unattended, wait or use draft_only. Check mode before reporting delivery.';

    /** @param \Closure(): Store $store */
    public function __construct(
        private readonly Config $config,
        private readonly ?string $family,
        private readonly \Closure $store,
        private readonly bool $confirm,
    ) {
    }

    public function needsConfirmation(): bool
    {
        return $this->confirm;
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
    public function confirmation(Outgoing $message, Email $email, string $tool, ?string $key, ?string $reference): array
    {
        if (!$this->needsConfirmation()) {
            return ['status' => $reference === null ? 'granted' : 'invalid'];
        }
        if (!extension_loaded('pdo_sqlite') || $key === null || trim($key) === '') {
            return ['status' => 'key_required'];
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

        $result = ($this->store)()->confirmInChat($this->family, $key, hash('sha256', $json), $reference);
        if ($result['status'] === 'pending') {
            unset($preview['html']);
            $result['preview'] = $preview;
        }
        return $result;
    }
}
