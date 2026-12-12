# Contributing to LibreNMS Grapher

Thank you for contributing to **`badrush/librenms-grapher`**!

## Development Environment

Both PHP 8.4 (with `rrdtool`) and Node 22 toolchains are containerized so you do not need to install PHP or Node.js on your host:

```bash
# 1. Build the PHP 8.4 + rrdtool test image
docker build -f docker/Dockerfile.php -t grapher-php:8.4 .

# 2. Run PHP quality gates (Laravel Pint, PHPStan Level 8, PHPUnit, Composer strict check)
docker run --rm -u 1001:100 -e HOME=/tmp -v "$PWD:/workspace" -w /workspace grapher-php:8.4 \
  sh -c "composer validate --strict && composer lint && composer analyse && composer test"

# 3. Run Frontend quality gates (vue-tsc, Vitest, Vite production build)
docker run --rm -u 1001:100 -e HOME=/tmp -v "$PWD:/workspace" -w /workspace node:22-alpine \
  sh -c "npm ci && npm run typecheck && npm run test && npm run build"
```

## Coding Standards

- **PHP 8.4+ Strict**: Every PHP file under `src/`, `config/`, `database/`, `routes/`, and `tests/` must begin with `declare(strict_types=1);`, pass **PHPStan Level 8** with 0 errors, and pass **Laravel Pint** (`composer lint`).
- **Timestamp Timezone Invariant**: Never format raw Unix timestamps in UTC; always resolve the configured IANA timezone via `LibreNmsBridge::timezone()` (default `Asia/Jakarta`).
- **Telemetry Integrity**: Never coerce RRD `NaN` samples into `0 bps` — preserve `null` gaps so SNMP/poller gaps (`NO DATA`) remain visually distinct from real `DEVICE DOWN` (`0 bps`) outages.
- **Pre-built Frontend Bundle**: Whenever files under `resources/js/` change, run `npm run build` and commit the updated `dist/` directory so LibreNMS operators never need Node.js on production servers.
- **Security**: Never introduce shell interpolation (`exec`/`shell_exec`), skip `realpath` RRD jailing, bypass `GrapherDashboardPolicy` / `Port::hasAccess($user)` checks, or log plaintext TV tokens.

## Pull Request Process

1. Fork the repository and create a branch from `main` (e.g., `feat/quarterly-report-export` or `fix/rrdcached-step-align`).
2. Follow [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `docs:`, `test:`, `refactor:`).
3. Ensure all PHP and Frontend checks pass before opening a Pull Request.
