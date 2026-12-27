# Miner Manager

A small Laravel 12 app where a logged-in user manages their mining machines.

**Stack:** Laravel 12, Jetstream (Livewire) + Fortify, SQLite locally, PHPUnit.

## Part 1: Build

### Run locally

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate      # answer "yes" to create database/database.sqlite
npm install && npm run build
php artisan serve        # http://127.0.0.1:8000
php artisan test         # feature tests
```

Requires PHP 8.2+ with the `gd` and `fileinfo` extensions.

### Where each requirement lives

| Requirement | Implementation |
|---|---|
| Register / login | Laravel Jetstream (Livewire stack, Fortify backend) |
| **2FA (TOTP)** | Fortify two-factor authentication, enabled in `config/fortify.php`. Profile → *Two Factor Authentication* → scan the QR code with Google Authenticator / Authy. Login then asks for the 6-digit code. Recovery codes are provided. Secrets are stored encrypted (`two_factor_secret`). |
| Add a miner | `MinerController@store`. `user_id` is not fillable; the owner always comes from `auth()`. |
| Change pool URL of **own** miners only | `MinerPolicy@update` + `Gate::authorize()` in `MinerController@updatePool` (403 otherwise) |
| Pool URL validation | Regex `^stratum\+(tcp\|ssl)://host:port\z` (`MinerController::POOL_URL_RULE`) |
| Rate limit | `throttle:pool-updates`: 5 changes / minute / user (`AppServiceProvider`) |
| Audit log | `pool_change_logs` table: user, time, old value, new value, IP. Written in the same DB transaction as the update. |
| Profile picture | `AvatarController`. See below. |
| Tests | `tests/Feature/MinerSecurityTest.php` |

### Why a PHP file renamed to `.jpg` can never run

See the comment at the top of `app/Http/Controllers/AvatarController.php`. In short:

1. **Content check, not name check:** `mimes` uses finfo on the bytes, and `dimensions` needs a real image. A PHP file is `text/x-php` and gets rejected.
2. **Re-encode with GD:** the image is decoded and saved again as a new JPEG. PHP or HTML hidden in metadata or appended to a real JPEG (a polyglot) is discarded. The test `php hidden inside a real image is neutralised` proves it.
3. **Random name, fixed extension:** `avatars/<uuid>.jpg`. The client's file name is never used.
4. **Private disk:** stored in `storage/app/private`, outside the web root. The web server can't serve it, let alone pass it to PHP-FPM.
5. **Served by a controller** as `image/jpeg` with `X-Content-Type-Options: nosniff`.
6. On the server, nginx only ever passes `index.php` to PHP-FPM (see Part 3), so even a misplaced file can't execute.

### Feature tests

```
php artisan test --filter=MinerSecurityTest

  ✓ user cannot change another users miner
  ✓ owner can change pool and change is audited
  ✓ invalid pool urls are rejected
  ✓ pool update is rate limited
  ✓ php file renamed to jpg is rejected
  ✓ php hidden inside a real image is neutralised

  Tests:    6 passed (31 assertions)
```

---

## Part 2: Code review

Full list of problems and fixed versions: **[CODE_REVIEW.md](CODE_REVIEW.md)**.

The critical ones: `updatePool()` has **no ownership check** (any user can repoint any miner to their own pool) and no validation. `avatar()` stores an **unvalidated file with the client's name inside `public/`**, which is remote code execution via an uploaded `.php` file.

---

## Part 3: Deploying on a fresh Ubuntu server

**Server.** Ubuntu 24.04 LTS, `deploy` user with SSH keys only (no root login, no passwords), `unattended-upgrades`, `fail2ban`.

**Firewall.** `ufw default deny incoming; ufw allow OpenSSH; ufw allow 80,443/tcp; ufw enable`. MySQL listens on `127.0.0.1` only.

**Web server + PHP.** nginx + `php8.3-fpm` (with `gd`, `mbstring`, `xml`, `intl`, `mysql`), Composer. Code in `/var/www/miner-app` owned by `deploy`; `www-data` may write only to `storage/` and `bootstrap/cache/`. Run `composer install --no-dev -o`, set `APP_ENV=production` and `APP_DEBUG=false`, then `php artisan migrate --force && php artisan optimize`. nginx serves `public/` and passes **only** `index.php` to PHP-FPM (`location ~ \.php$ { return 404; }` for everything else), so no uploaded file can ever execute.

**SSL.** `certbot --nginx` (Let's Encrypt, auto-renew), HTTP→HTTPS redirect, HSTS.

**Backups the web server can't read or delete.** A nightly cron runs as a separate `backup` user (script and credentials `chmod 700`):
- **Can't read:** `mysqldump` + `storage/app` are encrypted with `age` using a **public key**. The private key is kept offline, so even root on the web server can't decrypt them.
- **Can't delete:** upload to off-site S3/B2 with a key that allows **only PutObject**, into a bucket with **Object Lock (compliance mode, 30 days)**. Existing backups can't be deleted or overwritten, even with stolen credentials.
- Alerts if a backup doesn't run, and a monthly restore test.

---

## Part 4: AI workflow

**Tool:** Claude Code (Claude Opus 5.5) in VS Code. It proposed the code step by step; I ran the commands, tested every result in the browser (403, 429, upload errors), and reviewed each change.

**Where it got something wrong:** after writing the feature tests, the AI ran `php artisan test` without checking `phpunit.xml`. Laravel ships the `DB_CONNECTION=sqlite` / `DB_DATABASE=:memory:` lines there **commented out**, so `RefreshDatabase` ran against my real development database and **wiped it**. My registered account and miners were gone.

**How I caught it:** during a final check against the requirements, I queried the database and it showed `0 users, 0 miners`, even though I had created both in the browser. Tracing it back led to `phpunit.xml`. I enabled the in-memory test database and verified the fix: I created a user, ran the full suite, and the user was still there afterwards. Lesson: tests passing doesn't mean the test setup is safe. Check what the tests run against.

---

## Part 5: Site migration (23 languages, no hreflang, 404 backlinks)

**1. Reduce the languages first.** Using Search Console + analytics + revenue per locale, keep only languages that have real traffic **and** properly translated content (e.g. `en, de, it, fr`). Machine-translated thin copies only dilute crawl budget. Every removed locale gets a target in config:

```php
// config/locales.php
'supported' => ['en', 'de', 'it', 'fr'],
'default'   => 'en',
'removed'   => ['tr' => 'en', 'pl' => 'en', 'nl' => 'de', /* ... */], // removed locale => where it redirects
```

Routes use `Route::prefix('{locale}')->where(['locale' => implode('|', config('locales.supported'))])` plus a `SetLocale` middleware. Unsupported prefixes never render a page.

**2. hreflang + x-default.** A Blade component in `<head>` outputs, for the current page, one `<link rel="alternate" hreflang="xx" href="https://…">` per supported locale **in which that page exists** (absolute URLs, self-referencing, reciprocal, built from the route name + localized slug). Plus `<link rel="alternate" hreflang="x-default" href="https://example.com/en/...">` (or a language-picker page). Each language version has a **self**-canonical, never a canonical pointing to English.

**3. Redirects: one hop, always 301.**
- A `redirects` table (`from_path → to_path`), filled from the old platform's URL export, the old sitemap, server logs and the backlink list (GSC links report / Ahrefs). Every old URL is mapped to the *most relevant* new page, not blindly to the homepage.
- Removed locales: `/tr/anything` → `/en/anything` (via `locales.removed`), merged into the same lookup.
- **Chains are collapsed when the map is built** (A→B and B→C become A→C), and the target is never itself a redirect source.
- Lookup runs in one early middleware that returns `redirect($to, 301)` with the final **https + canonical host + trailing-slash** form. Otherwise nginx's http→https redirect plus Laravel's redirect add up to 2 hops. For speed, the table can be exported to an nginx `map` file and applied before the generic HTTPS redirect: `if ($new_uri) { return 301 https://example.com$new_uri; }`.

**4. Sitemaps.** `spatie/laravel-sitemap`: a sitemap index with one sitemap per supported locale, containing **only** canonical URLs that return 200, with `<xhtml:link rel="alternate" hreflang>` entries matching the `<head>` tags, and `lastmod`. Regenerated by the scheduler, referenced in `robots.txt`, submitted in Search Console. Old and removed-locale URLs are not listed.

**5. Verifying every redirect is a single 301 hop.**
- An automated PHPUnit test iterates the whole redirect map: `assertStatus(301)`, `assertRedirect($to)`, and checks that `$to` itself returns 200 (not another redirect).
- Against production, using every old URL from the list in step 3:
  ```bash
  while read -r url; do
    read -r code loc < <(curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' "$url")
    final=$(curl -s -o /dev/null -w '%{http_code}' "$loc")
    [[ $code == 301 && $final == 200 ]] || echo "FAIL $url -> $code $loc ($final)"
  done < old-urls.txt
  ```
  `curl` without `-L` shows only the first hop. The list also includes the `http://` and `www.` variants of each URL.
- A Screaming Frog crawl in list mode → "Redirect Chains" report (should be empty) and the hreflang report (missing return links, non-200 targets).
- After launch, watch Search Console (404s, "Page with redirect", hreflang errors) and the server logs for 404s from old URLs for a few weeks, and add any missed mappings.
