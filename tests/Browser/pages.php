<?php

declare(strict_types=1);

use Estafette\Application;
use Estafette\Config;
use Estafette\Http\Request;
use Estafette\OAuth\ConsentPage;
use Estafette\Settings\SettingsPage;
use Estafette\Setup\ConfigWriter;
use Estafette\Setup\Installer;
use Estafette\Ui\Lang;
use Estafette\Update\ReleaseChecker;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// Generate offline documents in a private, disposable directory owned by the test.
if (PHP_SAPI !== 'cli' || !isset($argv[1]) || !is_dir($argv[1])) {
    exit(1);
}
$illustrations = ($argv[2] ?? '') === '--illustrations';
foreach (['fr', 'en'] as $lang) {
    $fr = $lang === 'fr';
    $dir = $argv[1] . '/' . $lang;
    $path = $dir . '/config.php';
    $storage = $dir . '/storage';
    if (!mkdir($storage, 0700, true)) {
        exit(1);
    }
    $url = 'https://estafette.example.com';
    $request = static fn (string $route, string $cookie = '', array $query = []) =>
        new Request('GET', $route, ['Cookie' => $cookie], ['lang' => $lang] + $query);
    $save = static fn ($page, $response) => file_put_contents("$dir/$page.html", $response->body);
    $setup = new Installer($path, $storage, static fn () => null, null, static fn () => [993 => true, 465 => true, 587 => true]);
    $save('setup', $setup->handle($request('/setup'), $url));
    $save('done', (new ReflectionMethod($setup, 'done'))->invoke($setup, Lang::detect($request('/setup')), "$url/mcp", 'mail.example.com', 'draft'));

    ConfigWriter::write($path, [
        'account' => ['email' => 'camille@example.com', 'name' => 'Camille'],
        'imap' => ['host' => 'mail.example.com', 'username' => 'camille@example.com'],
        'access' => 'send', 'language' => $lang, 'public_url' => $url, 'storage_path' => $storage,
        'delivery' => ['require_approval' => true, 'allowed_recipients' => ['@example.org']],
    ]);
    $app = new Application(Config::load($path));
    $consent = new ConsentPage('camille@example.com', 'send', $lang, $app->deliveryPolicy());
    $save('consent', $consent->consent(['name' => 'Agent'], 'https://example.org/callback', []));
    $pass = bin2hex(random_bytes(16));
    $app->ownerPassword()->set($pass);
    $offline = new ReleaseChecker(Application::VERSION, $storage, static fn () => ['status' => 503, 'body' => '']);
    $page = new SettingsPage($app, $path, static fn () => null, $offline);
    $save('login', $page->handle($request('/settings')));
    $response = $page->handle(new Request('POST', '/settings', [], [], ['action' => 'login', 'password' => $pass]));
    $cookie = explode(';', $response->headers['Set-Cookie'])[0];
    $save('empty', $page->handle($request('/settings', $cookie)));
    $store = $app->oauthStore();
    $store->saveClient('agent', null, 'Agent', ['https://example.org/callback'], 'none', 'test');
    $store->saveToken('demo', 'access', 'agent', 'resource', 'mail', 'session', 300);
    if ($illustrations) {
        $store->claimApproval('session', 'quote', 'quote-preview', json_encode([
            'from' => 'camille@example.com', 'to' => ['alex@example.org'], 'cc' => [], 'bcc' => [],
            'subject' => $fr ? 'Re : Devis du 12 juin' : 'Re: June 12 quote',
            'text' => $fr
                ? "Bonjour Alex,\n\nMerci pour le devis. Pourrais-je avoir une semaine de plus pour vous donner ma réponse ?\n\nCamille"
                : "Hi Alex,\n\nThanks for the quote. Could I have one more week to make a decision?\n\nCamille",
            'html' => '', 'attachments' => [],
        ], JSON_THROW_ON_ERROR));
        $save('quote', $page->handle($request('/settings', $cookie)));
        $store->decide($store->pendingApprovals()[0]['id'], false);
    }
    $store->claimApproval('session', 'test', 'digest', json_encode([
        'from' => 'camille@example.com', 'to' => ['alex@example.org'], 'cc' => [], 'bcc' => ['archive@example.org'],
        'subject' => $fr ? 'Point de jeudi' : 'Thursday meeting',
        'text' => !$illustrations ? str_repeat('Test ', 50) : ($fr
            ? "Bonjour Alex,\n\nVoici l’ordre du jour pour jeudi. Le dossier est aussi disponible en ligne.\n\nCamille"
            : "Hi Alex,\n\nHere is the agenda for Thursday. You can also find the files online.\n\nCamille"),
        'html' => '<a href="https://example.org/agenda">Agenda</a>',
        'attachments' => [['name' => $illustrations ? 'Agenda.pdf' : str_repeat('a', 100) . '.pdf', 'type' => 'application/pdf', 'bytes' => 24800]],
    ], JSON_THROW_ON_ERROR));
    file_put_contents($storage . '/signature.html', '<strong>Camille</strong><br>' . ($fr ? 'Atelier Exemple' : 'Example Studio') . '<br>camille@example.com');
    $save('settings', $page->handle($request('/settings', $cookie)));
    $save('expired', $page->handle(new Request('POST', '/settings', [], [], ['action' => 'sending'])));
    $events = $app->eventStore();
    $events->watcherSeen('error', true, 'private detail');
    $save('failure', $page->handle($request('/settings', $cookie)));
    $events->watcherSeen('poll');
    $events->saveState(\Estafette\Events\MailEvents::watchKey('INBOX'), 1, 1);
    $events->saveSubscription('demo', 'agent', 'https://example.org/hook', 'mail', '{}', 'INBOX', bin2hex(random_bytes(16)), time() + 300);
    $save('active', $page->handle($request('/settings', $cookie)));
    $save('saved', $page->handle($request('/settings', $cookie, ['saved' => 'access'])));
    touch($storage . '/' . SettingsPage::RESET_FILE);
    $save('reset', $page->handle($request('/settings')));
}
