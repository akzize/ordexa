#!/usr/bin/env bash
# Activates a release on the server. Run by .github/workflows/deploy.yml over SSH,
# or by hand. Layout under <deploy_root>:
#   releases/<id>/   unpacked artifacts (newest 5 kept)
#   shared/.env      production configuration (never in git or the artifact)
#   shared/storage/  private files, backups, logs, framework caches
#   current          symlink to the live release; the webroot must be current/public
#
# Usage: release.sh <deploy_root> <artifact.tar.gz> <release_id> [php_binary] [base_url]
# With base_url set, <base_url>/up must answer after the switch or the previous
# release is restored. Migrations are not rolled back, so each migration must stay
# compatible with the previous release (docs/operations.md).
set -euo pipefail

root=${1:?deploy root required}
artifact=${2:?artifact path required}
id=${3:?release id required}
php=${4:-php}
base_url=${5:-}

[[ $id =~ ^[A-Za-z0-9._-]+$ ]] || { echo "Invalid release id: $id" >&2; exit 1; }

releases="$root/releases"
shared="$root/shared"
release="$releases/$id"

[[ -f "$shared/.env" ]] || { echo "Missing $shared/.env; create it before the first deploy." >&2; exit 1; }
[[ ! -e "$release" ]] || { echo "Release $id already exists." >&2; exit 1; }

mkdir -p "$releases" \
    "$shared/storage/app/private" "$shared/storage/app/backups" \
    "$shared/storage/framework/cache/data" "$shared/storage/framework/sessions" \
    "$shared/storage/framework/views" "$shared/storage/logs"

mkdir "$release"
tar -xzf "$artifact" -C "$release"
ln -s "$shared/.env" "$release/.env"
rm -rf "$release/storage"
ln -s "$shared/storage" "$release/storage"

cd "$release"
"$php" artisan migrate --force --no-interaction
"$php" artisan optimize --no-interaction

switch_to() {
    ln -sfn "$1" "$root/current.next"
    mv -Tf "$root/current.next" "$root/current" # rename(2) is atomic
}

previous=$(readlink "$root/current" 2>/dev/null || true)
switch_to "$release"

if [[ -n $base_url ]] && ! curl -fsS --max-time 20 -o /dev/null "$base_url/up"; then
    echo "Smoke test failed for $base_url/up." >&2
    if [[ -n $previous ]]; then
        switch_to "$previous"
        echo "Rolled back to $(basename "$previous")." >&2
    fi
    exit 1
fi

# Keep the five newest releases (the live one is always among them).
find "$releases" -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\n' \
    | sort -rn | tail -n +6 | cut -d' ' -f2- | xargs -r rm -rf

rm -f "$artifact"
echo "Release $id is live."
