#!/usr/bin/env bash
# Run each archive's own updater in a temporary installation.
set -euo pipefail
old="$1"
new="$2"
profile="${3:-draft}"
case "$profile" in
    draft|web-approval) ;;
    *) echo "Expected draft or web-approval" >&2; exit 2 ;;
esac
root="$(cd "$(dirname "$0")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
unset ESTAFETTE_DOCKER ESTAFETTE_CONFIG ESTAFETTE_STORAGE
unzip -q "$root/dist/estafette-$old.zip" -d "$work"
cd "$work/estafette"
mkdir -p storage
echo '<?php return ["account"=>["email"=>"owner@example.org"],"access"=>"draft","updates"=>["check"=>false]];' > config.php
if [[ "$profile" == web-approval ]]; then
    echo '<?php return ["account"=>["email"=>"owner@example.org"],"access"=>"delete","delivery"=>["require_approval"=>true],"updates"=>["check"=>false]];' > config.php
fi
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
        if ($argv[2] !== "web-approval") exit(0);
        if ($argv[1] === "init") {
            $store->limitConnection("probe", "send");
            foreach (["approved", "pending"] as $key) {
                if ($store->claimApproval("probe", $key, "digest", "example") !== "pending") exit(1);
                if ($key === "approved" && !$store->decide($store->pendingApprovals()[0]["id"], true)) exit(1);
            }
        } elseif ($argv[1] === "upgraded") {
            $agent = new Estafette\Application($app->config(), "probe");
            if ($app->access() !== "draft" || !$app->canTrash() || !$app->legacyApproval()) exit(1);
            if ($agent->access() !== "draft" || $agent->canTrash()) exit(1);
            $db = new PDO("sqlite:storage/estafette.sqlite");
            $tables = $db->query("SELECT name FROM sqlite_master")->fetchAll(PDO::FETCH_COLUMN);
            if (in_array("approvals", $tables, true)) exit(1);
        } else {
            if ($store->pendingApprovals() !== [] || $store->connectionAccess("probe") !== "send") exit(1);
            // An old grant must not survive the round trip, even with the same operation key.
            if ($store->claimApproval("probe", "approved", "digest", "example") !== "pending") exit(1);
        }
    ' "$2" "$profile"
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
