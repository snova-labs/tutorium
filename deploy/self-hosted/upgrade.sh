#!/usr/bin/env bash
#
# Upgrade this install to a newer release, or put it back:
#
#   ./upgrade.sh v1.5.0       upgrade
#   ./upgrade.sh              upgrade to the tag already in .env (after editing it by hand)
#   ./upgrade.sh --rollback   back to the tag this install came from
#
# The tag you were running is written to .env BEFORE anything is pulled, so a rollback does not
# depend on remembering, on the upgrade having got far enough to log anything, or on the database
# having survived. The container's own `platform:upgrade` takes the backup and runs the migrations
# in that order, and prints what to restore if a migration fails.
set -euo pipefail

cd "$(dirname "$0")"

[ -f .env ] || { echo "No .env here. Run ./install.sh first." >&2; exit 1; }
command -v docker >/dev/null 2>&1 || { echo "Need docker on PATH." >&2; exit 1; }
docker compose version >/dev/null 2>&1 || { echo "Need the docker compose plugin." >&2; exit 1; }

read_var() {
  # The value as Compose would read it: last assignment wins, quotes stripped.
  sed -n "s/^$1=//p" .env | tail -n 1 | sed -e 's/^"//' -e 's/"$//'
}

write_var() {
  local name="$1" value="$2"
  if grep -q "^${name}=" .env; then
    awk -v n="$name" -v v="$value" 'BEGIN{FS=OFS="="} $1==n {print n "=" v; next} {print}' .env > .env.tmp
    mv .env.tmp .env
  else
    printf '%s=%s\n' "$name" "$value" >> .env
  fi
}

current="$(read_var IMAGE_TAG)"
previous="$(read_var PREVIOUS_IMAGE_TAG)"

# Both halves of a rollback, together: the tag goes back and PREVIOUS_IMAGE_TAG is cleared, so a
# second rollback cannot bounce the install forward into the release you just backed out of.
restore_tag() {
  write_var IMAGE_TAG "$current"
  write_var PREVIOUS_IMAGE_TAG "$previous"
}

if [ "${1:-}" = "--rollback" ]; then
  [ -n "$previous" ] || { echo "Nothing to roll back to: PREVIOUS_IMAGE_TAG is empty." >&2; exit 1; }

  echo "Rolling back from $current to $previous."
  echo
  echo "This puts the code back. It does NOT undo the migrations: if the upgrade changed the"
  echo "schema, restore the database dump that platform:upgrade took as well, or the old release"
  echo "will be talking to a schema it has never seen. The dump is in the tutorium_backups volume."
  echo

  write_var IMAGE_TAG "$previous"
  write_var PREVIOUS_IMAGE_TAG ""

  docker compose pull --quiet
  docker compose up -d
  echo "Back on $previous."
  exit 0
fi

target="${1:-$current}"
[ -n "$target" ] || { echo "No IMAGE_TAG in .env and none given." >&2; exit 1; }

if [ "$target" = "$current" ]; then
  echo "Already on $target — re-running it."
else
  echo "Upgrading from $current to $target."
fi

# Before the pull, not after: if the next line is the one that fails, .env already knows the way
# back. Only when the tag actually moves, though — re-running the release you are already on would
# otherwise set the rollback target to that same release and lose the one worth going back to.
if [ "$target" != "$current" ]; then
  write_var PREVIOUS_IMAGE_TAG "$current"
fi
write_var IMAGE_TAG "$target"

if ! docker compose pull --quiet; then
  echo "Could not pull $target. Nothing has changed." >&2
  restore_tag
  exit 1
fi

# The migrate service in the new image: back up, migrate, check. It exits non-zero if any of the
# three fails, and prints what to restore.
if ! docker compose run --rm migrate; then
  echo >&2
  echo "The upgrade failed. Nothing is serving $target." >&2
  restore_tag
  # restore_tag has already put .env back to $current, so --rollback has nothing left to do and
  # would refuse. What is left is the database: migrations may have run before the failure.
  echo "Put back: .env is on $current again. Restore the dump named above if any migration ran," >&2
  echo "then bring the old release up:  docker compose up -d" >&2
  exit 1
fi

docker compose up -d

echo
echo "Now on $target. Check it:"
echo "  docker compose ps"
echo "  docker compose exec app php artisan platform:verify"
