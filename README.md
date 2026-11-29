# Thriftology API

REST API for [Thriftology](https://thriftology.vercel.app), a camera-first workspace for thrift resellers. Laravel 13 on Supabase: Supabase Auth signs users in, and this API verifies their tokens and owns the data.

**Status:** milestone 3 of 5. Sign-in, profiles, items, photos and dashboard stats are in place; the frontend switches over to the API next.

## Endpoints

All `/api/v1` routes need `Authorization: Bearer <Supabase access token>` and are limited to 60 requests a minute per user. Prices are whole centavos (`485000` = ₱4,850).

| Method | Path | What it does |
| --- | --- | --- |
| GET | `/up` | Health check |
| GET | `/api/v1/me` | The signed-in user's profile; created on first call |
| PATCH | `/api/v1/me` | Update `display_name` (max 80 characters) or `currency` (three-letter code) |
| GET | `/api/v1/items` | List items. Query: `status` (`draft`, `listed`, `sold`), `category`, `q` (search), `sort` (`newest`, `profit`, `price-high`, `price-low`), `per_page` (1–100, default 24), `page` |
| POST | `/api/v1/items` | Add an item (201). Required: `brand`, `name`, `category`, `bought_price_cents`, `asking_price_cents`. New items are drafts unless `status` is sent |
| GET | `/api/v1/items/{id}` | One item |
| PATCH | `/api/v1/items/{id}` | Change any fields. Marking an item `sold` records the sale date and, unless `sold_price_cents` is sent, sells it at the asking price; moving it back clears the sale |
| DELETE | `/api/v1/items/{id}` | Delete an item (204, soft delete) |
| POST | `/api/v1/items/{id}/photos/upload-url` | Step 1 of adding a photo. Send `content_type` (`image/jpeg`, `image/png` or `image/webp`); returns a `path` and a one-time `upload_url` (valid 2 hours) to `PUT` the file to |
| POST | `/api/v1/items/{id}/photos` | Step 2: record the uploaded photo (201). Send the `path` from step 1, plus optional `width` and `height` |
| DELETE | `/api/v1/items/{id}/photos/{photoId}` | Delete a photo and its file (204) |
| GET | `/api/v1/stats/summary` | Inventory value and items in stock (unsold items), average margin, and this month's sales. `timezone` (e.g. `Asia/Manila`) sets when the month starts; default UTC |

Another user's item, a deleted item and an id that isn't a UUID all answer 404.

Items come back with a `photos` list in display order (up to 4 per item). Each photo's `url` is a viewing link that expires after an hour, so fetch items again rather than storing the links; `url` is `null` if storage couldn't be reached.

## Run locally

Requires PHP 8.3+ with the `pdo_sqlite` extension (for tests) and `pdo_pgsql` (for Supabase), plus Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Set `SUPABASE_URL` in `.env` to your project's URL (Supabase dashboard, Project Settings > API). The project must use asymmetric JWT signing keys, which is the default for new projects; tokens are checked against `<SUPABASE_URL>/auth/v1/.well-known/jwks.json`.

For photos, create a **private** Storage bucket named `item-photos` (5 MB file limit; allowed types `image/jpeg`, `image/png`, `image/webp`) and set `SUPABASE_SECRET_KEY` to a secret key from Project Settings > API Keys. That key bypasses all access rules: keep it server-side and out of git.

To use the Supabase database instead of local SQLite, set `DB_CONNECTION=pgsql` and `DB_URL` to the **Session pooler** connection string (port 5432). The transaction pooler (port 6543) doesn't support the prepared statements PDO uses.

## Tests

```bash
php artisan test
vendor/bin/pint
```

Tests sign tokens with the test-only keys in `tests/Fixtures/keys` and fake Supabase's key endpoint, so they need no network or Supabase project. GitHub Actions runs code style, tests and `composer audit` on every push and pull request.

## Security notes

- Only tokens signed by the project's published asymmetric keys are accepted. Shared-secret (HS256) tokens are rejected.
- Each token must be unexpired, issued by this project, for the `authenticated` audience and role, with a UUID user id.
- Signing keys are cached for 10 minutes and refetched (at most once a minute) when a token names an unknown key, so key rotation works without a deploy.
- If Supabase's key endpoint is down, the API answers 503 rather than 401, so the app doesn't sign people out.
- On Postgres, every migration turns on row-level security with no policies, so Supabase's public data API can't read the tables; this API connects directly and isn't affected. New migrations must do the same.
