# Installing QuizPal

## Requirements

- PHP 8.3 or newer with the `pdo_mysql`, `pdo_sqlite`, `sqlite3`, `mbstring`, `xml`, `xmlwriter`, `curl`, `pcntl`, `zip` and `redis` (phpredis) extensions
- MySQL 8 for production, with the `mysqldump` client on the same machine (backups and update snapshots use it)
- Redis 6 or newer (sessions, cache and the queue connection use it)
- Composer 2
- Node.js 22 or newer with npm
- Git

Locally QuizPal uses a SQLite file by default and the tests use SQLite in memory, so no database server is needed to
develop. Production runs on MySQL; to use MySQL locally as well, set the `DB_*` values described below. Sessions, cache and
the queue use Redis in every environment, so a Redis server must be running (Herd ships one; otherwise `brew install redis`
or `apt install redis-server`).

## Local setup

```bash
git clone <repository-url> quizpal
cd quizpal
composer setup
```

`composer setup` installs PHP and Node dependencies, creates `.env` from `.env.example`, generates the application key, creates and migrates the SQLite database and builds the front-end assets.

Then load the question bank:

```bash
php artisan db:seed --class=QuestionSeeder
```

### Configure the environment

Open `.env` and check these values:

| Variable | Meaning |
| --- | --- |
| `APP_URL` | The URL you open in the browser (the share links and QR codes are built from it) |
| `APP_LOCALE` | Default interface language: `el` (Greek) or `en` (English). Players can switch at any time |
| `DB_CONNECTION` | `sqlite` (the default) keeps everything in `database/database.sqlite`. For MySQL set `mysql` and fill in `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`; the database must exist before `php artisan migrate` runs |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | All `redis`. Keys are prefixed with a slug of `APP_NAME` (`quizpal-database-`, `quizpal-cache-`), so several apps can share one Redis server |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD` | Where Redis listens. The defaults match a local server without a password |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Credentials shared by the app and the Reverb server. `php artisan reverb:install` generates random values; any random strings work |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | Where browsers connect for WebSockets. Locally `localhost`, `8080`, `http` |
| `VITE_REVERB_*` | How the browser reaches Reverb (`APP_KEY`, `HOST`, `PORT`, `SCHEME`). The page passes them to the JavaScript on every request, so they may differ from the server-side `REVERB_*` values |

The `VITE_REVERB_*` values are read by PHP (`config/broadcasting.php`) and written into a `<meta name="reverb">` tag, so the built
JavaScript contains no environment values and the same `public/build` works in every environment. When the configuration is
cached, run `php artisan optimize` after changing them.

### Run it

```bash
php artisan dev
```

This starts, in one terminal, the PHP development server (`http://localhost:8000`), the Reverb WebSocket server (`localhost:8080`), the queue listener, the log viewer and Vite. Open `http://localhost:8000`. The queue listener and the session store need
Redis, so `redis-server` must be running (Herd starts it for you).

You can also run the processes separately:

```bash
php artisan serve
php artisan reverb:start
npm run dev          # or: npm run build
```

### Play from phones on the same Wi-Fi

Browsers on other devices must reach both the web server and Reverb through your computer's LAN address (for example `192.168.1.20`):

1. In `.env` set `APP_URL=http://192.168.1.20:8000` and `REVERB_HOST=192.168.1.20`.
2. Start the servers bound to all interfaces:

   ```bash
   php artisan serve --host=0.0.0.0
   php artisan reverb:start --host=0.0.0.0
   ```

3. Create a room and scan the QR code with a phone.

## Running the tests

```bash
php artisan test            # Pest test suite (uses an in-memory SQLite database)
composer test               # Pint, PHPStan and the test suite, as the CI workflow runs them
```

## Production deployment

The live site runs in containers under Coolify, as described in
[resources/scripts/docker/README.md](resources/scripts/docker/README.md). This chapter is the other way, for a server
without containers.

QuizPal is a standard Laravel application plus one long-running Reverb process. The steps below install the
application first and add Reverb last, so the site is usable at every point: until Reverb is running, the game
works through its 10-second polling fallback.

If the server has several PHP versions, call the one that serves the site explicitly everywhere (for example
`php8.3 artisan ...` and `php8.3 /usr/local/bin/composer ...`), including in the supervisor program and the cron entry.

### Application

1. **Build**: `composer install --no-dev --optimize-autoloader`. The front-end is not built on the server: `public/build` is
   built locally with `npm run build` and committed, so a checkout already contains it.
2. **Environment**: set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`, `APP_LOCALE` (`el` or
   `en`), random `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET`, `BROADCAST_CONNECTION=log` for now,
   `SESSION_DRIVER=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, and `REDIS_PASSWORD` if the server's Redis
   requires one.
   Generate a fresh key with `php artisan key:generate --force` rather than copying a development key.
3. **Browser-side Reverb values** (read at request time; after changing them run `php artisan optimize`):

   ```dotenv
   VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
   VITE_REVERB_HOST=your-domain
   VITE_REVERB_PORT=443
   VITE_REVERB_SCHEME=https
   ```

   Browsers connect to `wss://your-domain/app/...` and the web server proxies that path to Reverb, so these values
   never change when Reverb's own port changes.
4. **Database**: production runs on MySQL. Create a database and a user that owns only that database. Use `utf8mb4`,
   the question bank contains Greek text:

   ```sql
   CREATE DATABASE quizpal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'quizpal'@'localhost' IDENTIFIED BY '<random password>';
   GRANT ALL PRIVILEGES ON quizpal.* TO 'quizpal'@'localhost';
   ```

   Point `.env` at it with `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE`, `DB_USERNAME` and
   `DB_PASSWORD` (`.env.example` ships with `DB_CONNECTION=sqlite`, so set it explicitly), then
   `php artisan migrate --force` and `php artisan db:seed --class=QuestionSeeder --force`. The seeder loads the built-in
   questions and the Open Trivia DB snapshot; run it again after every deploy to pick up new questions and translations.

   An installation that ran on SQLite before (until November 2026) is switched the same way: point `.env` at MySQL,
   migrate, seed, then `php artisan optimize`. The old `database/database.sqlite` is left alone; nothing is copied from it.
5. **Redis**: `redis-cli ping` must answer `PONG`, and the PHP-FPM that serves the site must load the `redis` extension
   (`/usr/sbin/php-fpm8.3 -m | grep -i redis`). If other Laravel apps share this Redis server, keep `APP_NAME` unique (the
   key prefix is derived from it) or set `REDIS_PREFIX` and `CACHE_PREFIX` explicitly. Never run `php artisan cache:clear`
   or `php artisan optimize:clear` against a shared Redis: they flush the whole cache database, including the other apps'
   keys. `php artisan optimize` is safe.
6. **Cache**: `php artisan optimize`. Run it again after every change to `.env`, because the configuration is cached.
7. **Permissions**: `storage/` and `bootstrap/cache/` must be writable by the user PHP-FPM runs as. Keep `.env` readable only by that user.
8. **Scheduler**: add a cron entry so idle rooms get cleaned up every day and, in production, the nightly backup runs
   (see [Backups](#backups)):

   ```cron
   * * * * * cd /var/www/quizpal && php artisan schedule:run >> /dev/null 2>&1
   ```

9. **HTTPS**: with the nginx site in place, `certbot --nginx -d your-domain --redirect` adds the certificate and the
   HTTP-to-HTTPS redirect. certbot writes its lines into the site's nginx file, so do not overwrite that file later.

No queue worker is required: game events are broadcast synchronously, so a Reverb outage never leaves jobs behind. The
queue connection is set to Redis only so that it matches cache and sessions; nothing is ever queued.

### Reverb

Reverb is the WebSocket server that pushes room updates to every player. Run **one Reverb process per
application**. Reverb can technically serve several apps from one process (the `apps.apps` list in
`config/reverb.php`), but then the credentials of one app live in another app's config and every restart of that
process takes both apps' live updates down. A separate process costs 30 to 50 MB of RAM.

1. **Pick a port** that nothing else uses, and check the `.env` of the other apps on the server too, not only
   `ss -ltn`: another app may name a port it does not use yet. Bind Reverb to `127.0.0.1`; the web server is the
   only client.
2. **Trial run**: `timeout 6 php artisan reverb:start --host=127.0.0.1 --port=8001` should print "Starting server"
   and exit cleanly.
3. **Supervisor program** (`/etc/supervisor/conf.d/quizpal-reverb.conf`):

   ```ini
   [program:quizpal-reverb]
   process_name=%(program_name)s
   command=/usr/bin/php8.3 /var/www/quizpal/artisan reverb:start --host=127.0.0.1 --port=8001
   directory=/var/www/quizpal
   autostart=true
   autorestart=true
   user=www-data
   redirect_stderr=true
   stdout_logfile=/var/www/quizpal/storage/logs/reverb.log
   stdout_logfile_maxbytes=10MB
   stdout_logfile_backups=3
   stopwaitsecs=30
   ```

   Register it with `supervisorctl reread` then `supervisorctl update`; these only add the new program and leave the
   running ones alone. Check with `supervisorctl status quizpal-reverb` and `ss -ltnp | grep 8001`.
4. **Reverse proxy** (inside the HTTPS server block of the site, before the PHP location):

   ```nginx
   location /app {
       proxy_http_version 1.1;
       proxy_set_header Upgrade $http_upgrade;
       proxy_set_header Connection "upgrade";
       proxy_set_header Host $host;
       proxy_set_header X-Real-IP $remote_addr;
       proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
       proxy_set_header X-Forwarded-Proto $scheme;
       proxy_read_timeout 180s;
       proxy_pass http://127.0.0.1:8001;
   }
   ```

   `proxy_read_timeout` must be longer than Reverb's ping interval (60 seconds by default) or nginx closes idle
   connections. Validate with `nginx -t` and reload.
5. **Check the handshake** through the real hostname. Use HTTP/1.1 explicitly: over HTTP/2 nginx cannot forward a
   WebSocket upgrade, curl then gets a 404 or 500 from Reverb, while browsers (which always use HTTP/1.1 for `wss://`)
   work fine.

   ```bash
   curl --http1.1 -s -o /dev/null -w '%{http_code}\n' -m 5 \
     -H 'Connection: Upgrade' -H 'Upgrade: websocket' \
     -H 'Sec-WebSocket-Version: 13' -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' \
     "https://your-domain/app/$REVERB_APP_KEY?protocol=7"      # expect 101
   ```

6. **Switch the application to Reverb** in `.env`. The server-side values tell PHP where to publish events; use the
   IP, not `localhost`, which may resolve to `::1` while Reverb listens on IPv4 only:

   ```dotenv
   BROADCAST_CONNECTION=reverb
   REVERB_HOST=127.0.0.1
   REVERB_PORT=8001
   REVERB_SCHEME=http
   REVERB_SERVER_HOST=127.0.0.1
   REVERB_SERVER_PORT=8001
   ```

   Then `php artisan optimize` and `php artisan reverb:restart` (supervisor starts it again).
7. **Verify live**: the lobby of any room must not show the "Live updates are unavailable" warning. Then open the site in two different browsers, create a room in one and join from the other. The new
   player must appear on the first screen within a second or two; if it only shows up after about ten seconds, the
   WebSocket is not connected and the page is polling.

To deploy a new version run `composer update-app` from the application root as the user that owns the files (on this
kind of server: `php8.3 /usr/local/bin/composer update-app`). The script takes a compressed database snapshot with
`php artisan snapshot:create update-<date> --compress` into `database/snapshots` (keeping the last 10; set `SNAPSHOT_KEEP`
to change that), fetches and resets the checkout to the remote branch, installs the
Composer dependencies, runs `php artisan migrate --force` and the question seeder, runs the pending one-time operations
(`php artisan operations:process --sync`, files in `database/operations`, created with `php artisan operations:make
<Name>`), rebuilds the caches with `php artisan optimize` and runs `php artisan reverb:restart`, so that Reverb picks up
the new code. It does not build the
front-end: run `npm run build` locally and commit `public/build` before pushing, the update refuses to start when the
incoming commit has no `public/build/manifest.json`. It also stops before touching anything when tracked files were
modified on the server. The Reverb restart drops the players' live connections for a moment (they reconnect by
themselves), so run it between games. When a step fails after the snapshot, the script prints the commands that put the
previous commit and the database back; the database part is `php artisan snapshot:load update-<date> --force`
(`php artisan snapshot:list` shows the snapshots).

### Backups

In production the scheduler runs [spatie/laravel-backup](https://spatie.be/docs/laravel-backup) every night (UTC):
`backup:run` at 02:00 zips a dump of the database together with `.env`, `backup:clean` at 03:00 thins out old archives
(all of the last 7 days, then one a day for 16 days, one a week for 8 weeks, one a month for 4 months), and
`backup:monitor` at 04:00 checks that the newest archive is less than a day old. The archives are in
`storage/app/private/<APP_NAME>/` (readable only by the owner); `php artisan backup:list` shows them. They stay on the same
server, so they protect against mistakes in the application, not against losing the server.

A failed backup or an unhealthy one sends a mail to the address in `config/backup.php` (`notifications.mail.to`). With
`MAIL_MAILER=log` that mail only lands in `storage/logs`. To encrypt the archives, which contain `.env`, set
`BACKUP_ARCHIVE_PASSWORD` and run `php artisan optimize`.

## Troubleshooting

- **Players do not see each other's actions until they reload, or only after about ten seconds**: Reverb is not
  reachable. Check that the supervisor program is running, that `VITE_REVERB_HOST/PORT/SCHEME` match how the browser
  reaches the site, that `php artisan optimize` ran after changing them, and that the `/app` proxy points at Reverb's port.
  The page still polls every 10 seconds, so the game keeps working, only slower.
- **The lobby shows "Live updates are unavailable" and Start game is disabled**: the application cannot reach
  Reverb's health check at `REVERB_SCHEME://REVERB_HOST:REVERB_PORT/up`. Check the port, use `127.0.0.1` rather than
  `localhost`, and confirm the supervisor program is up (`supervisorctl status quizpal-reverb`). Reverb is mandatory
  for starting a game; joining, pressing ready and changing settings keep working through polling meanwhile, and each
  failed broadcast is reported to the application log.
- **curl handshake returns 404 or 500 but browsers work**: the test used HTTP/2. Add `--http1.1`.
- **"Mixed content" errors in the browser console**: the site is served over HTTPS but `VITE_REVERB_SCHEME` is `http`.
  Use `https` and port `443` through the reverse proxy, then run `php artisan optimize`.
- **SQLSTATE[HY000] [1045] Access denied** or **[2002] Connection refused** on every page: the `DB_*` values in `.env`
  do not match the MySQL user, or the configuration cache is stale. Fix `.env`, then `php artisan optimize`.
- **Database is locked** (SQLite, local setups only): the SQLite file or its directory is not writable by the user
  running PHP.
- **`Class "Redis" not found` or `Connection refused [tcp://127.0.0.1:6379]`**: the `redis` PHP extension is missing from
  the PHP that serves the site, or Redis is not running, or `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD` are wrong.
  Sessions, cache and the queue all need it.
- **Everyone was logged out of their room and the admin lost the admin buttons**: the session store changed (for example
  `SESSION_DRIVER`) or Redis lost its data. Live sessions cannot be recovered; players create a new room. Change the
  session store only while no game is running.
