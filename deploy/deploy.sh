#!/usr/bin/env bash
# Uploads a CI-built artifact and switches the server to it. Usage: deploy.sh <artifact.tar.gz>
# Run from the repo root on the runner (docker needed). Env: DEPLOY_HOST DEPLOY_USER DEPLOY_PATH HEALTHCHECK_URL RELEASE
#
# Server layout under DEPLOY_PATH:
#   releases/<RELEASE>/   code + vendor + public/css
#   shared/               .env (create it once by hand), dbdata/
#   current -> releases/<RELEASE>
#
# shared/.env must set COMPOSE_PROJECT_NAME=blogy: compose runs from a different directory every
# release, and only a fixed project name keeps the container and network names (and the database) stable.
set -euo pipefail

artifact="${1:?artifact path}"
: "${DEPLOY_HOST:?}" "${DEPLOY_USER:?}" "${DEPLOY_PATH:?}" "${HEALTHCHECK_URL:?}" "${RELEASE:?}"

remote="$DEPLOY_USER@$DEPLOY_HOST"
keep_releases=3

ssh "$remote" "test -f '$DEPLOY_PATH/shared/.env'" \
  || { echo "Missing $DEPLOY_PATH/shared/.env on the server: create it first." >&2; exit 1; }

# The server never builds or pulls: the runner already has these images, and Docker Hub is slow from the VPS.
# An image whose id the server already has is skipped, so a release that changed nothing uploads nothing.
docker compose config --images | sort -u | while read -r image; do
  local_id="$(docker image inspect --format '{{.Id}}' "$image")"
  remote_id="$(ssh -n "$remote" "docker image inspect --format '{{.Id}}' '$image' 2>/dev/null" || true)"
  if [ "$local_id" = "$remote_id" ]; then
    echo "Image $image is already on the server."
    continue
  fi
  echo "Uploading image $image"
  docker save "$image" | gzip -1 | ssh "$remote" 'gunzip | docker load'
done

scp "$artifact" "$remote:$DEPLOY_PATH/release.tar.gz"

# Quoted heredoc: nothing expands here, the values reach the server as arguments. The script itself is
# the remote stdin, so every command that reads stdin below gets </dev/null or it would eat the rest of it.
ssh "$remote" bash -s -- "$DEPLOY_PATH" "$RELEASE" "$HEALTHCHECK_URL" "$keep_releases" <<'REMOTE'
set -euo pipefail
deploy_path="$1"; release="$2"; health_url="$3"; keep="$4"
release_dir="$deploy_path/releases/$release"
shared="$deploy_path/shared"

rollback() {
  echo "Deploy failed, bringing the containers back to the previous release." >&2
  if [ -L "$deploy_path/current" ]; then
    (cd "$deploy_path/current" && docker compose up -d --no-build </dev/null)
  fi
}

rm -rf "$release_dir"
mkdir -p "$release_dir" "$shared/dbdata"
tar -xzf "$deploy_path/release.tar.gz" -C "$release_dir"
rm "$deploy_path/release.tar.gz"

# State that must outlive a release lives in shared/ and is linked into the release.
ln -sfn "$shared/.env" "$release_dir/.env"
rm -rf "$release_dir/docker/mysql/dbdata" "$release_dir/public/uploads" "$release_dir/var"
ln -sfn "$shared/dbdata" "$release_dir/docker/mysql/dbdata"

# The php container mounts the release directory, so a symlink to a host path would dangle inside it.
# Uploads and var are real directories, copied from the release that is live now.
previous=""
if [ -L "$deploy_path/current" ]; then
  previous="$(readlink -f "$deploy_path/current")"
fi
for directory in public/uploads var; do
  if [ -n "$previous" ] && [ -d "$previous/$directory" ]; then
    cp -a "$previous/$directory" "$release_dir/$directory"
  else
    mkdir -p "$release_dir/$directory"
  fi
done

trap rollback ERR
cd "$release_dir"
docker compose up -d --no-build db php nginx scheduler </dev/null
docker compose exec -T php php bin/console.php migrate </dev/null
docker compose exec -T php php bin/console.php sitemap:generate </dev/null
curl -fsS --max-time 15 -o /dev/null "$health_url" </dev/null
trap - ERR

ln -sfn "$release_dir" "$deploy_path/current.new"
mv -T "$deploy_path/current.new" "$deploy_path/current"

cd "$deploy_path/releases"
ls -1t | tail -n +"$((keep + 1))" | xargs -r rm -rf
echo "Released $release"
REMOTE
