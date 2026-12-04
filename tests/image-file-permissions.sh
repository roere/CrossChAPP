#!/usr/bin/env bash
set -euo pipefail

ROOT=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
TEST_DIR=$(mktemp -d "$ROOT/tests/.crosschapp-image-check-XXXXXX")
CONTEXT="$TEST_DIR/context"
IMAGE="crosschapp-image-permissions-$$"
CONTAINER="crosschapp-image-permissions-$$"

cleanup() {
    docker rm -f "$CONTAINER" >/dev/null 2>&1 || true
    docker image rm "$IMAGE" >/dev/null 2>&1 || true
    [[ "$TEST_DIR" == "$ROOT"/tests/.crosschapp-image-check-* ]] && rm -rf -- "$TEST_DIR"
}
trap cleanup EXIT

mkdir -p "$CONTEXT"
cp "$ROOT/Dockerfile" "$ROOT/composer.json" "$ROOT/composer.lock" "$CONTEXT/"
cp -R "$ROOT/app" "$ROOT/docker" "$CONTEXT/"
# Reproduce a root checkout with umask 077 without changing the working tree.
chmod -R u=rwX,go= "$CONTEXT/app"
docker build --tag "$IMAGE" "$CONTEXT"

# No application database, published ports or external network access are needed.
docker run --detach --name "$CONTAINER" --network none --tmpfs /var/www/data \
    -e CROSSCHAPP_DB_DRIVER=sqlite \
    -e CROSSCHAPP_DB_PATH=/var/www/data/health-probe.sqlite \
    -e CROSSCHAPP_DISABLE_EXTERNAL_HTTP=1 \
    "$IMAGE" sh /usr/local/bin/bni-dach-entrypoint

docker exec --user www-data "$CONTAINER" php -r '
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("/var/www/html", FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!$file->isReadable()) throw new RuntimeException("Unreadable application file: " . $file->getPathname());
    }
    new PDO("sqlite:" . getenv("CROSSCHAPP_DB_PATH"));
    echo "PASS application files readable by www-data after restrictive checkout\n";
'

for attempt in {1..40}; do
    if docker exec --user www-data "$CONTAINER" php -r '
        $body = @file_get_contents("http://127.0.0.1/api/health.php");
        $status = (string) ($http_response_header[0] ?? "");
        if (!str_contains($status, " 200 ") || json_decode((string) $body, true) !== ["ok" => true]) exit(1);
        $css = @file_get_contents("http://127.0.0.1/assets/app.css");
        if (!is_string($css) || !str_contains($css, ".guide-intro-video")) exit(1);
        echo "PASS Apache health JSON and CSS served after restrictive checkout\n";
    '; then
        exit 0
    fi
    sleep .25
done

docker logs --tail=50 "$CONTAINER" >&2 || true
printf 'Health/CSS check failed after restrictive checkout.\n' >&2
exit 1
