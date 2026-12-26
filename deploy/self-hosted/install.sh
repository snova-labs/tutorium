#!/usr/bin/env bash
#
# Install Tutorium on this machine. One command, as the issue asked for:
#
#   ./install.sh --academy "Sunrise Academy" --owner "Asha Patel" --email asha@sunrise.example
#
# Writes .env (generating the three secrets nobody should have to think about), pulls the images
# and starts the stack. The migrate container creates the database schema and the first academy,
# and prints the owner's password once if you did not set one.
#
# Safe to run twice: an existing .env is never overwritten, and the first academy is created once.
set -euo pipefail

cd "$(dirname "$0")"

TAG_DEFAULT="v1.0.0"
academy=""
owner=""
email=""
tag=""
port=""
url=""

usage() {
  cat <<'USAGE'
Usage: ./install.sh [options]

  --academy NAME    The school's name, as people should see it
  --owner NAME      Who gets the first sign-in
  --email ADDRESS   Their email address; this is the username they sign in with
  --url URL         Public address, e.g. https://school.example.com
  --port PORT       Host port to publish (default 8080)
  --tag TAG         Release to install (default: the newest this script knows about)
  -h, --help        This text

Anything you leave out can be filled into .env afterwards; the stack will not start until
APP_URL and the generated secrets are in place, and install.sh generates the secrets.
USAGE
}

while [ $# -gt 0 ]; do
  case "$1" in
    --academy) academy="${2:?--academy needs a name}"; shift 2 ;;
    --owner) owner="${2:?--owner needs a name}"; shift 2 ;;
    --email) email="${2:?--email needs an address}"; shift 2 ;;
    --url) url="${2:?--url needs an address}"; shift 2 ;;
    --port) port="${2:?--port needs a number}"; shift 2 ;;
    --tag) tag="${2:?--tag needs a release}"; shift 2 ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Unknown option: $1" >&2; usage >&2; exit 2 ;;
  esac
done

for tool in docker openssl; do
  command -v "$tool" >/dev/null 2>&1 || { echo "Need $tool on PATH." >&2; exit 1; }
done
docker compose version >/dev/null 2>&1 || { echo "Need the docker compose plugin (docker compose version)." >&2; exit 1; }

# Values with a space or a '#' have to be quoted or the rest of the line is a comment to Compose.
# Everything else is left bare, because a quoted password is harder to copy out of a file by eye.
set_var() {
  local name="$1" value="$2" file=".env"
  case "$value" in
    *\ *|*\#*) value="\"${value//\"/\\\"}\"" ;;
  esac
  if grep -q "^${name}=" "$file"; then
    awk -v n="$name" -v v="$value" 'BEGIN{FS=OFS="="} $1==n {print n "=" v; next} {print}' "$file" > "$file.tmp"
    mv "$file.tmp" "$file"
  else
    printf '%s=%s\n' "$name" "$value" >> "$file"
  fi
}

if [ -f .env ]; then
  # Never clobbered: it holds APP_KEY, and losing that loses every encrypted column in the
  # database. Re-running the script to restart or repair a stack is a normal thing to do.
  echo "Found .env — keeping it as it is."
else
  echo "Writing .env"
  cp .env.example .env
  set_var APP_KEY "base64:$(openssl rand -base64 32)"
  set_var DB_PASSWORD "$(openssl rand -hex 24)"
  set_var DB_ROOT_PASSWORD "$(openssl rand -hex 24)"
  set_var IMAGE_TAG "${tag:-$TAG_DEFAULT}"

  # `set -e` and `[ -n "$x" ] && cmd` do not mix: when the test fails the whole && is false, and
  # the script exits. Written out so that an empty flag simply means "leave the example value".
  if [ -n "$academy" ]; then set_var ACADEMY_NAME "$academy"; fi
  if [ -n "$owner" ]; then set_var OWNER_NAME "$owner"; fi
  if [ -n "$email" ]; then set_var OWNER_EMAIL "$email"; fi
  if [ -n "$url" ]; then set_var APP_URL "$url"; fi
  if [ -n "$port" ]; then set_var PORT "$port"; fi
fi

# A tag passed on a re-run still applies: that is how you install a specific release onto a machine
# whose .env already exists.
if [ -n "$tag" ]; then set_var IMAGE_TAG "$tag"; fi

echo "Pulling images"
docker compose pull --quiet

echo "Starting"
docker compose up -d

cat <<'DONE'

Installed. What happens next:

  docker compose logs -f migrate    the schema, the first academy, and the owner's password
                                    if you did not choose one — printed once, only here
  docker compose ps                 everything should read healthy within a minute or two

Then put your reverse proxy in front of the published port, and install your licence:
docs/SELF-HOSTED.md explains both, and `docker compose exec app php artisan platform:verify`
tells you what is still missing.
DONE
