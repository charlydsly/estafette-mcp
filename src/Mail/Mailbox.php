<?php

declare(strict_types=1);

namespace Estafette\Mail;

use Estafette\Imap\BodyStructure;
use Estafette\Imap\ConnectionException;
use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\Imap\SearchQuery;

/**
 * Access to one mailbox, independent of MCP.
 *
 * Reading never changes anything: folders are opened with EXAMINE and bodies
 * fetched with BODY.PEEK, so not even the "seen" flag moves. Only mutations
 * open a folder read-write. Nothing is ever deleted permanently.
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
            foreach ($this->folderList($imap, true, $withCounts) as $folder) {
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
                        $status = $folder['counts'] ?? $imap->status($folder['name']);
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
    public function listMessages(string $folder = 'INBOX', int $limit = 20, bool $unreadOnly = false, ?int $beforeUid = null, bool $withAttachments = false): array
    {
        $query = new SearchQuery();
        if ($unreadOnly) {
            $query->unseen();
        }

        return $this->search($folder, $query, $limit, $beforeUid, $withAttachments);
    }

    /**
     * @return array{folder: string, total: int, messages: list<array<string, mixed>>, next_before_uid: ?int, uidvalidity: ?int}
     */
    public function search(string $folder, SearchQuery $query, int $limit = 20, ?int $beforeUid = null, bool $withAttachments = false): array
    {
        $limit = max(1, min($limit, $this->settings->maxListLimit));

        return $this->run(function (ImapClient $imap) use ($folder, $query, $limit, $beforeUid, $withAttachments): array {
            $name = $this->resolve($imap, $folder);
            $info = $imap->select($name);
            if ($beforeUid === null && $query->isEmpty()) {
                $total = $info['exists'];
                $data = $imap->fetchRecent($total, $limit, self::summaryItems($withAttachments));
                $page = array_keys($data);
                $messages = $this->formatSummaries($name, $page, $data, $withAttachments);
            } else {
                $paged = clone $query;
                if ($beforeUid !== null) {
                    $paged->uidBelow($beforeUid);
                }
                [$total, $page] = $beforeUid === 1
                    ? [0, []]
                    : $this->searchPage($imap, $info['exists'], $paged, $limit);
                $messages = $this->summaries($imap, $name, $page, $withAttachments);
            }

            return [
                'folder' => $name,
                'total' => $total,
                'messages' => $messages,
                'next_before_uid' => $total > $limit && $page !== [] ? min($page) : null,
                'uidvalidity' => $info['uidvalidity'],
            ];
        });
    }

    /** @return array{folder: string, total: int, uidvalidity: ?int} */
    public function countMessages(string $folder, SearchQuery $query): array
    {
        return $this->run(function (ImapClient $imap) use ($folder, $query): array {
            $name = $this->resolve($imap, $folder);
            $info = $imap->select($name);
            $total = $info['exists'] === 0 || $query->isEmpty() ? $info['exists'] : $imap->countMatches($query);

            return ['folder' => $name, 'total' => $total, 'uidvalidity' => $info['uidvalidity']];
        });
    }

    /**
     * UID SEARCH accepts a sequence-number range as a criterion and returns
     * UIDs. Sequence windows bound memory even for very sparse UID spaces.
     * With no filters EXISTS already gives the total. Otherwise count all
     * matches one window at a time to preserve the pagination contract.
     *
     * @return array{int, list<int>}
     */
    private function searchPage(ImapClient $imap, int $exists, SearchQuery $query, int $limit): array
    {
        if ($exists > 0 && !$query->isEmpty()) {
            $result = $imap->partial($query, $limit);
            if ($result !== null) {
                return $result;
            }
        }
        $page = [];
        $total = 0;
        $ceiling = null;
        for ($end = $exists; $end > 0; $end = $start - 1) {
            $start = max(1, $end - ($query->isEmpty() ? $limit : 10000) + 1);
            $keys = $query->keys();
            if ($start > 1 || $end < $exists) {
                array_unshift($keys, "$start:$end");
            }
            $uids = $imap->search($keys, $query->needsUtf8());
            if ($ceiling !== null) {
                // EXPUNGE between windows can shift messages into the next page.
                $uids = array_values(array_filter($uids, static fn (int $uid): bool => $uid < $ceiling));
            }
            if ($uids !== []) {
                $ceiling = $uids[0];
            }
            $total += count($uids);
            $needed = $limit - count($page);
            if ($needed > 0) {
                array_push($page, ...array_reverse(array_slice($uids, -$needed)));
            }
            if ($query->isEmpty()) {
                return [$exists, $page];
            }
        }

        return [$total, $page];
    }

    /**
     * One message with its readable body and attachment list.
     *
     * @return array<string, mixed>
     */
    public function getMessage(string $folder, int $uid, ?int $maxChars = null, ?int $uidvalidity = null): array
    {
        return $this->run(function (ImapClient $imap) use ($folder, $uid, $maxChars, $uidvalidity): array {
            $name = $this->resolve($imap, $folder);
            $info = $imap->select($name);
            self::checkGeneration($info, $uidvalidity);
            $limit = $this->settings->maxFetchBytes;
            $data = $imap->fetch([$uid], sprintf('(UID FLAGS INTERNALDATE RFC822.SIZE BODYSTRUCTURE BODY.PEEK[]<0.%d>)', $limit));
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
            $target = $partial && is_array($item['BODYSTRUCTURE'] ?? null)
                ? BodyStructure::readable($item['BODYSTRUCTURE']) : null;
            if ($target !== null && ($body['text'] === '' || $target['part'] !== '1')) {
                $part = $target['part'];
                try {
                    $sections = $imap->fetch([$uid], "(UID BODY.PEEK[$part.MIME]<0.8192> BODY.PEEK[$part]<0.$limit>)")[$uid] ?? [];
                    $mime = $this->section($sections, "BODY[$part.MIME]");
                    $payload = $this->section($sections, "BODY[$part]");
                    if (is_string($mime) && is_string($payload) && $payload !== '') {
                        $decoded = MessageParser::body(MessageParser::parse(rtrim($mime) . "\r\n\r\n" . $payload));
                        if ($decoded['text'] !== '') {
                            $body = $decoded;
                        }
                    }
                } catch (ConnectionException $e) {
                    throw $e;
                } catch (ImapException) {
                    // Keep the readable prefix when section fetch is rejected.
                }
            }
            [$text, $cut] = Text::limit($body['text'], $maxChars ?? $this->settings->defaultBodyChars);
            // The structure lists every attachment with its part number, even
            // beyond the fetch limit; the parsed message is the fallback.
            $structure = $item['BODYSTRUCTURE'] ?? null;
            if (is_array($structure)) {
                $attachments = BodyStructure::attachments($structure);
                $attachmentsComplete = true;
            } else {
                $attachments = MessageParser::attachments($message);
                $attachmentsComplete = !$partial;
            }

            return [
                'folder' => $name,
                'uid' => $uid,
                'uidvalidity' => $info['uidvalidity'],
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
     * @return array{thread_size: int, messages: list<array<string, mixed>>, truncated: bool, searched_folders: list<string>}
     */
    public function thread(string $folder, int $uid, int $limit = 50, ?int $uidvalidity = null, bool $includeArchive = false): array
    {
        return $this->run(function (ImapClient $imap) use ($folder, $uid, $limit, $uidvalidity, $includeArchive): array {
            $name = $this->resolve($imap, $folder);
            $info = $imap->select($name);
            self::checkGeneration($info, $uidvalidity);
            $start = $this->summaries($imap, $name, [$uid], true);
            if ($start === []) {
                throw new ImapException(sprintf('No message with UID %d in folder "%s".', $uid, $name));
            }
            $start[0]['uidvalidity'] = $info['uidvalidity'];
            $ids = array_values(array_filter(array_unique(array_merge(
                $start[0]['references'],
                [$start[0]['in_reply_to'], $start[0]['message_id']],
            ))));
            if ($ids === []) {
                return ['thread_size' => 1, 'messages' => $start, 'truncated' => false, 'searched_folders' => [$name]];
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

            if ($includeArchive) {
                $archive = $this->roleFolder($imap, 'archive');
                if ($archive !== null && !in_array($archive, $folders, true)) {
                    $folders[] = $archive;
                }
            }

            $truncated = false;
            $byId = [];
            foreach ($folders as $searchFolder) {
                $selected = $imap->select($searchFolder);
                if ($searchFolder === $name) {
                    self::checkGeneration($selected, $info['uidvalidity']);
                }
                [$total, $page] = $this->searchPage($imap, $selected['exists'], $query, $limit);
                $truncated = $truncated || $total > count($page);
                foreach ($this->summaries($imap, $searchFolder, $page, true) as $summary) {
                    $summary['uidvalidity'] = $selected['uidvalidity'];
                    $key = $summary['message_id'] ?? ($searchFolder . '#' . $summary['uid']);
                    $byId[$key] ??= $summary;
                }
            }
            $messages = array_values($byId);
            usort($messages, static fn (array $a, array $b): int => strcmp((string) $a['date'], (string) $b['date']));

            return [
                'thread_size' => count($messages),
                'messages' => array_slice($messages, -$limit),
                'truncated' => $truncated || count($messages) > $limit,
                'searched_folders' => $folders,
            ];
        });
    }

    /** Bound both FETCH literals per batch and the aggregate text returned to MCP. */
    public function threadBodies(array $messages, int $budget, bool $compact): array
    {
        return $this->run(function (ImapClient $imap) use ($messages, $budget, $compact): array {
            $groups = [];
            foreach ($messages as $index => $message) {
                $groups[$message['folder']][$index] = $message['uid'];
            }
            $share = max(1, intdiv($budget, max(1, count($messages))));
            $bytes = min($this->settings->maxFetchBytes, 8192 + 4 * $share);
            foreach ($groups as $folder => $uids) {
                $info = $imap->select((string) $folder);
                foreach ($uids as $index => $uid) {
                    self::checkGeneration($info, $messages[$index]['uidvalidity']);
                }
                foreach (array_chunk($uids, 10, true) as $batch) {
                    $data = $imap->fetch(array_values($batch), "(UID RFC822.SIZE BODY.PEEK[]<0.$bytes>)");
                    foreach ($batch as $index => $uid) {
                        $item = $data[$uid] ?? [];
                        $raw = $this->section($item, 'BODY[]');
                        if (!is_string($raw)) {
                            $messages[$index]['body'] = ['unavailable' => true];
                            continue;
                        }
                        $text = MessageParser::body(MessageParser::parse($raw))['text'];
                        $original = $text;
                        $partial = strlen($raw) < ($item['RFC822.SIZE'] ?? $bytes);
                        if ($compact && !$partial) {
                            $lines = explode("\n", $text);
                            while ($lines && preg_match('/^\s*(?:>|$)/', end($lines))) {
                                array_pop($lines);
                            }
                            $text = implode("\n", $lines) ?: $original;
                        }
                        [$snippet, $cut] = Text::limit($text, $share);
                        $messages[$index]['body'] = [
                            'text' => $snippet,
                            'quotes_removed' => $text !== $original,
                            'truncated' => $cut || $partial,
                        ];
                    }
                }
            }

            return $messages;
        });
    }

    /** IMAP messages are immutable within a folder and UIDVALIDITY generation. */
    public function replaceDraft(string $folder, int $uid, int $generation, \Closure $compose): array
    {
        return $this->write(function (ImapClient $imap) use ($folder, $uid, $generation, $compose): array {
            $folders = $this->folderList($imap, true);
            if ($folder !== $this->roleFolder($imap, 'drafts') || $imap->select($folder, false)['uidvalidity'] !== $generation) {
                throw new DraftConflict('Draft folder or UIDVALIDITY changed.');
            }
            $source = $this->summaries($imap, $folder, [$uid])[0] ?? [];
            $flags = ['FLAGS' => $source['flags'] ?? []];
            if (!$this->hasFlag($flags, '\\Draft') || $this->hasFlag($flags, '\\Deleted')) {
                throw new DraftConflict('The draft is missing, deleted or no longer a draft.');
            }
            if (!$imap->hasCapability('MOVE') && !$imap->hasCapability('UIDPLUS')) {
                throw new ImapException('Safe draft replacement needs MOVE or UIDPLUS.');
            }
            $raw = $compose($source);
            $history = 'Estafette Versions';
            foreach ($folders as $entry) {
                $delimiter = $entry['delimiter'];
                if ($entry['name'] === $folder && $delimiter && stripos($folder, 'INBOX' . $delimiter) === 0) {
                    $history = 'INBOX' . $delimiter . $history;
                }
            }
            $existing = null;
            foreach ($folders as $entry) {
                if (strcasecmp($entry['name'], $history) !== 0) {
                    continue;
                }
                $existing = $entry;
                if (Folders::role($entry['name'], $entry['delimiter'], $entry['attributes']) !== null
                    || array_intersect(['\\NOSELECT', '\\NONEXISTENT', '\\TRASH'], array_map('strtoupper', $entry['attributes']))) {
                    throw new ImapException('Cannot keep draft history in a special or unavailable folder.');
                }
                $history = $entry['name'];
            }
            if ($existing === null) {
                $imap->createFolder($history);
                $this->folderCache = null;
            }
            $current = $imap->fetch([$uid], '(UID FLAGS)')[$uid] ?? [];
            if (!$this->hasFlag($current, '\\Draft') || $this->hasFlag($current, '\\Deleted')) {
                throw new DraftConflict('Draft changed during composition.');
            }
            $new = $imap->append($folder, $raw, ['\\Draft', '\\Seen'], $storedGeneration);
            if ($storedGeneration !== null && $storedGeneration !== $generation) {
                return ['folder' => $folder, 'uid' => $new, 'uidvalidity' => $storedGeneration,
                    'warning' => 'Folder changed during save. New draft saved, previous draft left untouched. Refresh Drafts.'];
            }
            $result = ['folder' => $folder, 'uid' => $new, 'uidvalidity' => $generation];
            // APPEND and MOVE are separate operations. Never retry either after an ambiguous response.
            try {
                $current = $imap->fetch([$uid], '(UID FLAGS)')[$uid] ?? [];
                if ($this->hasFlag($current, '\\Draft') && !$this->hasFlag($current, '\\Deleted')) {
                    $imap->move([$uid], $history);
                    if (!$imap->fetch([$uid], '(UID FLAGS)')) {
                        return $result + ['previous_folder' => $history];
                    }
                }
            } catch (ImapException) {
                $this->client = null;
                $this->folderCache = null;
            }

            return $result + ['warning' => 'New draft saved. Previous version could not be verified. Check both folders before editing again.'];
        });
    }

    /**
     * Marks messages as read, unread, flagged or unflagged.
     *
     * @param list<int> $uids
     * @return array{folder: string, action: string, updated: list<int>, not_found: list<int>}
     */
    public function mark(string $folder, array $uids, string $action, ?int $uidvalidity = null): array
    {
        [$add, $flag] = match ($action) {
            'read' => [true, '\\Seen'],
            'unread' => [false, '\\Seen'],
            'flagged' => [true, '\\Flagged'],
            'unflagged' => [false, '\\Flagged'],
            default => throw new ImapException('Unknown action "' . $action . '": use read, unread, flagged or unflagged.'),
        };

        return $this->write(function (ImapClient $imap) use ($folder, $uids, $add, $flag, $action, $uidvalidity): array {
            $name = $this->resolve($imap, $folder);
            $info = $imap->select($name, false);
            self::checkGeneration($info, $uidvalidity);
            [$found, $missing] = $this->existing($imap, $uids);
            $imap->store($found, $add, [$flag]);

            return ['folder' => $name, 'action' => $action, 'updated' => $found, 'not_found' => $missing];
        });
    }

    /**
     * Moves messages to another folder (name or role).
     *
     * @param list<int> $uids
     * @return array{from: string, to: string, moved: list<array{uid: int, new_uid: ?int}>, not_found: list<int>}
     */
    public function move(string $folder, array $uids, string $destination, ?int $uidvalidity = null): array
    {
        return $this->write(function (ImapClient $imap) use ($folder, $uids, $destination, $uidvalidity): array {
            $this->folderList($imap, true);
            $from = $this->resolve($imap, $folder);
            $to = $this->resolve($imap, $destination);
            if ($from === $to) {
                throw new ImapException(sprintf('The messages are already in "%s".', $to));
            }

            return $this->moveResolved($imap, $from, $to, $uids, $uidvalidity);
        });
    }

    /**
     * Moves messages to the Trash folder. Never deletes permanently.
     *
     * @param list<int> $uids
     * @return array{from: string, to: string, moved: list<array{uid: int, new_uid: ?int}>, not_found: list<int>}
     */
    public function trash(string $folder, array $uids, ?int $uidvalidity = null): array
    {
        return $this->write(function (ImapClient $imap) use ($folder, $uids, $uidvalidity): array {
            $this->folderList($imap, true);
            $from = $this->resolve($imap, $folder);
            $trash = $this->roleFolder($imap, 'trash');
            if ($trash === null) {
                throw new ImapException('No Trash folder was found on this mailbox, so nothing was deleted.');
            }
            if ($from === $trash) {
                throw new ImapException('These messages are already in the Trash. Permanent deletion is not available.');
            }

            return $this->moveResolved($imap, $from, $trash, $uids, $uidvalidity);
        });
    }

    /**
     * Creates a folder, optionally inside a parent, following the server's
     * layout (e.g. "INBOX.Prospects" on cPanel servers).
     *
     * @return array{created: string}
     */
    public function createFolder(string $name, ?string $parent = null): array
    {
        $name = trim($name);
        if ($name === '' || preg_match('/[\x00-\x1f*%]/', $name)) {
            throw new ImapException('Invalid folder name.');
        }

        return $this->write(function (ImapClient $imap) use ($name, $parent): array {
            $folders = $this->folderList($imap, true);
            $delimiter = $folders[0]['delimiter'] ?? '/';
            $delimiter = $delimiter === null || $delimiter === '' ? '/' : $delimiter;
            if ($parent !== null && trim($parent) !== '') {
                $full = $this->resolve($imap, $parent) . $delimiter . $name;
            } else {
                $full = $name;
                $others = array_filter($folders, static fn (array $f): bool => strcasecmp($f['name'], 'INBOX') !== 0);
                $underInbox = $others !== [] && array_filter(
                    $others,
                    static fn (array $f): bool => stripos($f['name'], 'INBOX' . $delimiter) !== 0,
                ) === [];
                // Servers where every folder lives under INBOX (cPanel, Courier).
                if ($underInbox && stripos($name, 'INBOX' . $delimiter) !== 0) {
                    $full = 'INBOX' . $delimiter . $name;
                }
            }
            foreach ($folders as $folder) {
                if (mb_strtolower($folder['name']) === mb_strtolower($full)) {
                    throw new ImapException(sprintf('The folder "%s" already exists.', $folder['name']));
                }
            }
            $imap->createFolder($full);
            $this->folderCache = null;

            return ['created' => $full];
        });
    }

    /**
     * @param list<int> $uids
     * @return array{from: string, to: string, moved: list<array{uid: int, new_uid: ?int}>, not_found: list<int>}
     */
    private function moveResolved(ImapClient $imap, string $from, string $to, array $uids, ?int $uidvalidity): array
    {
        if (!$this->settings->allowTrash) {
            // Check every matching LIST entry. Display roles are de-duplicated.
            foreach ($this->folderList($imap) as $item) {
                if ($item['name'] === $to && Folders::role($to, $item['delimiter'], $item['attributes']) === 'trash') {
                    throw new ImapException('Moving messages to Trash requires delete access.');
                }
            }
        }
        self::checkGeneration($imap->select($from, false), $uidvalidity);
        [$found, $missing] = $this->existing($imap, $uids);
        $map = $imap->move($found, $to);
        $moved = array_map(static fn (int $uid): array => ['uid' => $uid, 'new_uid' => $map[$uid] ?? null], $found);

        return ['from' => $from, 'to' => $to, 'moved' => $moved, 'not_found' => $missing];
    }

    /**
     * Splits UIDs into those present in the selected folder and the others.
     *
     * @param list<int> $uids
     * @return array{0: list<int>, 1: list<int>}
     */
    private function existing(ImapClient $imap, array $uids): array
    {
        $uids = array_values(array_unique(array_filter(array_map('intval', $uids), static fn (int $u): bool => $u > 0)));
        if ($uids === []) {
            return [[], []];
        }
        $found = $imap->search(['UID', ImapClient::uidSet($uids)]);
        $found = array_values(array_intersect($uids, $found));
        sort($found);

        return [$found, array_values(array_diff($uids, $found))];
    }

    /**
     * Stores a raw message in a folder given by name or role ("drafts", "sent").
     *
     * @param list<string> $flags
     * @return array{folder: string, uid: ?int}
     */
    public function append(string $folder, string $raw, array $flags): array
    {
        return $this->write(function (ImapClient $imap) use ($folder, $raw, $flags): array {
            $name = $this->resolve($imap, $folder);

            return ['folder' => $name, 'uid' => $imap->append($name, $raw, $flags)];
        });
    }

    /** Whether the mailbox has a folder for this role. */
    public function hasRole(string $role): bool
    {
        return $this->run(fn (ImapClient $imap): bool => $this->roleFolder($imap, $role) !== null);
    }

    /**
     * One attachment, decoded, fetched alone by its part number.
     *
     * @return array{part: string, filename: string, content_type: string, size: int, inline: bool, charset: ?string, data: string}
     * @throws ImapException when the part is unknown or larger than $maxBytes
     */
    public function attachment(string $folder, int $uid, string $part, int $maxBytes, ?int $uidvalidity = null): array
    {
        if (!preg_match('/^[1-9][0-9]{0,3}(\.[1-9][0-9]{0,3}){0,9}$/', $part)) {
            throw new ImapException(sprintf('"%s" is not a valid part number: use the "part" value listed by get_message.', $part));
        }

        return $this->run(function (ImapClient $imap) use ($folder, $uid, $part, $maxBytes, $uidvalidity): array {
            $name = $this->resolve($imap, $folder);
            $info = $imap->select($name);
            self::checkGeneration($info, $uidvalidity);
            $structure = $imap->fetch([$uid], '(UID BODYSTRUCTURE)')[$uid]['BODYSTRUCTURE'] ?? null;
            if (!is_array($structure)) {
                throw new ImapException(sprintf('No message with UID %d in folder "%s".', $uid, $name));
            }
            $found = BodyStructure::find($structure, $part);
            if ($found === null) {
                throw new ImapException(sprintf('Message %d has no attachment with part "%s": use the "part" value listed by get_message.', $uid, $part));
            }
            if ($found['size'] > $maxBytes) {
                throw new ImapException(sprintf('This attachment is too large (%s, limit %s).', self::megabytes($found['size']), self::megabytes($maxBytes)));
            }
            $encoded = (string) ($this->section($imap->fetch([$uid], sprintf('(UID BODY.PEEK[%s])', $part))[$uid] ?? [], 'BODY[') ?? '');
            $data = match ($found['encoding']) {
                'base64' => (string) base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $encoded) ?? '', false),
                'quoted-printable' => quoted_printable_decode($encoded),
                default => $encoded,
            };
            unset($found['encoding'], $found['encoded_size']);

            return $found + ['data' => $data];
        });
    }

    private static function megabytes(int $bytes): string
    {
        return $bytes < 1_000_000 ? sprintf('%d KB', max(1, intdiv($bytes, 1000))) : sprintf('%.1f MB', $bytes / 1_000_000);
    }

    /**
     * The complete raw message, for forwarding with its attachments.
     *
     * @throws ImapException when the message is larger than $maxBytes
     */
    public function rawMessage(string $folder, int $uid, int $maxBytes, ?int $uidvalidity = null): string
    {
        return $this->run(function (ImapClient $imap) use ($folder, $uid, $maxBytes, $uidvalidity): string {
            $name = $this->resolve($imap, $folder);
            $info = $imap->select($name);
            self::checkGeneration($info, $uidvalidity);
            $size = $imap->fetch([$uid], '(UID RFC822.SIZE)')[$uid]['RFC822.SIZE'] ?? null;
            if ($size === null) {
                throw new ImapException(sprintf('No message with UID %d in folder "%s".', $uid, $name));
            }
            if ((int) $size > $maxBytes) {
                throw new ImapException(sprintf('This message is too large to forward with its attachments (%d MB, limit %d MB).', intdiv((int) $size, 1_000_000) + 1, intdiv($maxBytes, 1_000_000)));
            }

            return (string) ($this->section($imap->fetch([$uid], '(UID BODY.PEEK[])')[$uid] ?? [], 'BODY[]') ?? '');
        });
    }

    /**
     * Messages that arrived after $lastUid, oldest first, for the event watcher.
     * When the folder's UIDVALIDITY differs from $uidvalidity (or $lastUid is
     * null, on the first run) no message is returned and "reset" is true: the
     * caller starts again from the current end of the folder.
     *
     * @return array{folder: string, uidvalidity: ?int, last_uid: int, reset: bool, more: bool, messages: list<array<string, mixed>>}
     */
    public function newMessages(string $folder, ?int $uidvalidity, ?int $lastUid, int $limit = 50): array
    {
        return $this->run(function (ImapClient $imap) use ($folder, $uidvalidity, $lastUid, $limit): array {
            $name = $this->resolve($imap, $folder);
            $info = $imap->select($name);
            if ($info['uidvalidity'] === null) {
                throw new ImapException('Cannot track this folder without UIDVALIDITY.');
            }
            if ($lastUid === null || $uidvalidity === null || $info['uidvalidity'] !== $uidvalidity) {
                $end = $info['uidnext'] !== null ? $info['uidnext'] - 1 : null;
                if ($end === null) {
                    [, $last] = $this->searchPage($imap, $info['exists'], new SearchQuery(), 1);
                    $end = $last[0] ?? 0;
                }

                return ['folder' => $name, 'uidvalidity' => $info['uidvalidity'], 'last_uid' => max(0, $end), 'reset' => true, 'more' => false, 'messages' => []];
            }

            // For a large backlog, collect only the oldest page plus one UID.
            // "n:*" can also match the last UID below n, so filter the result.
            $limit = max(1, $limit);
            $fresh = [];
            $large = $info['exists'] > 10000 && ($info['uidnext'] === null || $info['uidnext'] - $lastUid > 10001);
            for ($start = 1; $start <= $info['exists']; $start += 10000) {
                $keys = ['UID', ($lastUid + 1) . ':*'];
                if ($large) {
                    array_unshift($keys, $start . ':' . min($start + 9999, $info['exists']));
                }
                foreach ($imap->search($keys) as $uid) {
                    if ($uid > $lastUid) {
                        $fresh[] = $uid;
                        if (count($fresh) > $limit) {
                            break 2;
                        }
                    }
                }
                if (!$large) {
                    break;
                }
            }
            $page = array_slice($fresh, 0, $limit);
            $messages = $this->summaries($imap, $name, $page);
            if (count($messages) !== count($page)) {
                // Retry SEARCH on the next pass. Expunged UIDs will be gone,
                // transiently missing FETCH results must not be skipped.
                throw new ImapException('Incomplete FETCH while checking new mail. Will retry.');
            }

            return [
                'folder' => $name,
                'uidvalidity' => $info['uidvalidity'],
                'last_uid' => $page === [] ? $lastUid : max($page),
                'reset' => false,
                'more' => count($fresh) > count($page),
                'messages' => $messages,
            ];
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

    private static function checkGeneration(array $info, ?int $expected): void
    {
        if ($expected !== null && $info['uidvalidity'] !== $expected) {
            throw new ImapException('Folder UIDVALIDITY changed or is unavailable. List the messages again before continuing.');
        }
    }

    /** Never replay APPEND, COPY, MOVE or other mutations after a lost acknowledgement. */
    private function write(callable $operation): mixed
    {
        try {
            return $operation($this->client());
        } catch (ConnectionException $e) {
            $this->client = null;
            $this->folderCache = null;
            throw new ImapException('IMAP connection lost. The change may already have been applied. Check the mailbox before retrying.', 0, $e);
        }
    }

    private function client(): ImapClient
    {
        return $this->client ??= ($this->connector)();
    }

    /**
     * @return list<array{name: string, wire_name: string, delimiter: ?string, attributes: list<string>, role: ?string}>
     */
    private function folderList(ImapClient $imap, bool $refresh = false, bool $withCounts = false): array
    {
        if ($this->folderCache === null || $refresh) {
            $folders = [];
            $taken = [];
            foreach ($imap->listFolders($withCounts) as $folder) {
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
        // Short names: "Prospects" for "INBOX.Prospects" (cPanel), or the last
        // segment of a nested folder when only one folder has that name.
        $lower = mb_strtolower($folder);
        $leafMatches = [];
        foreach ($folders as $item) {
            $delimiter = $item['delimiter'];
            if ($delimiter === null || $delimiter === '') {
                continue;
            }
            if (mb_strtolower($item['name']) === 'inbox' . mb_strtolower($delimiter) . $lower) {
                return $item['name'];
            }
            $parts = explode($delimiter, $item['name']);
            if (mb_strtolower((string) end($parts)) === $lower) {
                $leafMatches[] = $item['name'];
            }
        }
        if (count($leafMatches) === 1) {
            return $leafMatches[0];
        }
        $role = $lower;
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
    private function summaries(ImapClient $imap, string $folder, array $uids, bool $withAttachments = false): array
    {
        if ($uids === []) {
            return [];
        }
        $data = $imap->fetch($uids, self::summaryItems($withAttachments));

        return $this->formatSummaries($folder, $uids, $data, $withAttachments);
    }

    private static function summaryItems(bool $withAttachments): string
    {
        return '(UID FLAGS INTERNALDATE RFC822.SIZE ' . ($withAttachments ? 'BODYSTRUCTURE ' : '') . 'BODY.PEEK[HEADER.FIELDS (' . self::SUMMARY_HEADERS . ')])';
    }

    private function formatSummaries(string $folder, array $uids, array $data, bool $withAttachments): array
    {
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
            if ($withAttachments && is_array($item['BODYSTRUCTURE'] ?? null)) {
                $attachments = BodyStructure::attachments($item['BODYSTRUCTURE']);
                $out[array_key_last($out)]['has_attachments'] = $attachments !== [];
                $out[array_key_last($out)]['attachments'] = $attachments;
            }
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
