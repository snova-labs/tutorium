# Running Tutorium on your own server

Everything here happens in `deploy/self-hosted/`. Copy that folder to the machine (or clone the
repository there and work in it) — the three files in it are the whole install:

| | |
|---|---|
| `compose.yml` | the stack: database, app, queue, scheduler, staff client |
| `install.sh` | writes `.env`, generates the secrets, starts everything |
| `upgrade.sh` | moves to a new release, and back off one |

You need Docker with the Compose plugin, and roughly 2 GB of RAM. Nothing else: the database is
part of the stack, so there is no separate server to set up first.

## Install

```bash
cd deploy/self-hosted
./install.sh \
  --academy "Sunrise Academy" \
  --owner   "Asha Patel" \
  --email   asha@sunrise.example \
  --url     https://school.example.com
```

That writes `.env` (generating `APP_KEY`, `DB_PASSWORD` and `DB_ROOT_PASSWORD`), pulls the images
and starts the stack. The one-off `migrate` container creates the schema and then the first
academy, so there is no clone, no shell and nothing to type into a database.

```bash
docker compose logs -f migrate
```

is where the install tells you what it did — including the owner's first password, printed **once**
and only there, if you did not set `OWNER_PASSWORD` yourself.

The stack publishes one port (`PORT`, default 8080) and that is the staff client. Put your own TLS
in front of it: a reverse proxy on the same machine, or Cloudflare. `APP_URL` must be the address
people actually type, because that is what goes into emailed links.

Re-running `./install.sh` is safe. It never overwrites an existing `.env` — that file holds
`APP_KEY`, and losing that key loses every encrypted column in the database.

## Your licence

A self-hosted install is told what it may do by one signed file. Nothing is ever sent anywhere: the
check is arithmetic on your own machine, against a public key that ships with the release.

The stack starts without one. It has to: the file is copied in through a running container, so an
install that refused to start until it had a licence could never reach the step below. Until it is
there, the upgrade log and `platform:verify` both say so, and new enrollments are refused — the
licence governs what the product allows, not whether it comes up.

1. Put `LICENCE_PUBLIC_KEY` from the release notes into `.env`.
2. Copy the licence file into the storage volume:

```bash
docker compose cp licence.json app:/var/www/html/storage/app/licence.json
docker compose restart app queue scheduler
```

3. Check it:

```bash
docker compose exec app php artisan platform:licence
```

When a licence is close to its learner cap or its end date, the warning also appears on the
**Billing → Usage** screen, so somebody sees it without being told to look. Only new enrollments
are ever refused: attendance, grades, reports and exports keep working, and a learner already
counted can always join another batch. `docs/SELF-HOSTED-LICENCE.md` has the format and the detail.

## Upgrade

```bash
./upgrade.sh v1.5.0
```

In order, that:

1. writes the tag you are on now into `.env` as `PREVIOUS_IMAGE_TAG` — **before** anything is
   pulled, so the way back does not depend on the upgrade getting far enough to log anything;
2. pulls the new images;
3. runs `platform:upgrade` in the new image: **back up, then migrate, then check**;
4. restarts the stack on the new release.

A failed backup stops the upgrade before a single migration runs. A failure after that prints the
two things a rollback needs — which tag, and which dump — and puts `.env` back to the release you
were on, so what is left to do is the database (below) and `docker compose up -d`.

Check it afterwards:

```bash
docker compose ps
docker compose exec app php artisan platform:verify
```

`platform:verify` talks to each thing it checks rather than reading configuration about it, so a
correct-looking `MAIL_HOST` with no mail server behind it fails here rather than silently swallowing
every report you send. It exits non-zero if anything is wrong, which makes it fine to run from cron.

## Rollback

Putting the **code** back is one command, after an upgrade that finished and turned out to be
wrong:

```bash
./upgrade.sh --rollback
```

(After an upgrade that *failed*, `upgrade.sh` has already put the tag back — `--rollback` will say
there is nothing to roll back to, and it is right. Go straight to the dump, then
`docker compose up -d`.)

If the upgrade ran migrations, that is not the whole job: the old release would be talking to a
schema it has never seen. Restore the dump the upgrade took as well.

```bash
# The folder name is in the upgrade's output, and in storage/app/install.json.
docker compose run --rm -T db sh -c \
  'mysql -h db -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' \
  < <(docker run --rm -v tutorium_backups:/b busybox gzip -dc /b/<folder>/database.sql.gz)
```

Then bring the stack up on the old tag:

```bash
docker compose up -d
```

Both halves or neither. The old release against the new schema is its own outage.

## Backups

The scheduler takes one every night into the `tutorium_backups` volume: a database dump, an archive
of uploaded and generated files, and a manifest recording every table's row count and hash. Once a
week it restores the newest one into a scratch database and compares it against that manifest,
because a backup nobody has restored is a hope rather than a backup.

```bash
docker compose exec app php artisan backup:run      # on demand
docker compose exec app php artisan backup:drill    # restore the newest one and check it
```

Set `BACKUP_ALERT_TO` in `.env` so a failure reaches a person. `BACKUP_KEEP` (default 14) is how
many nights are kept.

The volume lives on this machine, which is not a backup of this machine. Copy it somewhere else:

```bash
docker run --rm -v tutorium_backups:/b -v "$PWD":/out busybox \
  tar -czf /out/tutorium-backups-$(date +%F).tar.gz -C /b .
```

## Moving to another machine

1. Stop the stack: `docker compose down` (this keeps the volumes).
2. Copy `.env` and the three volumes — `tutorium_database`, `tutorium_storage`, `tutorium_backups`
   — to the new machine, using the `tar` command above for each.
3. Restore them into volumes of the same names, and run `./install.sh` there. It keeps the `.env`
   you brought, so `APP_KEY` and the database password still match the data.

Bring `APP_KEY` with you. Without it the database is still there and the encrypted columns in it
are not readable.

## When something is wrong

```bash
docker compose ps                                        # which container is unhealthy
docker compose logs app | tail -100                      # what it said
docker compose exec app php artisan platform:verify      # what is wrong, as a list
docker compose exec app php artisan platform:licence     # what this install is allowed to do
docker compose exec app php artisan queue:failed         # jobs that gave up
```

If `migrate` exited non-zero, read its log first: it prints what it was doing and, when it fails
after the backup, exactly how to put things back.
