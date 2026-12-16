<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Events\EventStore;
use Estafette\Events\MailEvents;
use Estafette\Mcp\JsonRpcError;
use Estafette\OAuth\Store;
use Estafette\Tests\Support\FakeWebhooks;
use PHPUnit\Framework\TestCase;

final class MailEventsTest extends TestCase
{
    private const URL = 'https://hooks.example.org/estafette';

    private string $dir;
    private EventStore $store;
    private FakeWebhooks $webhooks;
    private MailEvents $events;
    private string $secret;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/estafette-events-' . bin2hex(random_bytes(4));
        $this->store = new EventStore($this->dir . '/estafette.sqlite');
        $auth = new Store($this->dir . '/estafette.sqlite');
        foreach (['client-a', 'client-b'] as $client) {
            $auth->saveToken(bin2hex(random_bytes(32)), 'access', $client, 'https://example.org/mcp', 'mail', $client, 3600);
        }
        $this->webhooks = new FakeWebhooks();
        $this->events = new MailEvents($this->store, ['INBOX', 'Clients'], $this->webhooks);
        $this->secret = 'whsec_' . base64_encode(random_bytes(32));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->dir);
    }

    private function mail(int $uid, string $folder = 'INBOX'): array
    {
        return [
            'folder' => $folder,
            'uid' => $uid,
            'message_id' => "<m$uid@example.com>",
            'from' => ['name' => 'Camille Exemple', 'email' => 'camille@example.com'],
            'to' => [['name' => null, 'email' => 'you@example.com']],
            'subject' => "Message $uid",
            'date' => '2026-12-10T10:00:00+01:00',
            'has_attachments' => false,
            'size' => 1234,
        ];
    }

    private function subscribe(array $extra = [], string $principal = 'client-a'): array
    {
        return $this->events->subscribe($principal, $extra + [
            'name' => 'mail.received',
            'arguments' => [],
            'delivery' => ['mode' => 'webhook', 'url' => self::URL, 'secret' => $this->secret],
            'cursor' => null,
        ]);
    }

    private static function code(callable $call): int
    {
        try {
            $call();
        } catch (JsonRpcError $e) {
            return $e->getCode();
        }
        self::fail('Expected a JSON-RPC error');
    }

    public function testFailureDuringSecondDeliveryRollsBackEventAndCursor(): void
    {
        $this->subscribe();
        $this->subscribe([], 'client-b');
        $this->store->saveState('inbox', 7, 9);
        $db = new \PDO('sqlite:' . $this->dir . '/estafette.sqlite');
        $db->exec("CREATE TRIGGER interrupt BEFORE INSERT ON event_deliveries
            WHEN (SELECT COUNT(*) FROM event_deliveries) = 1
            BEGIN SELECT RAISE(ABORT, 'interrupted'); END");
        try {
            $this->events->record('inbox', 7, $this->mail(10), checkpoint: true);
            self::fail('Expected interruption');
        } catch (\PDOException $e) {
            self::assertStringContainsString('interrupted', $e->getMessage());
        }
        self::assertSame(0, $this->store->latestSeq());
        self::assertSame(9, $this->store->state('inbox')['last_uid']);
        self::assertSame([], $this->store->dueDeliveries());
        $db->exec('DROP TRIGGER interrupt');
        self::assertSame(1, $this->events->record('inbox', 7, $this->mail(10), checkpoint: true));
        self::assertNull($this->events->record('inbox', 7, $this->mail(10), checkpoint: true));
        self::assertSame(10, $this->store->state('inbox')['last_uid']);
        self::assertCount(2, $this->store->dueDeliveries());
    }

    public function testSubscriptionReplaysMoreThanOnePageAndRejectsBadCursorAtomically(): void
    {
        for ($uid = 1; $uid <= 105; ++$uid) {
            $this->events->record('inbox', 7, $this->mail($uid));
        }
        self::assertSame(-32602, self::code(fn () => $this->subscribe(['cursor' => 'c106'])));
        self::assertSame([], $this->store->subscriptions());
        $this->subscribe(['cursor' => 'c0']);
        self::assertCount(105, $this->store->dueDeliveries(200));
    }

    public function testListDescribesTheEvent(): void
    {
        $event = $this->events->list()['events'][0];
        self::assertSame('mail.received', $event['name']);
        self::assertSame(['poll', 'webhook'], $event['delivery']);
        self::assertSame(['INBOX', 'Clients'], $event['inputSchema']['properties']['folder']['enum']);
    }

    public function testPollFromNowThenFromTheCursor(): void
    {
        $first = $this->events->poll(['name' => 'mail.received', 'arguments' => [], 'cursor' => null]);
        self::assertSame([], $first['events']);
        self::assertSame('c0', $first['cursor']);

        $this->events->record('inbox', 7, $this->mail(10));
        $this->events->record('clients', 7, $this->mail(3, 'Clients'));
        $this->events->record('inbox', 7, $this->mail(11));
        self::assertNull($this->events->record('inbox', 7, $this->mail(11)), 'the same email is recorded once');

        $next = $this->events->poll(['name' => 'mail.received', 'arguments' => ['folder' => 'inbox'], 'cursor' => $first['cursor'], 'maxEvents' => 1]);
        self::assertCount(1, $next['events']);
        self::assertTrue($next['hasMore']);
        self::assertSame(10, $next['events'][0]['data']['uid']);
        self::assertMatchesRegularExpression('/^mail_[0-9a-f]{32}$/', $next['events'][0]['eventId']);
        self::assertArrayNotHasKey('cursor', $next['events'][0]);

        $rest = $this->events->poll(['name' => 'mail.received', 'arguments' => [], 'cursor' => $next['cursor']]);
        self::assertSame([11], array_map(static fn (array $e): int => $e['data']['uid'], $rest['events']));
        self::assertFalse($rest['hasMore']);
        self::assertFalse($rest['truncated']);

        // Quiet period: the cursor still moves forward.
        $quiet = $this->events->poll(['name' => 'mail.received', 'arguments' => [], 'cursor' => $rest['cursor']]);
        self::assertSame([], $quiet['events']);
        self::assertSame($rest['cursor'], $quiet['cursor']);
    }

    public function testRejectsBadRequests(): void
    {
        self::assertSame(-32023, self::code(fn () => $this->events->poll(['name' => 'mail.sent'])));
        self::assertSame(-32602, self::code(fn () => $this->events->poll(['name' => 'mail.received', 'arguments' => ['folder' => 'Spam']])));
        self::assertSame(-32602, self::code(fn () => $this->events->poll(['name' => 'mail.received', 'cursor' => 'nope'])));
        self::assertSame(-32602, self::code(fn () => $this->events->poll(['name' => 'mail.received', 'cursor' => 'c99'])));
        self::assertSame(-32024, self::code(fn () => $this->events->subscribe(null, ['name' => 'mail.received'])));
        self::assertSame(-32602, self::code(fn () => $this->subscribe(['delivery' => ['mode' => 'webhook', 'url' => self::URL, 'secret' => 'whsec_short']])));
        self::assertSame(-32602, self::code(fn () => $this->subscribe(['delivery' => ['mode' => 'webhook', 'url' => 'http://hooks.example.org/', 'secret' => $this->secret]])));
        self::assertSame(-32026, self::code(fn () => $this->subscribe(['delivery' => ['mode' => 'push']])));
    }

    public function testSubscribeVerifiesTheEndpointOnce(): void
    {
        $result = $this->subscribe(['ttlMs' => 3_600_000]);
        self::assertMatchesRegularExpression('/^sub_[0-9a-f]{32}$/', $result['id']);
        self::assertSame('c0', $result['cursor']);
        self::assertFalse($result['truncated']);
        $expires = strtotime($result['refreshBefore']);
        self::assertEqualsWithDelta(time() + 3600, $expires, 5);

        self::assertCount(1, $this->webhooks->requests);
        $verification = $this->webhooks->requests[0];
        self::assertSame('verification', json_decode($verification['body'], true)['type']);
        self::assertSame($result['id'], $verification['headers']['X-MCP-Subscription-Id']);

        // A refresh keeps the same id and does not verify again.
        self::assertSame($result['id'], $this->subscribe()['id']);
        self::assertCount(1, $this->webhooks->requests);
        // Another agent gets its own subscription and its own verification.
        self::assertNotSame($result['id'], $this->subscribe([], 'client-b')['id']);
        self::assertCount(2, $this->webhooks->requests);
    }

    public function testAnEndpointThatDoesNotEchoTheChallengeIsRefused(): void
    {
        $this->webhooks->echoChallenge = false;
        try {
            $this->subscribe();
            self::fail('Expected CallbackEndpointError');
        } catch (JsonRpcError $e) {
            self::assertSame(-32027, $e->getCode());
            self::assertSame('challenge_failed', $e->data['reason']);
        }
        self::assertSame([], $this->store->subscriptions());
    }

    public function testDeliversSignedWebhooksAndRetries(): void
    {
        $subscription = $this->subscribe();
        $this->events->record('inbox', 7, $this->mail(10));
        $this->events->record('clients', 7, $this->mail(2, 'Clients'));

        self::assertSame(1, $this->events->deliverDue());
        $request = end($this->webhooks->requests);
        $body = json_decode($request['body'], true);
        self::assertSame('mail.received', $body['name']);
        self::assertSame(10, $body['data']['uid']);
        self::assertSame('c1', $body['cursor']);
        self::assertSame($body['eventId'], $request['headers']['webhook-id']);

        // Standard Webhooks signature, checked the way a receiver does.
        $key = base64_decode(substr($this->secret, 6));
        $signed = $request['headers']['webhook-id'] . '.' . $request['headers']['webhook-timestamp'] . '.' . $request['body'];
        self::assertSame('v1,' . base64_encode(hash_hmac('sha256', $signed, $key, true)), $request['headers']['webhook-signature']);

        // Failure, then retry later; the cursor waits for the undelivered event.
        $this->webhooks->script = [503];
        $this->events->record('inbox', 7, $this->mail(11));
        self::assertSame(0, $this->events->deliverDue());
        self::assertSame('c2', $this->subscribe()['cursor'], 'watermark stays before the pending event');
        self::assertSame(0, $this->events->deliverDue(), 'not due yet');
        self::assertEquals(['pending' => 1, 'delivered' => 1], $this->store->deliveryCounts());
        self::assertSame($subscription['id'], $this->subscribe()['id']);
    }

    public function testGoneEndpointsAreNotRetried(): void
    {
        $this->subscribe();
        $this->webhooks->script = [410];
        $this->events->record('inbox', 7, $this->mail(10));
        $this->events->deliverDue();
        self::assertSame(['failed' => 1], $this->store->deliveryCounts());
    }

    public function testSubscribeWithACursorReplaysMissedEvents(): void
    {
        $this->events->record('inbox', 7, $this->mail(10));
        $this->events->record('inbox', 7, $this->mail(11));
        $result = $this->subscribe(['cursor' => 'c1']);
        self::assertSame('c1', $result['cursor']);
        self::assertSame(1, $this->events->deliverDue());
        self::assertSame([11], array_map(static fn (array $e): int => $e['data']['uid'], $this->webhooks->events()));
        self::assertSame('c2', $this->subscribe(['cursor' => 'c1'])['cursor'], 'already delivered events are not sent again');
        self::assertSame(0, $this->events->deliverDue());
    }

    public function testSevenDaysOfHourlyEventsAcrossPruningAndPagination(): void
    {
        $now = time();
        for ($hour = 170; $hour > 0; --$hour) {
            $this->store->addEvent("hour-$hour", MailEvents::NAME, 'inbox', $now - 3600 * $hour + 60, ['uid' => 171 - $hour]);
        }
        $this->store->prune();
        $cursor = 'c0';
        $uids = [];
        do {
            $page = $this->events->poll(['name' => MailEvents::NAME, 'cursor' => $cursor, 'maxEvents' => 17]);
            self::assertSame($cursor === 'c0', $page['truncated']);
            array_push($uids, ...array_column(array_column($page['events'], 'data'), 'uid'));
            $cursor = $page['cursor'];
        } while ($page['hasMore']);
        self::assertSame(range(3, 170), $uids);
        self::assertTrue($this->subscribe(['cursor' => 'c0'])['truncated']);
        self::assertSame(168, $this->events->deliverDue(200));
    }

    public function testReplayBeyondOnePageSurvivesRestartAndRefresh(): void
    {
        for ($uid = 1; $uid <= 225; ++$uid) {
            $this->events->record('inbox', 7, $this->mail($uid));
        }
        $this->events->record('clients', 7, $this->mail(1, 'Clients'));
        $this->subscribe(['cursor' => 'c0']);
        self::assertSame(50, $this->events->deliverDue());
        $this->events = new MailEvents(new EventStore($this->dir . '/estafette.sqlite'), ['INBOX'], $this->webhooks);
        self::assertSame('c50', $this->subscribe(['cursor' => 'c0'])['cursor']);
        self::assertSame(175, $this->events->deliverDue(300));
        self::assertSame(range(1, 225), array_column(array_column($this->webhooks->events(), 'data'), 'uid'));
    }

    public function testFailedEnqueueRollsBackEventAndAllRecipients(): void
    {
        $this->subscribe();
        $this->subscribe([], 'client-b');
        $db = new \PDO('sqlite:' . $this->dir . '/estafette.sqlite');
        $db->exec("CREATE TRIGGER interrupt BEFORE INSERT ON event_deliveries
            WHEN (SELECT count(*) FROM event_deliveries) = 1 BEGIN SELECT RAISE(ABORT, 'interrupted'); END");
        try {
            $this->events->record('inbox', 7, $this->mail(10));
            self::fail('Expected queue interruption');
        } catch (\PDOException $e) {
            self::assertStringContainsString('interrupted', $e->getMessage());
        }
        self::assertSame(0, $this->store->latestSeq());
        self::assertSame([], $this->store->deliveryCounts());
        $db->exec('DROP TRIGGER interrupt');
        self::assertSame(1, $this->events->record('inbox', 7, $this->mail(10)));
        self::assertNull($this->events->record('inbox', 7, $this->mail(10)));
        self::assertSame(2, $this->events->deliverDue());
    }

    public function testInvalidCursorDoesNotCreateSubscription(): void
    {
        self::assertSame(-32602, self::code(fn () => $this->subscribe(['cursor' => 'c1'])));
        self::assertSame([], $this->store->subscriptions());
        self::assertSame([], $this->webhooks->requests);
    }

    public function testWebhookCursorWaitsForEarlierRetry(): void
    {
        $this->subscribe();
        $this->events->record('inbox', 7, $this->mail(10));
        $this->events->record('inbox', 7, $this->mail(11));
        $this->webhooks->script = [503, 200];
        self::assertSame(1, $this->events->deliverDue());
        self::assertSame('c0', $this->webhooks->events()[1]['cursor']);
    }

    public function testUnsubscribeIsIdempotent(): void
    {
        $this->subscribe();
        $params = ['name' => 'mail.received', 'arguments' => [], 'delivery' => ['url' => self::URL]];
        self::assertSame([], $this->events->unsubscribe('client-a', $params));
        self::assertSame([], $this->store->subscriptions());
        self::assertSame([], $this->events->unsubscribe('client-a', $params));
    }

    public function testRevokingAnAgentRemovesItsSubscriptions(): void
    {
        $this->subscribe();
        $this->subscribe([], 'client-b');
        self::assertSame(1, $this->store->deleteSubscriptionsOf('client-a'));
        self::assertCount(1, $this->store->subscriptions());
        self::assertFalse($this->store->isVerified('client-a', self::URL));
    }
}
