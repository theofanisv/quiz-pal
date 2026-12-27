# QuizPal in Docker, under Coolify

`docker-compose.production.yml` runs QuizPal on a server that Coolify manages. `INSTALLATION.md` describes the other way,
directly on a server with nginx and Supervisor. Both work from the same `main` branch.

The live site has run this way since 27 December 2026. It was tried [on a Mac](#what-was-tried-on-the-mac) first, and then
[on the server](#what-was-checked-on-the-server).

| Service | What it does |
|---|---|
| `web` | The site: nginx and PHP-FPM on port 8080. Passes `/app/` on to Reverb |
| `scheduler` | The scheduled commands. Sleeps until `WORKERS_ENABLED=true` |
| `quizpal-reverb` | Live games |
| `quizpal-redis` | Sessions, cache and queue connection |

MySQL is not here. It is a Coolify resource of its own, `quizpal-mysql`.

There is no queue worker, because nothing is queued: events broadcast at once (`ShouldBroadcastNow`) and one-time
operations run with `--sync`. **The first queued job, mail or listener needs a worker service here.**

## Variables

Set them in Coolify. Without a required one, the deployment stops.

| Variable | | |
|---|---|---|
| `APP_KEY` | required | When the site moves, **keep the old one** |
| `DB_HOST` | required | The internal host name that Coolify shows for `quizpal-mysql` |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | required | A user with rights on this database only |
| `WORKERS_ENABLED` | `false` | `true` on the one copy that is live |
| `BACKUP_ARCHIVE_PASSWORD` | empty | Encrypts the nightly backups |
| `APP_URL`, `VITE_REVERB_HOST` | `quizpal.theograms.com` | Change both together. The first is a URL, the second only a host name |
| `VITE_REVERB_PORT` | `443` | The port that visitors use |
| `MAIL_*` | mail goes to the log | Backup warnings are sent by mail, so nobody sees them until this is set |
| `DB_PORT`, `APP_NAME`, `APP_LOCALE`, `LOG_STACK`, `LOG_DAILY_DAYS`, `TRUSTED_PROXIES` | | The defaults in the compose file fit |

Coolify makes the Redis password and the Reverb keys itself (`SERVICE_PASSWORD_*`).

`VITE_REVERB_*` are ordinary variables, despite the name. The page passes them to the browser on every request
(`config/broadcasting.php`, `client`), so they are not in `public/build`. A new address needs a new deployment, not a new
build of the JavaScript.

## Once, before the first deployment

On the server:

```bash
docker volume create quizpal-storage
docker volume create quizpal-snapshots
docker volume create quizpal-redis-data
sudo install -d -o 33 -g 33 -m 755 /data/logs/quizpal
```

The volumes are made by hand so that deleting the application in Coolify leaves them alone. The containers run as uid 33.

In Coolify:

1. Create `quizpal-mysql`: MySQL 8.4, **without a time zone setting** (it must run in UTC, see below), one database and
   one user with rights on that database only. Then `ALTER DATABASE <name> COLLATE utf8mb4_unicode_ci`: MySQL's image gives
   it another default than Laravel uses.
2. Create the application: build pack Docker Compose, location `/docker-compose.production.yml`, branch `main`. The
   domain of `web` is `https://quizpal.theograms.com:8080`.
3. Turn on "Connect To Predefined Network", so that the application reaches `quizpal-mysql`.
4. Set the variables, with `WORKERS_ENABLED=false`.

## After every deployment

A deployment never touches the database. Right after it, in the `web` container:

```bash
quizpal-release
```

It takes a snapshot, migrates, updates the question bank and runs the one-time operations. If a step fails, it prints how
to go back. Run it after importing a database too.

**Deploy when nobody is playing.** Coolify has no rolling updates for Compose applications, so the site is away for
about 30 seconds. Pages that are open then show an error box. After closing it or reloading, the game goes on with the
same players.

## The database runs in UTC

QuizPal writes UTC times into `TIMESTAMP` columns, and MySQL reads them in its own time zone. With `TZ=Europe/Athens`,
every write fails for one hour each spring (error 1292), at the times that Athens skips.

If the old MySQL server is in Athens time, an ordinary dump shifts every time by 2 or 3 hours. So when the site moves:

1. On the old server, look first: `SELECT @@global.time_zone, @@system_time_zone;`
2. Dump with `--skip-tz-utc`. The times then arrive exactly as they were written.
3. After the import, compare a few `created_at` values on both servers.

The old server's nightly backups and `update-*` snapshots were made without that option. Loading one into a UTC server
shifts its times as well.

## Backups

The nightly archives go to `storage/app/private` in the `quizpal-storage` volume, on the same server. Two differences from
the old way:

- They hold only the database. There is no `.env` in a container, and `backup:run` skips it with a warning in the log. So
  keep `APP_KEY` and the other values somewhere else than Coolify too.
- `mysqldump` is copied from the image `mysql:8.4.11`. Keep that version in the `Dockerfile` equal to the server's.

## What was tried on the Mac

- The images build for ARM and x86_64. The whole stack ran on ARM.
- First start with an empty database: nothing migrates by itself. `quizpal-release` then made the tables and 4,811
  questions.
- Two separate browsers in one game: each sees the other's moves in about 0.2 seconds. The queue stayed empty.
- The scheduler asleep and awake; `backup:run`, `backup:list`, `backup:clean`, `backup:monitor`.
- A restart and new containers keep all the data, and a player in a lobby stays the same player.
- A release that fails halfway: the printed commands brought the database back.
- A missing variable, volume or log folder, and a log folder that is not writable: each stops the start with a message.
- The visitor's address is right behind a proxy, also when the visitor sends a false one.
- Memory without load: about 50 MB for each PHP container, 5 MB for Redis, 450 MB for MySQL.

## What was checked on the server

On 27 December 2026, before the site moved:

- Coolify takes the compose file as it is: shared settings (`<<: *app`), external volumes, and the log folder with
  `create_host_path: false`. The whole stack runs on x86_64.
- uid 33 can write to `/data/logs/quizpal` and to the volumes.
- Two games at once with four browsers, through Cloudflare and Coolify's proxy. A connection that stayed quiet for 150
  seconds was still open.
- The visitor's real address arrives, also when the visitor sends a false one. For that, Coolify's proxy must trust
  Cloudflare's address ranges.
- The import of the real database: every table was identical afterwards, times included.
- This compose file passes every setting that the old installation used, except `MAIL_FROM_NAME`. Until it passes that one
  too, backup warnings would come from "Example".
- A deployment takes about a minute, and the site is away for about 32 seconds of it.
- Memory with hardly any players: about 430 MB for everything, MySQL included. **Not measured yet:** with many players.
