# FIS draw app

A small service that draws race start orders within seeded groups and stores every draw
immutably, with the evidence anyone needs to recompute it.

## Quick start

Requires Docker (Docker Desktop on Windows or macOS).

```sh
docker compose up --build
```

- API: http://localhost:8080 (`POST /draws`, `GET /draws/{id}`)
- OpenAPI: http://localhost:8080/openapi.yaml, browsable at http://localhost:8080/docs
- Health: http://localhost:8080/health/ready
- Alert emails (Mailpit): http://localhost:8025

The first start runs the migrations and imports the example athletes. Creating a draw needs a
token for an official:

```sh
docker compose exec app php artisan user:create td@example.com --role=official
```

```sh
curl -X POST http://localhost:8080/draws \
  -H "Authorization: Bearer <token>" -H "Content-Type: application/json" \
  -H "Idempotency-Key: demo-1" \
  -d '{"mode":"test","athletes":[
        {"fis_code":"6545810","name":"BRENNER Lukas","birth_year":2003,"nation":"USA","fis_points":0.73},
        {"fis_code":"6558648","name":"KESSLER Marco","birth_year":2002,"nation":"USA","fis_points":1.95}]}'
```

The draw mixes a public drand beacon round into the seed, so the API needs outbound HTTPS to
`api.drand.sh` (or one of the other relays in `config/draw.php`).

## Tests

```sh
cd api
composer install
cp .env.example .env && php artisan key:generate   # set DB_* to a MySQL 8.4 database
vendor/bin/phpunit
```

The suite needs MySQL, because immutability is enforced by database triggers and the tests
check them. `tests/Unit/UniformityTest.php` holds the statistical tests: 70,000 draws of a group
of 7 (chi-square, 36 degrees of freedom, must stay under 67.99, the 0.999 quantile), all 24
orderings of a group of 4, and a check that the same test fails on a known-biased shuffle.

## Layout

| Path | What |
| --- | --- |
| `api/` | Laravel 12 API |
| `api/app/Domain/Draw` | The draw engine: canonical JSON, seed, random stream, groups, shuffle |
| `spec/openapi.yaml` | OpenAPI 3.1 description, validated against every response in the tests |
| `spec/test-vectors.json` | Reference draws that every implementation must reproduce |
| `docker/`, `docker-compose.yml` | nginx, PHP-FPM app, MySQL |

## Example data

`api/database/fixtures/fis-athletes.json` holds 40 example athletes in the shape of the FIS
public API (FIS code, name, nation, birth year, FIS points); the names are fictional. It is
imported on first start (`php artisan fis:import`). `php artisan fis:import --api` reads from
the FIS API instead; that path follows the published field names but has not yet been run
against the live API.
