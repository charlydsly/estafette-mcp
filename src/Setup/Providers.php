<?php

declare(strict_types=1);

namespace Estafette\Setup;

/**
 * Known mailbox providers that publish no autoconfig document Estafette can
 * read, or that need a word of warning: their servers, and what to tell the
 * person when the password is refused.
 *
 * Settings come from each provider's help pages (see docs/mailboxes.md);
 * they are tried like any other candidate, never trusted blindly.
 */
final class Providers
{
    /**
     * name, imap host, smtp host, smtp port, hint (a setup.err_imap_failed_<hint> message), domains.
     * A null imap host means Estafette cannot open this mailbox: hint is then a setup.err_unsupported_<hint> message.
     */
    private const LIST = [
        ['Orange', 'imap.orange.fr', 'smtp.orange.fr', 465, 'orange', ['orange.fr', 'wanadoo.fr']],
        ['Free', 'imap.free.fr', 'smtp.free.fr', 465, 'free', ['free.fr']],
        ['SFR', 'imap.sfr.fr', 'smtp.sfr.fr', 465, null, ['sfr.fr', 'neuf.fr', 'cegetel.net', 'club-internet.fr', '9online.fr']],
        ['Bouygues Telecom', 'imap.bbox.fr', 'smtp.bbox.fr', 465, null, ['bbox.fr']],
        ['La Poste', 'imap.laposte.net', 'smtp.laposte.net', 465, 'laposte', ['laposte.net']],
        ['iCloud', 'imap.mail.me.com', 'smtp.mail.me.com', 587, 'app_password', ['icloud.com', 'me.com', 'mac.com']],
        ['Yahoo', 'imap.mail.yahoo.com', 'smtp.mail.yahoo.com', 465, 'app_password', ['yahoo.com', 'yahoo.fr', 'ymail.com', 'rocketmail.com']],
        ['AOL', 'imap.aol.com', 'smtp.aol.com', 465, 'app_password', ['aol.com', 'aol.fr']],
        ['GMX', 'imap.gmx.fr', 'mail.gmx.fr', 465, 'gmx', ['gmx.fr']],
        ['GMX', 'imap.gmx.com', 'mail.gmx.com', 465, 'gmx', ['gmx.com']],
        ['GMX', 'imap.gmx.net', 'mail.gmx.net', 465, 'gmx', ['gmx.net', 'gmx.de']],
        ['Gmail', 'imap.gmail.com', 'smtp.gmail.com', 465, 'app_password', ['gmail.com', 'googlemail.com']],
        ['Outlook.com', null, null, 0, 'microsoft', ['outlook.com', 'outlook.fr', 'hotmail.com', 'hotmail.fr', 'live.com', 'live.fr', 'msn.com']],
        ['Proton Mail', null, null, 0, 'proton', ['proton.me', 'protonmail.com', 'protonmail.ch', 'pm.me']],
        ['Tuta', null, null, 0, 'tuta', ['tuta.com', 'tutanota.com', 'tutanota.de', 'tuta.io', 'keemail.me']],
    ];

    /**
     * @return array{name: string, imap: ?array{host: string, port: int, encryption: string}, smtp: ?array{host: string, port: int, encryption: string}, hint: ?string}|null
     */
    public static function find(string $email): ?array
    {
        $at = strrpos($email, '@');
        $domain = $at === false ? strtolower($email) : strtolower(substr($email, $at + 1));
        foreach (self::LIST as [$name, $imap, $smtp, $smtpPort, $hint, $domains]) {
            if (in_array($domain, $domains, true)) {
                return [
                    'name' => $name,
                    'imap' => $imap === null ? null : ['host' => $imap, 'port' => 993, 'encryption' => 'ssl'],
                    'smtp' => $smtp === null ? null : ['host' => $smtp, 'port' => $smtpPort, 'encryption' => $smtpPort === 465 ? 'ssl' : 'starttls'],
                    'hint' => $hint,
                ];
            }
        }

        return null;
    }
}
