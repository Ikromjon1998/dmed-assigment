# Image Storage API

A small REST API for storing images: token authentication, PNG/JPEG uploads, and listing, downloading
and deleting **your own** images. Built with Laravel 13, PostgreSQL and a queue worker.

All three optional requirements of the task are implemented: it is designed for 100,000+ uploads a day,
it compresses images in the background, and it never stores the same file twice.

| Requirement | Where |
| --- | --- |
| Authentication | Sanctum bearer tokens: `POST /api/auth/register`, `/login`, `/logout` |
| Protected upload route, PNG and JPEG only | `POST /api/images` - type detected from the file content |
| Protected list of your images | `GET /api/images` - cursor pagination |
| Protected route to get an image | `GET /api/images/{id}` - returns the file |
| Protected route to delete an image | `DELETE /api/images/{id}` |
| A user sees only their own images | Policy; someone else's image answers `404` |
| File size up to 5 MB | Validation rule, plus matching PHP limits in Docker |
| * 100,000+ uploads a day | Light upload request, queued processing, indexed queries - see [Scale](#scale-100000-uploads-a-day) |
| * Compress without visible quality loss | Background conversion to WebP - see [Compression](#compression) |
| * No duplicate storage | Content hashing - see [Deduplication](#deduplication) |

## Run it

### With Docker (PostgreSQL, web server and queue worker)

```bash
docker compose up --build
```

Open <http://localhost:8000/docs> for the interactive API documentation (Swagger UI).
The database is migrated automatically on start.

### Without Docker (PHP 8.3+ and Composer, SQLite)

```bash
composer setup                 # install, create .env, generate the key, migrate
php artisan serve              # http://localhost:8000
php artisan queue:work         # in a second terminal: runs the image optimization
```

PHP's own `upload_max_filesize` must be above 5 MB (the default is 2 MB), otherwise larger uploads are
rejected by PHP before they reach the application.

### Try it

```bash
# 1. Register and keep the token
TOKEN=$(curl -s http://localhost:8000/api/auth/register \
  -H 'Content-Type: application/json' \
  -d '{"name":"Ikrom","email":"ikrom@example.com","password":"secret-password"}' \
  | php -r 'echo json_decode(stream_get_contents(STDIN))->data->token;')

# 2. Upload, list, download, delete
curl -H "Authorization: Bearer $TOKEN" -F image=@photo.jpg http://localhost:8000/api/images
curl -H "Authorization: Bearer $TOKEN" http://localhost:8000/api/images
curl -H "Authorization: Bearer $TOKEN" http://localhost:8000/api/images/{id} -o image.webp
curl -H "Authorization: Bearer $TOKEN" -X DELETE http://localhost:8000/api/images/{id}
```

## API

| Method | Route | Purpose | Success |
| --- | --- | --- | --- |
| POST | `/api/auth/register` | Create an account, returns a token | 201 |
| POST | `/api/auth/login` | Returns a token | 200 |
| POST | `/api/auth/logout` | Revokes the current token | 204 |
| GET | `/api/images` | Your images, newest first (`per_page`, `cursor`) | 200 |
| POST | `/api/images` | Upload one file in the `image` field | 201, or 200 if you already have this file |
| GET | `/api/images/{id}` | The image file (supports `ETag` / `If-None-Match`) | 200 / 304 |
| DELETE | `/api/images/{id}` | Delete your image | 204 |

The full contract is in [`docs/openapi.yaml`](docs/openapi.yaml) (OpenAPI 3.0). A test keeps it in sync
with the registered routes.

## Design decisions

### Data model

```
users 1 --- * images * --- 1 stored_files
```

* `stored_files` - one row per unique file content: SHA-256 `hash` (unique), disk, path, type, size.
* `images` - what a user owns: a small record that points to a stored file. Its id is a ULID, so ids
  are not guessable and sort by creation time.

Splitting the two is what makes deduplication and per-user access independent of each other: the bytes
are shared, the records are not.

### Deduplication

1. The upload is hashed (SHA-256 of the bytes).
2. If a stored file with this hash exists, only a new `images` record is created. Nothing is written to disk.
3. If the same user uploads the same file again, the existing record is returned with `200`.
4. On delete the file is removed only when its last record is gone.

Uploads, deletes and the optimization job for the same content take a short **per-hash lock**, so
"check, then create" cannot race. The unique index on `hash` is the safety net behind the lock.
Checked by hand: 40 parallel uploads of one new file by two users ended with one stored file, one
optimization job and two image records.

Deduplication is byte-exact. The same picture saved twice with different settings is two different
files; detecting that needs perceptual hashing, which is a different problem with false positives.

### Compression

A queued job re-encodes every new file to **WebP**:

* **JPEG** (already lossy) becomes lossy WebP, quality 82 (`UPLOADS_WEBP_QUALITY`).
* **PNG** (screenshots, graphics, transparency) becomes **lossless** WebP - every pixel is kept. A test checks this.
* EXIF orientation is applied to the pixels and metadata (such as GPS positions) is dropped. The optimizer
  always uses GD for this: Imagick would copy the EXIF block into the WebP file. A test checks this.
* The result replaces the original **only if it is smaller**; otherwise the original stays.

In a manual run with generated test images a 629 KB JPEG became 152 KB and a 94 KB PNG became 34 KB.
Real photos usually save less.

Consequence: an uploaded PNG or JPEG may be served as `image/webp`. The task allows changing the format,
and the response always carries the real `Content-Type`. `mime_type` and `size` in the JSON describe the
file as it is served now; `processed` tells whether the background job is done with it.

The work is done by Laravel 13's own image component (`Illuminate\Image`) with the GD driver.
The format lives behind the `ImageOptimizer` contract, bound in `AppServiceProvider`, so switching to AVIF
is a one-class change.

### Scale: 100,000+ uploads a day

That is about 1.2 uploads a second on average, with peaks well above it. What keeps it cheap:

* **The upload request does little**: validate, hash, one file write, two inserts. The CPU-heavy
  re-encoding runs on queue workers, which scale horizontally and independently of the web servers.
* **Storage is content-addressed** (`images/ab/cd/<hash>.<ext>`), spread over 65,536 directories, on any
  Laravel filesystem disk. Moving to S3-compatible storage is a config change (`UPLOADS_DISK`).
* **The list uses cursor pagination** on an index `(user_id, id)`: page 5,000 costs the same as page 1.
* **The API is stateless**; queue, cache and locks live in the database, so any number of app and
  worker containers can run side by side.
* **Limits**: uploads are rate-limited per user, login and registration per IP, and image dimensions are
  capped (6,000 px per side) so a small file cannot decode into a huge bitmap in a worker.

### Access control and security

* Someone else's image answers `404`, not `403`, so the API does not reveal which ids exist.
* The file type is detected from the content. The client's file name and `Content-Type` are not trusted,
  and the stored path never contains user input.
* Files are on a private disk and are only served through the API after the ownership check.
  Laravel's built-in `/storage` file route is switched off for that disk.
* Tokens expire (30 days by default) and are stored hashed. A failed login returns the same message after
  the same time for a wrong password and an unknown e-mail, so it does not reveal registered addresses.

## What I would add for production

* S3-compatible object storage, with downloads through short-lived signed URLs or a CDN instead of PHP.
* Redis with Horizon for the queue and locks, with metrics and alerts on queue lag.
* Error tracking (Sentry) and request metrics.
* A scheduled sweep for files left without a record after a crash, and `sanctum:prune-expired`.
* Per-user storage quotas, and resized variants (thumbnails) if clients need them.

## Quality checks

```bash
composer check     # Rector (dry run), Pint (test mode), Larastan level 9 and the Pest tests
composer lint      # apply the Rector and Pint fixes
```

* 93 tests cover every route including the failure cases: wrong type, a non-image renamed to `.png`,
  oversized files, other users' images, duplicate uploads, shared files on delete, and the optimization job.
* Architecture rules (`tests/Unit/ArchitectureTest.php`) keep the structure in place: final actions
  with a single `handle()`, models that never touch the disk, no `env()` outside config, no debug calls.
* Tests run on SQLite locally and on **PostgreSQL** in CI (`.github/workflows/ci.yml`).

## Project layout

```
app/Actions               One class per use case: Auth (AuthenticateUser, IssueAccessToken),
                          Images (UploadImage, DeleteImage, OptimizeImage)
app/Enums                 ImageType - the accepted upload formats, used by validation and storage
app/Contracts             ImageOptimizer - the seam for the compression format
app/Services/Images       WebpImageOptimizer - its implementation
app/Jobs                  OptimizeStoredFile - runs OptimizeImage on the queue
app/Http/Controllers      Thin: validate, call an action, return a resource
app/Http/Requests         Validation
app/Http/Resources        JSON shape of every answer
app/Http/Responses        ImageFileResponse - the file download with ETag support
app/Policies              ImagePolicy - ownership
config/uploads.php        Upload limits and optimization settings
docs/openapi.yaml         API contract
```

How the code is split:

* **Controllers** contain no business logic and build no arrays by hand.
* **Jobs** are just as thin: queue settings as attributes, and one call to an action.
* **Actions** hold a use case that makes a decision or more than one write. A single Eloquent call
  (creating the user on registration) stays in the controller - a class that only forwards a call adds nothing.
* **Models** hold data and relations. Reading and writing files happens in actions and responses.
* **Services** sit behind a contract when the implementation may be swapped (`ImageOptimizer`).
* **Responses** come from API resources, a `Responsable` class and the exception handler in `bootstrap/app.php`.
