# LibreNMS Grapher — Custom NOC TV Traffic Dashboard Plugin

[![CI](https://github.com/BadRush/librenms-grapher/actions/workflows/ci.yml/badge.svg)](https://github.com/BadRush/librenms-grapher/actions/workflows/ci.yml)
[![GitHub Release](https://img.shields.io/github/v/release/BadRush/librenms-grapher?label=Release)](https://github.com/BadRush/librenms-grapher/releases)
[![Packagist Version](https://img.shields.io/packagist/v/badrush/librenms-grapher?label=Packagist)](https://packagist.org/packages/badrush/librenms-grapher)
[![Commits Since Release](https://img.shields.io/github/commits-since/BadRush/librenms-grapher/latest)](https://github.com/BadRush/librenms-grapher/commits/main)
[![Packagist Downloads](https://img.shields.io/packagist/dt/badrush/librenms-grapher?label=Downloads)](https://packagist.org/packages/badrush/librenms-grapher)
[![Last Commit](https://img.shields.io/github/last-commit/BadRush/librenms-grapher)](https://github.com/BadRush/librenms-grapher/commits/main)

[![Composer Deps](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/BadRush/librenms-grapher/badges/composer-deps.json)](https://github.com/BadRush/librenms-grapher/actions/workflows/deps.yml)
[![npm Deps](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/BadRush/librenms-grapher/badges/npm-deps.json)](https://github.com/BadRush/librenms-grapher/actions/workflows/deps.yml)
[![Security Audit](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/BadRush/librenms-grapher/badges/security-audit.json)](https://github.com/BadRush/librenms-grapher/actions/workflows/deps.yml)
[![PHP Version](https://img.shields.io/packagist/php-v/badrush/librenms-grapher?logo=php&logoColor=white&color=777BB4)](https://packagist.org/packages/badrush/librenms-grapher)
[![LibreNMS](https://img.shields.io/badge/LibreNMS-26.x%2B%20Plugin%20v2-38bdf8)](https://docs.librenms.org/Extensions/Plugin-System/)
[![License: MIT](https://img.shields.io/badge/License-MIT-22c55e.svg)](./LICENSE)

**LibreNMS Grapher** (`badrush/librenms-grapher`) is a native **LibreNMS Plugin v2** Composer package built for **ISP NOC wallboards and 24/7 TV displays**.

Instead of cluttered dashboards or static images, it renders sharp **`uPlot` Canvas time-series graphs** directly from LibreNMS RRD files (`rrdtool fetch` / `rrdcached`) and live `ports`/`devices` database snapshots — supporting **Single Port**, **Aggregate Sum** (multi-port totals & LACP member sums), and **Multi-Series Overlay** (`in`, `out`, `total`, `both`) in a clean, full-bleed responsive grid.

---

## Preview

### NOC TV Display — Dark Theme (`Sage & Slate` • Smooth Gradient)

![NOC TV Display — Dark Theme (Sage & Slate, Smooth Gradient)](./docs/images/preview-tv-dark.png)

| Light Theme (`Nord Matte` • Mirrored Up/Down) | Live Display Settings Drawer (`s` / `,`) |
| :---: | :---: |
| ![Light Theme — Mirrored Up/Down](./docs/images/preview-tv-light-mirrored.png) | ![Display Settings Drawer](./docs/images/preview-display-settings.png) |

---

## Key Features

- **Clean Full-Bleed NOC TV Display (`/grapher/tv/{slug}`)**:
  - Borderless edge-to-edge viewport with a single-line topbar (`Title | 15m / 1h / 3h / Custom Dropdown | Live Date & Seconds`), flat SVG controls, and auto-fading cursor.
  - Default **`3h`** window with quick switching (`1`–`9`) across `15m`, `1h`, `3h`, `6h`, `12h`, `24h`, `3d`, `7d`, `30d` (plus `48h` compatibility and custom `From–To` ranges).
  - **7 Curated Non-Neon Palettes + Custom Hex Picker**: Low-glare NOC color schemes (`Sage & Slate` default, `Nord Matte`, `Seafoam & Indigo`, `Eucalyptus & Sand`, `Steel & Terracotta`, `Olive & Lavender`, `Classic Vivid`, plus `Custom` IN/OUT hex pickers) tuned for both Dark NOC and Light themes.
  - **4 Graph Render Styles, Smooth Curves & Line Width**: Switch between **`Smooth Gradient`** (soft vertical gradient fade on both IN & OUT with zero vertical crossover walls, default), **`Classic (OUT Line)`**, **`Mirrored (Up/Down)`**, and **`Lines Only`**, with **Smooth Curve** (monotone-clamped cubic spline) vs **Linear Curve** and `Thin` / `Normal` / `Bold` stroke widths — persisted per dashboard, live-adjustable via the TV drawer with reboot-safe `?palette=&style=&curve=&line=` URL params, and matched across `uPlot`, right-click PNG, and server `.png` endpoints.
  - **3-Way Zoom & Custom `N×N` Grid**: `Ctrl+Scroll` proportional grid zoom (`1×1` to viewport max), horizontal drag time-zoom on charts, click-to-inspect **Panel Zoom Modal**, live **Display Settings Drawer** (`s` / `,`) with custom `Cols × Rows` pagination, and **Auto-Carousel** supporting both **single-dashboard page rotation** and multi-dashboard playlists.
  - **Full Keyboard Shortcuts (`?`)**: `←`/`→` paginate within the active dashboard, `p` quick dashboard switcher, `Space` play/pause auto-carousel, `f` fullscreen, `s`/`,` Display Settings, `Ctrl+F`/`/` filter, `a` alert/high-util filter, `Ctrl+0` auto-fit.
- **Native LibreNMS Dashboard Widget (`Grapher Dashboards`)**:
  - Automatically appears in LibreNMS Dashboard → **Add Widgets → Grapher Dashboards** (`/ajax/dash/grapher-list`) with **Compact List** and **Tile Grid** layouts; clicking any dashboard opens `/grapher/tv/{slug}` in a new tab.
  - Unauthenticated direct visits to `/grapher/tv/{slug}` automatically redirect to LibreNMS login and return straight back to the intended TV display after login.
- **Accurate Telemetry & Outage Distinction**:
  - **`DEVICE DOWN`**: Sharp drop to `0 bps` with red border & header status when `devices.status` or `ifOperStatus` goes down.
  - **`NO DATA` (SNMP / RRD Gap)**: Preserves `NaN` as segmented `NO DATA` amber bands (never draws false drops to `0 bps`).
  - **`OFFLINE` Resilience**: If the LibreNMS server becomes unreachable, the TV keeps the last known curves visible, appends an `OFFLINE` gap, and retries automatically.
- **Aggregate & Multi-Series Overlay**:
  - **Aggregate Sum**: Bucket-aligned summation across multiple ports (e.g., `All Upstream = Border-1 + Border-2`, `All IIX`, `Metro-Jabalink`, or LACP physical member ports).
  - **Multi-Series Overlay**: Head-to-head comparison lines on one time axis for `Inbound`, `Outbound`, `Total (In+Out)`, or `Both` (`In` solid + `Out` dashed).
- **Symmetric Capacity & Threshold Scales**:
  - Auto `ifSpeed` detection (or summed `ifSpeed` on aggregates) plus manual symmetric `Capacity / Speed` (`inBps === outBps`).
  - Built-in **`Clean`** and **`DEFAULT`** utilization color scales matching `weathermap-v2`.
- **Right-Click PNG Snapshot & Server `.png` Endpoints**:
  - Right-click any graph card to **`Copy Graph (.png)`** directly to clipboard or **`Save Graph (.png)`** for incident & NOC reports.
  - Embed live server-rendered PNGs directly into LibreNMS **External Images** dashboard widgets via `/grapher/tv/{slug}.png` (full grid) or `/grapher/tv/{slug}/panel/{id}.png` (single panel).
- **Vendor Icons Beside Graph Titles**:
  - Upload raster vendor logos (`PNG`, `JPEG`, `WebP` — SVG strictly rejected) or drop them into `storage/app/grapher/assets/vendors/` and sync via UI or `php artisan grapher:sync-assets`, rendered with full parity across TV Display, right-click PNG, and server `.png`.
- **Visual Web Builder & TV Display Tokens**:
  - Authenticated builder inside LibreNMS with searchable port autocomplete (`hostname`, `ifName`, `ifAlias`), JSON Export/Import, and revocable read-only **TV Display Tokens** (`SHA-256`, constant-time verification) so unattended NOC TVs never hit session timeouts.

---

## Quick Start (LibreNMS 26.x+)

**LibreNMS Grapher** is published on [Packagist](https://packagist.org/packages/badrush/librenms-grapher), so you can install it directly with LibreNMS's built-in CLI plugin manager without configuring any custom Composer repository *(requires PHP `^8.4` / `8.5` with `rrdtool`; no Node.js needed on your LibreNMS server)*.

> **Note:** LibreNMS **Overview → Plugins → Plugin Admin** only manages already-installed plugins (`Enable` / `Disable` / `Settings`). Installing a Plugin v2 Composer package is done via CLI using `./lnms plugin:add` as the `librenms` user (never raw `/usr/bin/composer`).

### Install from Packagist (Recommended)

```bash
su - librenms
cd /opt/librenms
./lnms plugin:add badrush/librenms-grapher
./lnms migrate
php artisan optimize:clear
```

`librenms-grapher` is automatically registered and enabled after installation. Verify it under **Overview → Plugins → Plugin Admin** (click **Settings** to configure editor roles or timezone), then open **Overview → Plugins → LibreNMS Grapher** (or `/grapher`) to create your first NOC TV display.

<details>
<summary>Alternative: Install directly from GitHub (VCS)</summary>

```bash
# --global survives nightly LibreNMS daily.sh
su - librenms
cd /opt/librenms
./scripts/composer_wrapper.php config --global repositories.librenms-grapher vcs https://github.com/BadRush/librenms-grapher
./lnms plugin:add badrush/librenms-grapher '^0.1'
./lnms migrate
php artisan optimize:clear
```

</details>

<details>
<summary>Upgrade, Enable/Disable &amp; Uninstall</summary>

```bash
su - librenms
cd /opt/librenms

# Upgrade to the latest compatible release
./lnms plugin:sync
./lnms migrate
php artisan optimize:clear

# Enable or disable via CLI (also available in Overview → Plugins → Plugin Admin)
./lnms plugin:enable librenms-grapher
./lnms plugin:disable librenms-grapher

# Uninstall
./lnms plugin:remove badrush/librenms-grapher
php artisan optimize:clear
```

</details>

> For a complete step-by-step walkthrough (2 Border + 4 IIX setup, Aggregate & LACP, Multi-Series Overlay, TV Display Tokens, `rrdcached`, and troubleshooting), see **[docs/TUTORIAL.md](./docs/TUTORIAL.md)**.

---

## Permissions & Security

- **Builder & Management (`/grapher`, `/grapher/api/*`)**: Protected by LibreNMS `web` + `auth` middleware and `GrapherDashboardPolicy` (`admin` role, `grapher.edit` permission, or comma-separated roles configured in **Plugin Settings → Editor Roles**).
- **Port Autocomplete**: Enforces LibreNMS `Port::hasAccess($user)` scoping.
- **TV Display (`/grapher/tv/{slug}`)**: Accessible via authenticated LibreNMS session **or** an enabled per-dashboard **TV Display Token** (`?token=...`), validated in constant time (`hash_equals`) against a SHA-256 hash.
- **RRD Path Safety**: `RrdSeriesFetcher` executes `rrdtool fetch` via `Symfony\Component\Process\Process` with strict array arguments and a `realpath` jail inside LibreNMS `rrd_dir`.

---

## Local Development & Verification

```bash
# Build PHP 8.4 + rrdtool verification image
docker build -f docker/Dockerfile.php -t grapher-php:8.4 .

# PHP checks (Pint, PHPStan Level 8, PHPUnit, Composer strict)
docker run --rm -u 1001:100 -e HOME=/tmp -v "$PWD:/workspace" -w /workspace grapher-php:8.4 \
  sh -c "composer validate --strict && composer lint && composer analyse && composer test"

# Frontend checks (vue-tsc, Vitest, Vite production bundle)
docker run --rm -u 1001:100 -e HOME=/tmp -v "$PWD:/workspace" -w /workspace node:22-alpine \
  sh -c "npm ci && npm run typecheck && npm run test && npm run build"
```

---

## Documentation

- [Step-by-Step Tutorial & Operations Guide](./docs/TUTORIAL.md)
- [Changelog](./CHANGELOG.md)
- [Contributing Guidelines](./CONTRIBUTING.md)
- [MIT License](./LICENSE)
