<?php

declare(strict_types=1);

namespace Estafette\Mail;

use Estafette\Imap\BodyStructure;
use Estafette\Imap\ConnectionException;
use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\Imap\SearchQuery;

/**
 * Read access to one mailbox, independent of MCP.
 *
 * Phase 1 is read-only by construction: folders are opened with EXAMINE and
 * bodies fetched with BODY.PEEK, so nothing on the server changes, not even
 * the "seen" flag.
 */
final class Mailbox
{
    private const SUMMARY_HEADERS = 'FROM TO CC REPLY-TO SUBJECT DATE MESSAGE-ID IN-REPLY-TO REFERENCES CONTENT-TYPE';

    private ?ImapClient $client = null;
    /** @var list<array{name: string, wire_name: string, delimiter: ?string, attributes: list<string>, role: ?string}>|null */
    private ?array $folderCache = null;

    /**
     * @param \Closure(): ImapClient $connector returns a logged-in client
     */
    public function __construct(
        private readonly \Closure $connector,
        private readonly MailboxSettings $settings = new MailboxSettings(),
    ) {
    }

    /**
     * @return list<array{name: string, role: ?string, delimiter: ?string, selectable: bool, messages?: ?int, unread?: ?int}>
     */
    public function folders(bool $withCounts = true): array
    {
        return $this->run(function (ImapClient $imap) use ($withCounts): array {
            $out = [];
            foreach ($this->folderList($imap, true) as $folder) {
                $selectable = !in_array('\\NOSELECT', array_map('strtoupper', $folder['attributes']), true)
                    && !in_array('\\NONEXISTENT', array_map('strtoupper', $folder['attributes']), true);
                $item = [
                    'name' => $folder['name'],
                    'role' => $folder['role'],
                    'delimiter' => $folder['delimiter'],
                    'selectable' => $selectable,
                ];
                if ($withCounts && $selectable) {
                    try {
                        $status = $imap->status($folder['name']);
                        $item['messages'] = $status['messages'];
                        $item['unread'] = $status['unseen'];
                    } catch (ConnectionException $e) {
                        throw $e;
                    } catch (ImapException) {
                        $item['messages'] = null;
                        $item['unread'] = null;
                    }
                }
                $out[] = $item;
            }
            usort($out, static function (array $a, array $b): int {
                $rank = static fn (?string $role): int => $role === null ? 99 : (int) array_search($role, Folders::ROLES, true);

                return [$rank($a['role']), $a['name']] <=> [$rank($b['role']), $b['name']];
            });

            return $out;
        });
    }

    /**
     * Finds the real folder name from a name, a case-insensitive name or a
     * role ("inbox", "sent", "drafts", "trash", "junk", "archive").
     */
    public function resolveFolder(string $folder): string
    {
        return $this->run(fn (ImapClient $imap): string => $this->resolve($imap, $folder));
    }

    /**
     * Most recent messages first.
     *
     * @return array{folder: string, total: int, messages: list<array<string, mixed>>, next_before_uid: ?int, uidvalidity: ?int}
     */
    public function listMessages(string $folder = 'INBOX', int $limit = 20, bool $unreadOnly = false, ?int $beforeUid = null): array
    {
        $query = new SearchQuery();
        if ($unreadOnly) {
            $query->unseen();
        }

        return $this->search($folder, $query, $limit, $beforeUid);
    }

    /**
     * @return array{folder: string, total: int, messages: list<array<string, mixed>>, next_before_uid: ?int, uidvalidity: ?int}
     */
    public function search(string $folder, SearchQuery $query, int $limit = 20, ?int $beforeUid = null): array
    {
        $limit = max(1, min($limit, $this->settings->maxListLimit));

        return $this->run(function (ImapClient $imap) use ($folder, $query, $limit, $beforeUid): array {
            $name = $this->resolve($imap, $folder);
            $info = $imap->select($name);
            $paged = clone $query;
            if ($beforeUid !== null) {
                $paged->uidBelow($beforeUid);
            }
            $uids = $info['exists'] === 0 ? [] : $imap->search($paged->keys(), $paged->needsUtf8());
            $total = count($uids);
            $page = array_slice(array_reverse($uids), 0, $limit);
            $messages = $this->summaries($imap, $name, $page);

            return [
                'folder' => $name,
                'total' => $total,
                'messages' => $messages,
                'next_before_uid' => $total > $limit && $page !== [] ? min($page) : null,
                'uidvalidity' => $info['uidvalidity'],
            ];
        });
    }

    /**
     * One message with its readable body and attachment list.
     *
     * @return array<string, mixed>
     */
    public function getMessage(string $folder, int $uid, ?int $maxChars = null): array
    {
        return $this->run(function (ImapClient $imap) use ($folder, $uid, $maxChars): array {
            $name = $this->resolve($imap, $folder);
            $imap->select($name);
            $limit = $this->settings->maxFetchBytes;
            $data = $imap->fetch([$uid], sprintf('(UID FLAGS INTERNALDATE RFC822.SIZE BODY.PEEK[]<0.%d>)', $limit));
            if (!isset($data[$uid])) {
                throw new ImapException(sprintf('No message with UID %d in folder "%s".', $uid, $name));
            }
            $item = $data[$uid];
            $raw = (string) ($this->section($item, 'BODY[]') ?? '');
            $size = (int) ($item['RFC822.SIZE'] ?? strlen($raw));
            $partial = $size > strlen($raw) && strlen($raw) >= $limit;

            $message = MessageParser::parse($raw);
            $headers = MessageParser::headers($message);
            $body = MessageParser::body($message);
            [$text, $cut] = Text::limit($body['text'], $maxChars ?? $this->settings->defaultBodyChars);
            $attachments = MessageParser::attachments($message);
            $attachmentsComplete = !$partial;
            if ($partial) {
                // Attachments beyond the fetch limit: list them from the structure instead.
                try {
                    $structure = $imap->fetch([$uid], '(UID BODYSTRUCTURE)')[$uid]['BODYSTRUCTURE'] ?? null;
                    if (is_array($structure)) {
                        $attachments = BodyStructure::attachments($structure);
                        $attachmentsComplete = true;
                    }
                } catch (ConnectionException $e) {
                    throw $e;
                } catch (\Throwable) {
                    // Keep the partial list.
                }
            }

            return [
                'folder' => $name,
                'uid' => $uid,
                ...$this->headerFields($headers, $item),
                'flags' => $this->flags($item),
                'unread' => !$this->hasFlag($item, '\\Seen'),
                'size' => $size,
                'attachments' => $attachments,
                'attachments_complete' => $attachmentsComplete,
                'partial' => $partial,
                'body' => [
                    'format' => $body['source'],
                    'html_available' => $body['html_available'],
                    'truncated' => $cut,
                    'text' => $text,
                ],
            ];
        });
    }

    /**
     * The conversation a message belongs to, oldest first, found in its folder
     * and in the Sent folder through Message-ID, In-Reply-To and References.
     *
     * @return array{thread_size: int, messages: list<array<string, mixed>>}
     */
    public function thread(string $folder, int $uid, int $limit = 50): array
    {
        return $this->run(function (ImapClient $imap) use ($folder, $uid, $limit): array {
            $name = $this->resolve($imap, $folder);
            $imap->select($name);
            $start = $this->summaries($imap, $name, [$uid]);
            if ($start === []) {
                throw new ImapException(sprintf('No message with UID %d in folder "%s".', $uid, $name));
            }
            $ids = array_values(array_filter(array_unique(array_merge(
                $start[0]['references'],
                [$start[0]['in_reply_to'], $start[0]['message_id']],
            ))));
            if ($ids === []) {
                return ['thread_size' => 1, 'messages' => $start];
            }
            $ids = array_slice($ids, -20);
            $root = $ids[0];

            $alternatives = [];
            foreach ($ids as $id) {
                $alternatives[] = (new SearchQuery())->header('Message-ID', $id);
            }
            $alternatives[] = (new SearchQuery())->header('References', $root);
            $alternatives[] = (new SearchQuery())->header('In-Reply-To', $root);
            $query = (new SearchQuery())->anyOf($alternatives);

            $folders = [$name];
            $sent = $this->roleFolder($imap, 'sent');
            if ($sent !== null && $sent !== $name) {
                $folders[] = $sent;
            }
            $inbox = $this->roleFolder($imap, 'inbox');
            if ($inbox !== null && !in_array($inbox, $folders, true)) {
                $folders[] = $inbox;
            }

            $byId = [];
            foreach ($folders as $searchFolder) {
                $imap->select($searchFolder);
                $uids = $imap->search($query->keys(), $query->needsUtf8());
                foreach ($this->summaries($imap, $searchFolder, array_slice(array_reverse($uids), 0, $limit)) as $summary) {
                    $key = $summary['message_id'] ?? ($searchFolder . '#' . $summary['uid']);
                    $byId[$key] ??= $summary;
                }
            }
            $messages = array_values($byId);
            usort($messages, static fn (array $a, array $b): int => strcmp((string) $a['date'], (string) $b['date']));

            return ['thread_size' => count($messages), 'messages' => array_slice($messages, -$limit)];
        });
    }

    public function close(): void
    {
        $this->client?->logout();
        $this->client = null;
        $this->folderCache = null;
    }

    /**
     * Runs an operation, reconnecting once if the connection was lost
     * (shared hosts close idle connections quickly).
     *
     * @template T
     * @param callable(ImapClient): T $operation
     * @return T
     */
    private function run(callable $operation): mixed
    {
        try {
            return $operation($this->client());
        } catch (ConnectionException) {
            $this->client = null;
            $this->folderCache = null;

            return $operation($this->client());
        }
    }

    private function client(): ImapClient
    {
        return $this->client ??= ($this->connector)();
    }

    /**
     * @return list<array{name: string, wire_name: string, delimiter: ?string, attributes: list<string>, role: ?string}>
     */
    private function folderList(ImapClient $imap, bool $refresh = false): array
    {
        if ($this->folderCache === null || $refresh) {
            $folders = [];
            $taken = [];
            foreach ($imap->listFolders() as $folder) {
                $role = Folders::role($folder['name'], $folder['delimiter'], $folder['attributes']);
                // One folder per role: the first announced (or the attribute) wins.
                if ($role !== null && isset($taken[$role])) {
                    $role = null;
                }
                if ($role !== null) {
                    $taken[$role] = true;
                }
                $folders[] = $folder + ['role' => $role];
            }
            $this->folderCache = $folders;
        }

        return $this->folderCache;
    }

    private function resolve(ImapClient $imap, string $folder): string
    {
        $folder = trim($folder);
        if ($folder === '' || strcasecmp($folder, 'INBOX') === 0) {
            return 'INBOX';
        }
        $folders = $this->folderList($imap);
        foreach ($folders as $item) {
            if ($item['name'] === $folder) {
                return $item['name'];
            }
        }
        foreach ($folders as $item) {
            if (mb_strtolower($item['name']) === mb_strtolower($folder)) {
                return $item['name'];
            }
        }
        $role = mb_strtolower($folder);
        if (in_array($role, Folders::ROLES, true)) {
            $found = $this->roleFolder($imap, $role);
            if ($found !== null) {
                return $found;
            }
        }
        throw new ImapException(sprintf('Folder "%s" does not exist. Call list_folders to see the available folders.', $folder));
    }

    private function roleFolder(ImapClient $imap, string $role): ?string
    {
        if ($role === 'inbox') {
            return 'INBOX';
        }
        foreach ($this->folderList($imap) as $item) {
            if ($item['role'] === $role) {
                return $item['name'];
            }
        }

        return null;
    }

    /**
     * @param list<int> $uids
     * @return list<array<string, mixed>> in the order of $uids
     */
    private function summaries(ImapClient $imap, string $folder, array $uids): array
    {
        if ($uids === []) {
            return [];
        }
        $data = $imap->fetch($uids, '(UID FLAGS INTERNALDATE RFC822.SIZE BODY.PEEK[HEADER.FIELDS (' . self::SUMMARY_HEADERS . ')])');
        $out = [];
        foreach ($uids as $uid) {
            if (!isset($data[$uid])) {
                continue;
            }
            $item = $data[$uid];
            $headers = MessageParser::headers(MessageParser::parse((string) ($this->section($item, 'BODY[HEADER') ?? '') . "\r\n"));
            $out[] = [
                'folder' => $folder,
                'uid' => $uid,
                ...$this->headerFields($headers, $item),
                'flags' => $this->flags($item),
                'unread' => !$this->hasFlag($item, '\\Seen'),
                'size' => (int) ($item['RFC822.SIZE'] ?? 0),
                'has_attachments' => stripos((string) $headers['content_type'], 'multipart/mixed') === 0,
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $headers from MessageParser::headers()
     * @param array<string, mixed> $item FETCH data
     * @return array<string, mixed>
     */
    private function headerFields(array $headers, array $item): array
    {
        return [
            'message_id' => $headers['message_id'],
            'date' => $this->localDate($headers['date']) ?? $this->internalDate($item),
            'received_at' => $this->internalDate($item),
            'from' => $headers['from'],
            'reply_to' => $headers['reply_to'],
            'to' => $headers['to'],
            'cc' => $headers['cc'],
            'subject' => $headers['subject'],
            'in_reply_to' => $headers['in_reply_to'],
            'references' => $headers['references'],
        ];
    }

    /** @param array<string, mixed> $item */
    private function section(array $item, string $prefix): mixed
    {
        foreach ($item as $key => $value) {
            if (str_starts_with((string) $key, $prefix)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $item
     * @return list<string>
     */
    private function flags(array $item): array
    {
        $flags = $item['FLAGS'] ?? [];
        if (!is_array($flags)) {
            return [];
        }

        // \Recent is session-specific noise for an agent: leave it out.
        return array_values(array_filter(
            $flags,
            static fn ($flag): bool => is_string($flag) && strcasecmp($flag, '\\Recent') !== 0,
        ));
    }

    /** @param array<string, mixed> $item */
    private function hasFlag(array $item, string $flag): bool
    {
        foreach ($this->flags($item) as $value) {
            if (strcasecmp($value, $flag) === 0) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $item */
    private function internalDate(array $item): ?string
    {
        $value = $item['INTERNALDATE'] ?? null;
        if (!is_string($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('d-M-Y H:i:s O', trim($value));

        return $date === false ? null : $this->localDate($date->format(\DateTimeInterface::ATOM));
    }

    /** Expresses an ISO 8601 date in the configured time zone, so all dates read alike. */
    private function localDate(?string $iso): ?string
    {
        if ($iso === null) {
            return null;
        }
        try {
            $zone = new \DateTimeZone($this->settings->timezone ?? date_default_timezone_get());

            return (new \DateTimeImmutable($iso))->setTimezone($zone)->format(\DateTimeInterface::ATOM);
        } catch (\Exception) {
            return $iso;
        }
    }
}
