<?php

declare(strict_types=1);

namespace Estafette\Mail;

use League\CommonMark\CommonMarkConverter;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Builds a real email from an Outgoing message: Markdown body converted to
 * clean HTML and plain text, signature appended, reply headers and quote.
 */
final class MessageComposer
{
    private CommonMarkConverter $markdown;

    public function __construct(
        private readonly string $fromEmail,
        private readonly ?string $fromName,
        private readonly Signature $signature,
        private readonly ?string $timezone = null,
    ) {
        $this->markdown = new CommonMarkConverter([
            // The agent writes Markdown, never raw HTML: escape it.
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            // A single line break typed by the agent ("Bien à vous,\nCamille")
            // stays a line break in the HTML part, like in the text part.
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
    }

    public function compose(Outgoing $message): Email
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName ?? ''))
            ->subject($message->subject)
            ->date(new \DateTimeImmutable('now', new \DateTimeZone($this->timezone ?? date_default_timezone_get())));
        foreach ($message->to as $address) {
            $email->addTo($address);
        }
        foreach ($message->cc as $address) {
            $email->addCc($address);
        }
        foreach ($message->bcc as $address) {
            $email->addBcc($address);
        }

        $domain = substr($this->fromEmail, (int) strrpos($this->fromEmail, '@') + 1) ?: 'localhost';
        $email->getHeaders()->addIdHeader('Message-ID', bin2hex(random_bytes(12)) . '@' . $domain);
        if ($message->inReplyTo !== null) {
            $email->getHeaders()->addIdHeader('In-Reply-To', $message->inReplyTo);
        }
        if ($message->references !== []) {
            $email->getHeaders()->addIdHeader('References', $message->references);
        }
        $email->getHeaders()->addTextHeader('X-Mailer', 'Estafette');

        $email->text($this->text($message));
        $email->html($this->html($message));
        foreach ($message->attachments as $attachment) {
            $email->attach($attachment['data'], $attachment['filename'], $attachment['content_type']);
        }

        return $email;
    }

    public static function messageId(Email $email): ?string
    {
        $header = $email->getHeaders()->get('Message-ID');

        return $header === null ? null : trim($header->getBodyAsString(), '<>');
    }

    private function text(Outgoing $message): string
    {
        $parts = [rtrim(Text::tidy($message->markdown))];
        if ($this->signature->text !== null) {
            $parts[] = "-- \n" . $this->signature->text;
        }
        if ($message->quoted !== null && ($message->quoted['forward'] ?? false)) {
            // A forwarded message is copied as is, like mail apps do.
            $parts[] = $message->quoted['header'] . "\n\n" . Text::tidy($message->quoted['text']);
        } elseif ($message->quoted !== null) {
            $quoted = implode("\n", array_map(
                static fn (string $line): string => $line === '' ? '>' : '> ' . $line,
                explode("\n", Text::tidy($message->quoted['text'])),
            ));
            $parts[] = $message->quoted['header'] . "\n" . $quoted;
        }

        return implode("\n\n", $parts) . "\n";
    }

    private function html(Outgoing $message): string
    {
        $body = $this->markdown->convert($message->markdown)->getContent();
        // The name="message…Section" attributes are the markup Spark uses to
        // tell the body from the signature. They carry no style, so other
        // mail apps render the message exactly as before.
        $html = '<div name="messageBodySection">'
            . '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222222;">'
            . $body . '</div></div>';
        if ($this->signature->html !== null) {
            $html .= '<br><div name="messageSignatureSection" class="estafette-signature">'
                . $this->signature->html . '</div>';
        }
        if ($message->quoted !== null && ($message->quoted['forward'] ?? false)) {
            $html .= '<br><div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222222;">'
                . nl2br(htmlspecialchars($message->quoted['header'], ENT_QUOTES, 'UTF-8'))
                . '<br><br>' . nl2br(htmlspecialchars(Text::tidy($message->quoted['text']), ENT_QUOTES, 'UTF-8'))
                . '</div>';
        } elseif ($message->quoted !== null) {
            $html .= '<br><div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#555555;">'
                . nl2br(htmlspecialchars($message->quoted['header'], ENT_QUOTES, 'UTF-8'))
                . '<blockquote style="margin:4px 0 0 4px;border-left:2px solid #cccccc;padding-left:10px;">'
                . nl2br(htmlspecialchars(Text::tidy($message->quoted['text']), ENT_QUOTES, 'UTF-8'))
                . '</blockquote></div>';
        }

        return "<!DOCTYPE html>\n<html><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width\"></head><body>"
            . $html . "</body></html>\n";
    }
}
