#!/usr/bin/env bash
# Run each archive's own updater in a temporary installation.
set -euo pipefail
old="$1"
new="$2"
root="$(cd "$(dirname "$0")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
unset ESTAFETTE_DOCKER ESTAFETTE_CONFIG ESTAFETTE_STORAGE
unzip -q "$root/dist/estafette-$old.zip" -d "$work"
cd "$work/estafette"
mkdir -p storage
echo '<?php return ["account"=>["email"=>"owner@example.org"],"access"=>"draft","updates"=>["check"=>false]];' > config.php
echo '<b>Signature Example</b>' > storage/signature.html
echo 'keep' > storage/probe
check() {
    test "$(php bin/estafette version)" = "estafette $1"
    php -r '
        require "vendor/autoload.php";
        $app = new Estafette\Application(Estafette\Config::load());
        $app->eventStore();
        $store = $app->oauthStore();
        if ($argv[1] === "init") $store->saveToken("probe", "access", "agent", "resource", "mail", "probe", 600);
        if (!$store->token("probe", "access")) exit(1);
    ' "$2"
    sha256sum -c "$work/state.sha256"
}
sha256sum config.php storage/signature.html storage/probe > "$work/state.sha256"
check "$old" init
php -r '
    require "vendor/autoload.php";
    $zip = $argv[1];
    $updater = new Estafette\Update\Updater(getcwd(), getcwd()."/storage", Estafette\Application::VERSION,
        static fn ($url, $dest) => copy($zip, $dest));
    $updater->install(["version"=>$argv[2], "zip"=>"local", "sha256"=>hash_file("sha256", $zip), "sha256_url"=>null]);
' "$root/dist/estafette-$new.zip" "$new"
check "$new" upgraded
php bin/estafette signature-preview > "$work/preview.eml"
php -r '
    require "vendor/autoload.php";
    $mail = Estafette\Mail\MessageParser::parse(file_get_contents($argv[1]));
    foreach ([$mail->getHtmlContent(), $mail->getTextContent()] as $body) {
        if (substr_count((string) $body, "Signature Example") !== 1) exit(1);
    }
    (new Estafette\Update\Updater(getcwd(), getcwd()."/storage", Estafette\Application::VERSION))->restore();
' "$work/preview.eml"
check "$old" restored
echo "Verified $old -> $new -> $old"
