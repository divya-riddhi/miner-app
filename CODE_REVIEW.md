# Part 2: Code review

## `updatePool()`

```php
public function updatePool(Request $request, $minerId)
{
    $miner = Miner::find($minerId);
    $miner->pool_url = $request->pool_url;
    $miner->worker = $request->worker;
    $miner->save();
    return back();
}
```

| # | Problem | Why it matters |
|---|---|---|
| 1 | **No authorization (IDOR).** Any logged-in user can change *any* miner by changing `$minerId` in the URL. | An attacker points every customer's hashrate to their own pool. This is the most serious bug. |
| 2 | **`find()` can return `null`.** A wrong or deleted ID causes "property on null", a 500 error. | Crashes, noisy logs, and the error page leaks internals when debug is on. Should be a 404 (`findOrFail` / route model binding). |
| 3 | **No validation on `pool_url`.** Anything is accepted: `http://`, `javascript:`, empty, 10 MB strings. | Miners pointed at garbage or attacker hosts. Stored XSS if the value is ever printed unescaped. DB errors on long input. |
| 4 | **No validation on `worker`.** It is also written even when not sent, which overwrites it with `null`. | Silent data loss, or a DB exception if the column is NOT NULL. Unexpected fields change in an endpoint named "update pool". |
| 5 | **No audit log.** The old value is lost and there's no record of who changed what, when, or from which IP. | Requirement. A pool change is exactly the action you need to investigate after an account takeover. |
| 6 | **No rate limiting.** | Unlimited automated changes and brute-force enumeration of miner IDs. |
| 7 | **No transaction.** Once an audit row is added, update + log must succeed or fail together. | Otherwise you get a change without an audit entry. |
| 8 | **Raw `$request->x` instead of validated data.** | Keeps working with unvalidated input. Use `$request->validate()` output only. |
| 9 | `return back()` with no status message, and it relies on the `Referer` header. | Poor UX; no confirmation. Minor. |
| 10 | The route isn't shown, so we can't confirm `auth` middleware or CSRF (it must be in the `web` group and use `PATCH`/`PUT`, not `GET`). | Without them, CSRF or anonymous changes are possible. |

### Fixed

```php
// routes/web.php (inside the auth middleware group)
Route::patch('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
    ->middleware('throttle:pool-updates')
    ->name('miners.pool');

// MinerPolicy
public function update(User $user, Miner $miner): bool
{
    return $user->id === $miner->user_id;
}

// MinerController
public const POOL_URL_RULE = 'regex:/^stratum\+(tcp|ssl):\/\/[A-Za-z0-9.-]+:[0-9]{1,5}\z/';

public function updatePool(Request $request, Miner $miner) // route model binding: unknown ID → 404
{
    Gate::authorize('update', $miner); // not the owner → 403

    $data = $request->validate([
        'pool_url' => ['required', 'string', 'max:255', self::POOL_URL_RULE],
        'worker_name' => ['sometimes', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+\z/'],
    ]);

    $old = $miner->pool_url;

    DB::transaction(function () use ($request, $miner, $old, $data) {
        $miner->update($data); // only validated keys

        if ($old !== $miner->pool_url) {
            $miner->poolChanges()->create([
                'user_id' => $request->user()->id,
                'old_pool_url' => $old,
                'new_pool_url' => $miner->pool_url,
                'ip_address' => $request->ip(),
            ]);
        }
    });

    return back()->with('status', 'Pool URL updated.');
}
```

---

## `avatar()`

```php
public function avatar(Request $request)
{
    $file = $request->file('avatar');
    $file->move(public_path('uploads'), $file->getClientOriginalName());
    return back();
}
```

| # | Problem | Why it matters |
|---|---|---|
| 1 | **No validation of any kind** (type, content, size). | Anyone can upload `shell.php`. |
| 2 | **Saved inside `public/`**, which the web server serves *and executes*. | `shell.php` (or `shell.php.jpg` on a misconfigured server, or an uploaded `.htaccess` on Apache) leads to **remote code execution**. This is the critical bug. |
| 3 | **Uses the client's file name** (`getClientOriginalName()`). | The attacker chooses the extension (`.php`, `.phtml`, `.htaccess`, `.svg`, `.html`). Two users uploading `me.jpg` overwrite each other. Original names can leak personal info. (Symfony strips `../`, but you shouldn't rely on the name at all.) |
| 4 | **Trusts the extension / browser MIME type.** | A PHP file renamed to `.jpg` passes. Content has to be checked server-side. |
| 5 | **No re-encoding.** | A real JPEG with PHP or HTML appended (a polyglot) passes even content checks. Re-encoding with GD/Imagick keeps only pixels. |
| 6 | **SVG / HTML uploads served from the same origin.** | Stored XSS that can steal sessions. |
| 7 | **No size limit.** | Disk-filling DoS. Huge-dimension images exhaust memory when processed. |
| 8 | **`$file` may be `null`** (no file sent) → fatal error on `->move()`. | 500 error. |
| 9 | **Not linked to the user.** Nothing is saved to the DB and the old file isn't deleted. | The feature doesn't actually work, and orphaned files pile up. |
| 10 | **Publicly guessable URL** (`/uploads/<name>`). | Anyone can view anyone's avatar without logging in. |

### Fixed

```php
public function update(Request $request)
{
    $request->validate([
        'avatar' => ['required', 'file', 'max:2048', 'mimes:jpg,jpeg,png,webp', // mimes = real content via finfo
                     'dimensions:max_width=4000,max_height=4000'],
    ]);

    $image = @imagecreatefromstring(file_get_contents($request->file('avatar')->getRealPath()));
    if ($image === false) {
        throw ValidationException::withMessages(['avatar' => 'The file is not a valid image.']);
    }

    // Re-encode: anything hidden in the file (PHP, HTML, EXIF) is discarded
    ob_start();
    imagejpeg($image, null, 85);
    $jpeg = ob_get_clean();

    // Random name, fixed extension, private disk (storage/app/private, outside public/)
    $path = 'avatars/'.Str::uuid().'.jpg';
    Storage::disk('local')->put($path, $jpeg);

    $user = $request->user();
    if ($user->avatar_path) {
        Storage::disk('local')->delete($user->avatar_path);
    }
    $user->forceFill(['avatar_path' => $path])->save();

    return back()->with('status', 'Profile picture updated.');
}

// Served through PHP with a fixed type, never executed
public function show(Request $request)
{
    $path = $request->user()->avatar_path;
    abort_unless($path && Storage::disk('local')->exists($path), 404);

    return Storage::disk('local')->response($path, 'avatar.jpg', [
        'Content-Type' => 'image/jpeg',
        'X-Content-Type-Options' => 'nosniff',
    ]);
}
```

Defence in depth on the server: even if a file did end up in a public folder, nginx should never execute PHP there:

```nginx
location ^~ /uploads/ { location ~ \.php$ { return 403; } }
```
