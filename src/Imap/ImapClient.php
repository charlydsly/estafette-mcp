<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * Small IMAP4rev1 client, written for what Estafette needs and nothing more.
 *
 * It only relies on PHP streams (no `imap` extension) and works by UID.
 * Folders are opened with EXAMINE (read-only) unless a write is required, and
 * bodies are fetched with BODY.PEEK so reading never marks a message as seen.
 */
final class ImapClient
{
    private int $tagCounter = 0;
    /** @var list<string> */
    private array $capabilities = [];
    private ?string $selected = null;
    private bool $selectedReadOnly = true;
    private ResponseParser $parser;

    public function __construct(private readonly Transport $transport)
    {
        $this->parser = new ResponseParser();
        $greeting = $this->readResponse();
        if (!preg_match('/^\* (OK|PREAUTH)\b/i', $greeting)) {
            throw new ImapException('Unexpected IMAP greeting: ' . $this->clean($greeting));
        }
        $this->captureCapabilities($greeting);
    }

    /**
     * Connects with the usual settings of a hosted mailbox.
     */
    public static function connect(
        string $host,
        int $port = 993,
        string $encryption = 'ssl',
        bool $verifyPeer = true,
        int $timeout = 30,
    ): self {
        $client = new self(new SocketTransport($host, $port, $encryption, $verifyPeer, $timeout));
        if ($encryption === 'starttls') {
            $client->startTls();
        }

        return $client;
    }

    public function startTls(): void
    {
        if (!$this->hasCapability('STARTTLS')) {
            throw new ImapException('The server does not offer STARTTLS. Use port 993 with SSL/TLS instead.');
        }
        $this->command('STARTTLS');
        $this->transport->enableTls();
        $this->capabilities = [];
    }

    public function login(string $username, string $password): void
    {
        if ($this->hasCapability('LOGINDISABLED')) {
            throw new ImapException('The server refuses plain login on this connection. Use an encrypted port (993 or STARTTLS).');
        }
        try {
            if ($this->hasCapability('AUTH=PLAIN')) {
                $this->authenticatePlain($username, $password);
            } else {
                $response = $this->command('LOGIN', [$this->astring($username), $this->astring($password)]);
                $this->captureCapabilities($response->text);
            }
        } catch (ImapException $e) {
            throw new ImapException('Login refused by the IMAP server. Check the username (often the full email address) and the password.', 0, $e);
        }
        if ($this->capabilities === [] || !$this->hasCapability('IMAP4REV1', false)) {
            $this->refreshCapabilities();
        }
    }

    /** @return list<string> */
    public function capabilities(): array
    {
        if ($this->capabilities === []) {
            $this->refreshCapabilities();
        }

        return $this->capabilities;
    }

    public function hasCapability(string $name, bool $fetchIfUnknown = true): bool
    {
        if ($this->capabilities === [] && $fetchIfUnknown) {
            $this->refreshCapabilities();
        }

        return in_array(strtoupper($name), $this->capabilities, true);
    }

    /**
     * @return list<array{name: string, wire_name: string, delimiter: ?string, attributes: list<string>}>
     */
    public function listFolders(bool $withCounts = false): array
    {
        $response = null;
        $counts = [];
        if ($withCounts && ($this->hasCapability('LIST-STATUS', false) || $this->hasCapability('IMAP4REV2', false))) {
            try {
                $response = $this->command('LIST', ['""', '"*"', 'RETURN (STATUS (MESSAGES UNSEEN))']);
                foreach ($response->ofType('STATUS') as $tokens) {
                    $items = $tokens[2] ?? null;
                    if (!is_array($items) || !is_string($tokens[1] ?? null)) {
                        continue;
                    }
                    $status = [];
                    for ($i = 0; $i + 1 < count($items); $i += 2) {
                        if (is_string($items[$i]) && is_string($items[$i + 1]) && ctype_digit($items[$i + 1])) {
                            $status[strtolower($items[$i])] = (int) $items[$i + 1];
                        }
                    }
                    if (isset($status['messages'], $status['unseen'])) {
                        $counts[$tokens[1]] = $status;
                    }
                }
            } catch (ConnectionException $e) {
                throw $e;
            } catch (ImapException) {
                // Some proxies advertise extensions rejected by the backend.
            }
        }
        $response ??= $this->command('LIST', ['""', '"*"']);
        $folders = [];
        foreach ($response->ofType('LIST') as $tokens) {
            // ["LIST", [attributes], delimiter, name]
            $attributes = is_array($tokens[1] ?? null) ? array_values(array_filter($tokens[1], 'is_string')) : [];
            $wire = (string) ($tokens[3] ?? '');
            if ($wire === '') {
                continue;
            }
            $folders[] = [
                'name' => MailboxName::decode($wire),
                'wire_name' => $wire,
                'delimiter' => isset($tokens[2]) ? (string) $tokens[2] : null,
                'attributes' => $attributes,
                ...isset($counts[$wire]) ? ['counts' => $counts[$wire]] : [],
            ];
        }

        return $folders;
    }

    /**
     * @return array{messages: ?int, unseen: ?int, uidnext: ?int, uidvalidity: ?int}
     */
    public function status(string $folder): array
    {
        $response = $this->command('STATUS', [$this->mailbox($folder), '(MESSAGES UNSEEN UIDNEXT UIDVALIDITY)']);
        $result = ['messages' => null, 'unseen' => null, 'uidnext' => null, 'uidvalidity' => null];
        foreach ($response->ofType('STATUS') as $tokens) {
            $items = $tokens[2] ?? [];
            if (!is_array($items)) {
                continue;
            }
            for ($i = 0; $i + 1 < count($items); $i += 2) {
                $key = strtolower((string) $items[$i]);
                if (array_key_exists($key, $result)) {
                    $result[$key] = (int) $items[$i + 1];
                }
            }
        }

        return $result;
    }

    /**
     * Opens a folder. Read-only (EXAMINE) unless $readOnly is false.
     *
     * @return array{exists: int, uidvalidity: ?int, uidnext: ?int}
     */
    public function select(string $folder, bool $readOnly = true): array
    {
        $response = $this->command($readOnly ? 'EXAMINE' : 'SELECT', [$this->mailbox($folder)]);
        $this->selected = $folder;
        $this->selectedReadOnly = $readOnly;
        $info = ['exists' => 0, 'uidvalidity' => null, 'uidnext' => null];
        foreach ($response->untagged as $tokens) {
            $first = is_string($tokens[0] ?? null) ? strtoupper($tokens[0]) : '';
            $second = is_string($tokens[1] ?? null) ? strtoupper($tokens[1]) : '';
            if ($second === 'EXISTS') {
                $info['exists'] = (int) $tokens[0];
            }
            if ($first === 'OK' && $second !== '' && is_string($tokens[2] ?? '')) {
                if (preg_match('/^\[UIDVALIDITY (\d+)/i', $tokens[1] . ' ' . ($tokens[2] ?? ''), $m)) {
                    $info['uidvalidity'] = (int) $m[1];
                }
                if (preg_match('/^\[UIDNEXT (\d+)/i', $tokens[1] . ' ' . ($tokens[2] ?? ''), $m)) {
                    $info['uidnext'] = (int) $m[1];
                }
            }
        }

        return $info;
    }

    public function selectedFolder(): ?string
    {
        return $this->selected;
    }

    /** RFC 9394. Return null to use windowed SEARCH on unsupported or incomplete replies.
     * @return array{int, list<int>}|null Total and newest UIDs first.
     */
    public function partial(SearchQuery $query, int $limit): ?array
    {
        if (!$this->hasCapability('PARTIAL', false) || $limit < 1 || $limit > 10000) {
            return null;
        }
        $this->requireSelected();
        $args = ['RETURN', "(PARTIAL -$limit:-1 COUNT)"];
        if ($query->needsUtf8()) {
            array_push($args, 'CHARSET', 'UTF-8');
        }
        try {
            $response = $this->command('UID SEARCH', array_merge($args, $query->keys()));
        } catch (ConnectionException $e) {
            throw $e;
        } catch (ImapException) {
            return null;
        }
        foreach ($response->ofType('ESEARCH') as $tokens) {
            $fields = array_map(static fn ($v) => is_string($v) ? strtoupper($v) : '', $tokens);
            $count = array_search('COUNT', $fields, true);
            $partial = array_search('PARTIAL', $fields, true);
            if (!in_array('UID', $fields, true) || $count === false || !ctype_digit($fields[$count + 1] ?? '')) {
                continue;
            }
            $total = (int) $fields[$count + 1];
            if (!$total) {
                return [0, []];
            }
            $pair = $partial === false ? null : ($tokens[$partial + 1] ?? null);
            if (!is_array($pair) || ($pair[0] ?? '') !== "-$limit:-1" || !is_string($pair[1] ?? null)) {
                continue;
            }
            $uids = [];
            foreach (explode(',', $pair[1]) as $range) {
                if (!preg_match('/^([1-9]\d{0,9})(?::([1-9]\d{0,9}))?$/D', $range, $m)) {
                    return null;
                }
                $a = (int) $m[1];
                $b = (int) ($m[2] ?? $a);
                if (max($a, $b) > 4294967295 || abs($a - $b) >= $limit - count($uids)) {
                    return null;
                }
                array_push($uids, ...range($a, $b));
            }
            if (count(array_unique($uids)) === min($total, $limit) && count($uids) === min($total, $limit)) {
                rsort($uids, SORT_NUMERIC);

                return [$total, $uids];
            }
        }

        return null;
    }

    public function commandCount(): int
    {
        return $this->tagCounter;
    }

    public function countMatches(SearchQuery $query): int
    {
        $this->requireSelected();
        if ($this->hasCapability('ESEARCH')) {
            $args = ['RETURN', '(COUNT)'];
            if ($query->needsUtf8()) {
                array_push($args, 'CHARSET', 'UTF-8');
            }
            $response = $this->command('UID SEARCH', array_merge($args, $query->keys()));
            foreach ($response->ofType('ESEARCH') as $tokens) {
                foreach ($tokens as $i => $token) {
                    if (is_string($token) && strtoupper($token) === 'COUNT' && is_string($tokens[$i + 1] ?? null)
                        && ctype_digit($tokens[$i + 1])) {
                        return (int) $tokens[$i + 1];
                    }
                }
            }
        }

        return count($this->search($query->keys(), $query->needsUtf8()));
    }

    /**
     * Runs UID SEARCH in the selected folder.
     *
     * @param list<string|Literal> $criteria already-built search keys (see SearchQuery)
     * @return list<int> UIDs in ascending order
     */
    public function search(array $criteria, bool $utf8 = false): array
    {
        $this->requireSelected();
        $args = [];
        if ($utf8) {
            $args[] = 'CHARSET';
            $args[] = 'UTF-8';
        }
        $args = array_merge($args, $criteria === [] ? ['ALL'] : $criteria);
        $response = $this->command('UID SEARCH', $args);
        $uids = [];
        foreach ($response->ofType('SEARCH') as $tokens) {
            foreach (array_slice($tokens, 1) as $value) {
                if (is_string($value) && ctype_digit($value)) {
                    $uids[] = (int) $value;
                }
            }
        }
        sort($uids);

        return array_values(array_unique($uids));
    }

    /**
     * Runs UID FETCH and returns the data items of each message, keyed by UID.
     * Item names are upper-cased; body sections keep their full name, e.g.
     * "BODY[HEADER.FIELDS (FROM)]" or "BODY[]<0>".
     *
     * @param list<int> $uids
     * @return array<int, array<string, mixed>>
     */
    public function fetch(array $uids, string $items): array
    {
        $this->requireSelected();
        if ($uids === []) {
            return [];
        }
        return $this->fetchData($this->command('UID FETCH', [self::uidSet($uids), $items]));
    }

    /**
     * Fetch a bounded sequence range immediately after EXAMINE. Sequence
     * numbers stay inside this command. Callers only see persistent UIDs.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchRecent(int $exists, int $limit, string $items): array
    {
        $this->requireSelected();
        if ($exists < 1 || $limit < 1) {
            return [];
        }
        $first = max(1, $exists - $limit + 1);
        $data = $this->fetchData($this->command('FETCH', [$first . ':' . $exists, $items]), $first, $exists);
        krsort($data, SORT_NUMERIC);

        return $data;
    }

    /** @return array<int, array<string, mixed>> */
    private function fetchData(StatusResponse $response, int $first = 1, int $last = PHP_INT_MAX): array
    {
        $messages = [];
        foreach ($response->ofType('FETCH') as $tokens) {
            // Ignore unsolicited flag updates outside the requested range.
            if ((int) $tokens[0] < $first || (int) $tokens[0] > $last) {
                continue;
            }
            $list = $tokens[2] ?? null;
            if (!is_array($list)) {
                continue;
            }
            $data = [];
            for ($i = 0; $i + 1 < count($list); $i += 2) {
                $key = is_string($list[$i]) ? strtoupper($list[$i]) : (string) $i;
                $data[$key] = $list[$i + 1];
            }
            if (!isset($data['UID'])) {
                continue;
            }
            $uid = (int) $data['UID'];
            // A server may split one message over several FETCH responses.
            $messages[$uid] = array_merge($messages[$uid] ?? [], $data);
        }

        return $messages;
    }

    /**
     * Adds or removes flags on messages of the selected folder (opened read-write).
     *
     * @param list<int> $uids
     * @param list<string> $flags e.g. ["\\Seen"]
     */
    public function store(array $uids, bool $add, array $flags): void
    {
        $this->requireWritable();
        if ($uids === [] || $flags === []) {
            return;
        }
        $this->command('UID STORE', [self::uidSet($uids), ($add ? '+' : '-') . 'FLAGS.SILENT', '(' . implode(' ', $flags) . ')']);
    }

    /**
     * Moves messages to another folder and returns the new UIDs when the
     * server reports them (UIDPLUS), keyed by old UID.
     *
     * Uses UID MOVE when available, otherwise UID COPY + flag + UID EXPUNGE
     * on exactly these UIDs. Never a plain EXPUNGE, which would also erase
     * other messages already flagged as deleted.
     *
     * @param list<int> $uids
     * @return array<int, int>
     */
    public function move(array $uids, string $destination): array
    {
        $this->requireWritable();
        if ($uids === []) {
            return [];
        }
        $set = self::uidSet($uids);
        if ($this->hasCapability('MOVE')) {
            $response = $this->command('UID MOVE', [$set, $this->mailbox($destination)]);
            $map = self::copyUid($response->text);
            foreach ($response->untagged as $tokens) {
                if (strtoupper((string) ($tokens[0] ?? '')) === 'OK' && is_string($tokens[1] ?? null)) {
                    $map = $map ?: self::copyUid(implode(' ', array_filter($tokens, 'is_string')));
                }
            }

            return $map;
        }
        if (!$this->hasCapability('UIDPLUS')) {
            throw new ImapException('This server supports neither MOVE nor UIDPLUS: moving messages safely is not possible.');
        }
        $response = $this->command('UID COPY', [$set, $this->mailbox($destination)]);
        $this->command('UID STORE', [$set, '+FLAGS.SILENT', '(\\Deleted)']);
        $this->command('UID EXPUNGE', [$set]);

        return self::copyUid($response->text);
    }

    /**
     * Stores a complete message in a folder (drafts, copies of sent mail).
     * Returns its UID when the server reports it (UIDPLUS).
     *
     * @param list<string> $flags e.g. ["\\Draft", "\\Seen"]
     */
    public function append(string $folder, string $rawMessage, array $flags = [], ?int &$storedGeneration = null): ?int
    {
        $raw = preg_replace("/\r?\n/", "\r\n", $rawMessage) ?? $rawMessage;
        $response = $this->command('APPEND', [$this->mailbox($folder), '(' . implode(' ', $flags) . ')', new Literal($raw)]);
        $storedGeneration = null;
        if (preg_match('/\[APPENDUID (\d+) (\d+)\]/i', $response->text, $m)) {
            $storedGeneration = (int) $m[1];

            return (int) $m[2];
        }

        return null;
    }

    public function createFolder(string $folder): void
    {
        $this->command('CREATE', [$this->mailbox($folder)]);
        try {
            $this->command('SUBSCRIBE', [$this->mailbox($folder)]);
        } catch (ImapException) {
            // Not subscribed: the folder exists anyway.
        }
    }

    /**
     * Reads "[COPYUID <validity> <old set> <new set>]".
     *
     * @return array<int, int>
     */
    public static function copyUid(string $text): array
    {
        if (!preg_match('/\[COPYUID \d+ ([0-9:,]+) ([0-9:,]+)\]/i', $text, $m)) {
            return [];
        }
        $old = self::expandSet($m[1]);
        $new = self::expandSet($m[2]);
        if (count($old) !== count($new)) {
            return [];
        }

        return array_combine($old, $new);
    }

    /** @return list<int> */
    private static function expandSet(string $set): array
    {
        $out = [];
        foreach (explode(',', $set) as $part) {
            if (str_contains($part, ':')) {
                [$a, $b] = array_map('intval', explode(':', $part, 2));
                $range = range(min($a, $b), max($a, $b));
                // Order follows the source order, ascending as the server sends it.
                $out = array_merge($out, $a <= $b ? $range : array_reverse($range));
            } else {
                $out[] = (int) $part;
            }
        }

        return $out;
    }

    private function requireWritable(): void
    {
        $this->requireSelected();
        if ($this->selectedReadOnly) {
            throw new ImapException('The folder is open read-only.');
        }
    }

    public function logout(): void
    {
        try {
            $this->command('LOGOUT');
        } catch (ImapException) {
            // Already gone: nothing to do.
        } finally {
            $this->transport->close();
        }
    }

    /**
     * Sends a command and waits for its tagged answer.
     *
     * @param list<string|Literal> $args
     */
    public function command(string $name, array $args = []): StatusResponse
    {
        $tag = $this->nextTag();
        $line = $tag . ' ' . $name;
        $glue = ' ';
        foreach ($args as $arg) {
            if ($arg instanceof Literal) {
                $size = strlen($arg->value);
                if ($this->hasCapability('LITERAL+', false) || ($size <= 4096 && $this->hasCapability('LITERAL-', false))) {
                    $line .= $glue . '{' . $size . "+}\r\n" . $arg->value;
                } else {
                    $this->transport->write($line . $glue . '{' . $size . "}\r\n");
                    $this->waitForContinuation($tag);
                    $line = $arg->value;
                }
                $glue = ' ';
                continue;
            }
            // Search groups: no space after "(" nor before ")".
            $line .= ($arg === ')' ? '' : $glue) . $arg;
            $glue = $arg === '(' ? '' : ' ';
        }
        $this->transport->write($line . "\r\n");

        $untagged = [];
        while (true) {
            $raw = $this->readResponse();
            if (str_starts_with($raw, '* ')) {
                $untagged[] = $this->parser->parse(substr($raw, 2));
                continue;
            }
            if (str_starts_with($raw, '+')) {
                // Unexpected continuation (should not happen): ignore.
                continue;
            }
            if (str_starts_with($raw, $tag . ' ')) {
                $rest = rtrim(substr($raw, strlen($tag) + 1));
                [$status, $text] = array_pad(explode(' ', $rest, 2), 2, '');
                $status = strtoupper($status);
                if ($status !== 'OK') {
                    throw new ImapException(sprintf('IMAP %s failed: %s', $this->describe($name), $this->clean($text)));
                }

                return new StatusResponse($status, $text, $untagged);
            }
            // Tagged answer for another command (should not happen): ignore.
        }
    }

    /**
     * Waits for changes in the selected folder with IDLE (RFC 2177), for at
     * most $seconds. Returns true as soon as the server announces a new
     * message count (EXISTS), false when the time is up.
     */
    public function idle(float $seconds): bool
    {
        $this->requireSelected();
        $tag = $this->nextTag();
        $this->transport->write($tag . " IDLE\r\n");
        $changed = false;
        while (true) {
            $raw = $this->readResponse();
            if (str_starts_with($raw, '+')) {
                break;
            }
            if (str_starts_with($raw, $tag . ' ')) {
                throw new ImapException('IMAP server refused IDLE: ' . $this->clean(substr($raw, strlen($tag) + 1)));
            }
            $changed = $changed || self::announcesChange($raw);
        }
        $deadline = microtime(true) + $seconds;
        while (!$changed && ($left = $deadline - microtime(true)) > 0) {
            if (!$this->transport->waitReadable(min($left, 30.0))) {
                continue;
            }
            $raw = $this->readResponse();
            if (preg_match('/^\* BYE\b/i', $raw)) {
                throw new ConnectionException('The IMAP server closed the connection.');
            }
            $changed = self::announcesChange($raw);
        }
        $this->transport->write("DONE\r\n");
        while (true) {
            $raw = $this->readResponse();
            if (str_starts_with($raw, $tag . ' ')) {
                if (!preg_match('/^' . $tag . ' OK/i', $raw)) {
                    throw new ImapException('IMAP IDLE failed: ' . $this->clean(substr($raw, strlen($tag) + 1)));
                }

                return $changed;
            }
            $changed = $changed || self::announcesChange($raw);
        }
    }

    private static function announcesChange(string $raw): bool
    {
        return preg_match('/^\* \d+ (EXISTS|RECENT)\b/i', $raw) === 1;
    }

    private function nextTag(): string
    {
        return 'E' . str_pad((string) ++$this->tagCounter, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Quotes a value as an IMAP string, or wraps it in a literal when quoting
     * is not possible.
     */
    public function astring(string $value): string|Literal
    {
        if (preg_match('/^[\x20-\x7e]*$/', $value) === 1 && strlen($value) < 1000) {
            return '"' . addcslashes($value, '"\\') . '"';
        }

        return new Literal($value);
    }

    /** Encodes and quotes a UTF-8 folder name. */
    public function mailbox(string $folder): string|Literal
    {
        return $this->astring(MailboxName::encode($folder));
    }

    /**
     * Compresses UIDs into an IMAP set: [1,2,3,7] => "1:3,7".
     *
     * @param list<int> $uids
     */
    public static function uidSet(array $uids): string
    {
        $uids = array_values(array_unique(array_map('intval', $uids)));
        sort($uids);
        $parts = [];
        $start = $prev = null;
        foreach ($uids as $uid) {
            if ($start === null) {
                $start = $prev = $uid;
                continue;
            }
            if ($uid === $prev + 1) {
                $prev = $uid;
                continue;
            }
            $parts[] = $start === $prev ? (string) $start : $start . ':' . $prev;
            $start = $prev = $uid;
        }
        if ($start !== null) {
            $parts[] = $start === $prev ? (string) $start : $start . ':' . $prev;
        }

        return implode(',', $parts);
    }

    private function authenticatePlain(string $username, string $password): void
    {
        $token = base64_encode("\0" . $username . "\0" . $password);
        if ($this->hasCapability('SASL-IR', false)) {
            $response = $this->command('AUTHENTICATE PLAIN', [$token]);
            $this->captureCapabilities($response->text);

            return;
        }
        $tag = $this->nextTag();
        $this->transport->write($tag . " AUTHENTICATE PLAIN\r\n");
        $this->waitForContinuation($tag);
        $this->transport->write($token . "\r\n");
        while (true) {
            $raw = $this->readResponse();
            if (str_starts_with($raw, $tag . ' ')) {
                if (!preg_match('/^' . $tag . ' OK/i', $raw)) {
                    throw new ImapException('IMAP authentication failed.');
                }
                $this->captureCapabilities($raw);

                return;
            }
            if (str_starts_with($raw, '* ')) {
                $this->captureCapabilities($raw);
            }
        }
    }

    private function waitForContinuation(string $tag): void
    {
        while (true) {
            $raw = $this->readResponse();
            if (str_starts_with($raw, '+')) {
                return;
            }
            if (str_starts_with($raw, $tag . ' ')) {
                throw new ImapException('IMAP server refused the command: ' . $this->clean(substr($raw, strlen($tag) + 1)));
            }
        }
    }

    private function refreshCapabilities(): void
    {
        $this->capabilities = ['__PENDING__'];
        $response = $this->command('CAPABILITY');
        $caps = [];
        foreach ($response->ofType('CAPABILITY') as $tokens) {
            foreach (array_slice($tokens, 1) as $cap) {
                if (is_string($cap)) {
                    $caps[] = strtoupper($cap);
                }
            }
        }
        $this->capabilities = $caps;
    }

    private function captureCapabilities(string $text): void
    {
        if (preg_match('/\[CAPABILITY ([^\]]+)\]/i', $text, $m)) {
            $this->capabilities = array_map('strtoupper', preg_split('/\s+/', trim($m[1])) ?: []);
        }
    }

    /**
     * Reads one complete response, literals included.
     */
    private function readResponse(): string
    {
        $raw = $this->transport->readLine();
        while (preg_match('/\{(\d+)\+?\}\r?\n$/', $raw, $m)) {
            // Allow MIME expansion of the 15 MB attachment limit.
            $bytes = (int) $m[1];
            if ($bytes > 32_000_000 - strlen($raw)) {
                $this->transport->close();
                throw new ConnectionException('IMAP response exceeds the safe read limit.');
            }
            $raw .= $this->transport->readBytes($bytes);
            $raw .= $this->transport->readLine();
        }

        return $raw;
    }

    private function requireSelected(): void
    {
        if ($this->selected === null) {
            throw new ImapException('No folder is open.');
        }
    }

    private function describe(string $command): string
    {
        // Never echo arguments: they may contain credentials.
        return strtok($command, ' ') === 'UID' ? $command : (string) strtok($command, ' ');
    }

    private function clean(string $text): string
    {
        $text = trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $text) ?? '');

        return mb_strimwidth($text, 0, 300, '…');
    }
}
