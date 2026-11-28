# Thriftology API

REST API for [Thriftology](https://thriftology.vercel.app), a camera-first workspace for thrift resellers. Laravel 13 on Supabase: Supabase Auth signs users in, and this API verifies their tokens and owns the data.

**Status:** milestone 1 of 5. Token verification and the user's profile (`/api/v1/me`) are in place; items, photos and stats come next.

## Endpoints

All `/api/v1` routes need `Authorization: Bearer <Supabase access token>` and are limited to 60 requests a minute per user.

| Method | Path | What it does |
| --- | --- | --- |
| GET | `/up` | Health check |
| GET | `/api/v1/me` | The signed-in user's profile; created on first call |
| PATCH | `/api/v1/me` | Update `display_name` (max 80 characters) or `currency` (three-letter code) |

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
