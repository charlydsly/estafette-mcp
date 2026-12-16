#!/usr/bin/env bash
# Test the production archive in isolation, without the checkout's vendor/.
set -euo pipefail

version="${1:?Usage: verify-archive.sh VERSION}"
root="$(cd "$(dirname "$0")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
unzip -q "$root/dist/estafette-$version.zip" -d "$work"
cd "$work/estafette"
for path in config.php storage tests vendor/phpunit .git .env; do
    if [[ -e "$path" ]]; then
        echo "Unexpected archive entry: $path" >&2
        exit 1
    fi
done
for path in public/index.php public/.htaccess vendor/autoload.php; do
    test -s "$path"
done
actual="$(php bin/estafette version)"
if [[ "$actual" != "estafette $version" ]]; then
    echo "Expected estafette $version, got $actual" >&2
    exit 1
fi
php -r '
    require "vendor/autoload.php";
    $app = new Estafette\Application(Estafette\Config::fromArray(["access" => "read"]));
    foreach ($app->tools() as $tool) {
        json_encode($tool->inputSchema(), JSON_THROW_ON_ERROR);
    }
'
echo "$actual archive verified"
