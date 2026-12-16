#!/usr/bin/env bash
# Builds the archive for shared hosting: the code plus vendor/ (no Composer
# needed on the server), without tests or development files.
# Construit l'archive pour hébergement mutualisé : le code avec vendor/.
#
#   scripts/build-archive.sh [version] [revision]   ->  dist/estafette-<version>.zip
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

git -C "$root" archive --format=tar --prefix=estafette/ "${2:-HEAD}" | tar -x -C "$work"
version="${1:-$(php -r 'require $argv[1]; echo Estafette\Application::VERSION;' "$work/estafette/src/Application.php")}"
(cd "$work/estafette" && composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --classmap-authoritative)
rm -rf "$work/estafette/tests" "$work/estafette/.github" "$work/estafette/scripts" "$work/estafette/docker" \
       "$work/estafette/Dockerfile" "$work/estafette/channel" "$work/estafette/phpunit.xml.dist" "$work/estafette/.gitattributes" "$work/estafette/.dockerignore"
# Development leftovers of the libraries are not needed on a server.
find "$work/estafette/vendor" -type d \( -name .git -o -name tests -o -name Tests \) -prune -exec rm -rf {} +
# A restrictive build umask must not prevent the hosting web user from reading the code.
chmod -R a+rX "$work/estafette"
mkdir -p "$root/dist"
rm -f "$root/dist/estafette-$version.zip"
(cd "$work" && zip -qr "$root/dist/estafette-$version.zip" estafette)
echo "dist/estafette-$version.zip"
