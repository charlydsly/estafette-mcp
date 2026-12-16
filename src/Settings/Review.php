<?php

declare(strict_types=1);

namespace Estafette\Settings;

use Estafette\Ui\Html;
use Estafette\Ui\Lang;

/** Inert owner-only summary. The full original preview stays available for inspection. */
final class Review
{
    public static function deadline(Lang $lang, int $expires): string
    {
        return '<span class="es-deadline" data-now="' . time() . '" data-expired="' . Html::e($lang->t('settings.elapsed')) . '">'
            . Html::e($lang->t('settings.until')) . ' <time datetime="' . gmdate('c', $expires) . '">'
            . gmdate('Y-m-d H:i:s', $expires) . ' UTC</time></span>';
    }

    public static function preview(Lang $lang, string $json): string
    {
        $fields = json_decode($json, true);
        if (!isset($fields['text'], $fields['subject'], $fields['to'])) {
            return '';
        }
        $e = Html::e(...);
        $summary = '<h3>' . $e($fields['subject']) . '</h3>';
        foreach (['from', 'to', 'cc', 'bcc'] as $header) {
            if (!empty($fields[$header])) {
                $summary .= '<p class="es-envelope"><strong>' . $e($lang->t('settings.review_' . $header)) . '</strong> '
                    . $e(implode(', ', (array) $fields[$header])) . '</p>';
            }
        }
        $summary .= '<pre class="es-review">' . $e($fields['text']) . '</pre>';
        if (!empty($fields['html'])) {
            if (class_exists(\DOMDocument::class)) {
                $doc = new \DOMDocument();
                $doc->loadHTML('<?xml encoding="UTF-8">' . $fields['html'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                foreach ($doc->getElementsByTagName('a') as $link) {
                    if ($link->hasAttribute('href')) {
                        $summary .= '<p class="es-envelope">' . Html::icon('link') . ' <bdi dir="ltr">'
                            . $e($link->getAttribute('href')) . '</bdi></p>';
                    }
                }
            } else {
                $summary .= '<pre class="es-review">' . $e($fields['html']) . '</pre>';
            }
        }
        foreach ($fields['attachments'] ?? [] as $file) {
            $summary .= '<p class="es-envelope">' . Html::icon('file') . ' ' . $e($file['name']) . ' (' . $e($file['type']) . ', ' . (int) $file['bytes'] . ' B)</p>';
        }

        return $summary;
    }
}
