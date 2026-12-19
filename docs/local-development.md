# Phase 1: isolated local backend

This stack is for development and CI, not a production deployment. It uses PHP
8.3 and MariaDB 10.11. Production credentials, databases and upload folders are
not used. Runtime dependencies are installed from the committed Composer lockfile.

## Start from a fresh checkout

You need Docker Engine with Compose v2. Use your user's UID/GID on rootful Docker:

```sh
export LOCAL_UID="$(id -u)" LOCAL_GID="$(id -g)"
docker compose -f compose.dev.yaml build api
docker compose -f compose.dev.yaml up -d --wait db
docker compose -f compose.dev.yaml run --rm api composer install --no-interaction --prefer-dist --no-scripts
docker compose -f compose.dev.yaml run --rm api php bin/console lexik:jwt:generate-keypair --skip-if-exists --no-interaction
docker compose -f compose.dev.yaml run --rm api php bin/console doctrine:migrations:migrate --no-interaction
docker compose -f compose.dev.yaml up -d api
```

On rootless Docker, container root maps to the unprivileged host user. Set
`LOCAL_UID=0 LOCAL_GID=0` for bind-mount writes instead; do not change ownership of
other users' directories. The API listens at `http://127.0.0.1:8088` and the local
Angular proxy targets that address. Mail delivery is disabled (`null://null`).
Local JWT key files are generated under ignored `var/dev-jwt` and `var/test-jwt`.

## Tests

```sh
docker compose -f compose.dev.yaml --profile test up -d --wait test-db
docker compose -f compose.dev.yaml run --rm test sh scripts/test.sh
```

The test database is a separate MariaDB container, with its own user and a
non-persistent tmpfs. That user can access only `agocar_test`, not the development
database. It is normal for the fixture suite to clear test tables.

Before migrations or fixture resets, a guard requires **all three**:

- Symfony environment `test`.
- Explicit `TEST_DATABASE_NAME` with suffix `_test` (or a numeric worker suffix).
- The resolved Doctrine database name matching that value exactly.

The DSN uses base `agocar`; Doctrine adds `_test`. Do not put `_test` in both
places. Unit tests for the guard cover missing opt-in, wrong environment/database,
incorrect suffix and worker names. The suite creates only missing local keys;
it does not rotate existing signing keys.

The application migration directory is **`src/Migrations`** according to
`config/packages/doctrine_migrations.yaml`. The similarly named top-level
`migrations` directory is not loaded. Do not switch migration paths or mark old
migrations as applied to conceal a migration failure. `scripts/test.sh` stops on
migration failure, schema-validation failure or test failure.

Stop this local stack with:

```sh
docker compose -f compose.dev.yaml --profile test down
```

This preserves the dev database volume. The test database is disposable. No
`down --volumes` command is needed for normal use.

## Managed Cloud trust

Some Cloud sessions use an HTTPS proxy. The Dockerfile accepts an optional
BuildKit secret named `proxy_ca` mounted during package installation. Supply the
session's CA through a local Compose override/build secret, and mount its combined
CA bundle read-only for Composer (`COMPOSER_CAFILE`). Keep TLS verification on;
never commit a session CA, credentials or private JWT keys to the repository.

## Current verification boundary

See [phase-1-verification.md](phase-1-verification.md) for executed results. A configuration
file or a workflow committed locally does not prove a successful backend build,
migration, API test or remote CI run. No production deployment has been performed.

The initial schema-alignment migration is forward-only and rejects orphan ownership references rather than deleting them. Its new read-only legacy contract-extension mapping and retained conditions ID preserve existing history. Do not run it on a live company database without a reviewed backup and restore plan.
