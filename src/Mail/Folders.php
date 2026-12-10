<?php

declare(strict_types=1);

namespace Estafette\Mail;

/**
 * Recognizes the role of standard folders (inbox, sent, drafts…).
 *
 * SPECIAL-USE attributes (RFC 6154) win; otherwise common names in several
 * languages are matched, since many shared hosts do not announce roles.
 */
final class Folders
{
    public const ROLES = ['inbox', 'sent', 'drafts', 'trash', 'junk', 'archive'];

    private const ATTRIBUTES = [
        '\\SENT' => 'sent',
        '\\DRAFTS' => 'drafts',
        '\\TRASH' => 'trash',
        '\\JUNK' => 'junk',
        '\\ARCHIVE' => 'archive',
    ];

    private const NAMES = [
        'sent' => ['sent', 'sent items', 'sent messages', 'sent mail', 'envoyés', 'envoyes', 'éléments envoyés', 'messages envoyés', 'gesendet', 'enviados', 'inviata', 'posta inviata'],
        'drafts' => ['drafts', 'draft', 'brouillons', 'entwürfe', 'borradores', 'bozze'],
        'trash' => ['trash', 'deleted', 'deleted items', 'deleted messages', 'corbeille', 'éléments supprimés', 'papierkorb', 'papelera', 'cestino', 'bin'],
        'junk' => ['junk', 'spam', 'junk e-mail', 'junk email', 'indésirables', 'courrier indésirable', 'pourriel', 'spam folder'],
        'archive' => ['archive', 'archives', 'archivés', 'archives mail', 'archiv', 'archivo'],
    ];

    /**
     * @param list<string> $attributes
     */
    public static function role(string $name, ?string $delimiter, array $attributes): ?string
    {
        if (strcasecmp($name, 'INBOX') === 0) {
            return 'inbox';
        }
        foreach ($attributes as $attribute) {
            $role = self::ATTRIBUTES[strtoupper($attribute)] ?? null;
            if ($role !== null) {
                return $role;
            }
        }
        $leaf = $name;
        if ($delimiter !== null && $delimiter !== '' && str_contains($name, $delimiter)) {
            $parts = explode($delimiter, $name);
            // Only top-level folders or direct children of INBOX ("INBOX.Sent").
            if (count($parts) > 2 || strcasecmp($parts[0], 'INBOX') !== 0) {
                return null;
            }
            $leaf = end($parts);
        }
        $leaf = mb_strtolower(trim($leaf));
        foreach (self::NAMES as $role => $names) {
            if (in_array($leaf, $names, true)) {
                return $role;
            }
        }

        return null;
    }
}
