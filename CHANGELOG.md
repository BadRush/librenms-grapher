# Changelog

All notable changes to **`badrush/librenms-grapher`** will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.6] - 2026-12-13

### Changed
- **Title-Based Dashboard Slugs & Rename Support**: New dashboards in `BuilderApp.vue` and `DashboardController::apiStore()` automatically derive their `/grapher/tv/{slug}` URL from `Dashboard Title` (fixing `new-noc-display-2`), and existing dashboards can now be renamed via the editable **URL Slug** field + **From Title** button in **Display Settings**.
- **High-Contrast Aspect-Preserving Vendor Logos**: Vendor logos in `GraphCard.vue`, `pngExport.ts`, and `GdPngRenderer.php` now preserve their natural aspect ratio (up to `44×16px`) inside a crisp light pill backdrop so dark-text horizontal ISP logos remain clearly legible on both Dark NOC and Light themes.

## [0.1.5] - 2026-12-13

### Added
- **Server-Side GD `.png` Endpoints**: Added `/grapher/tv/{slug}.png` (full dashboard grid) and `/grapher/tv/{slug}/panel/{id}.png` (single `640×310` card) rendered by `GdPngRenderer` using bundled DejaVu fonts, supporting Dark/Light themes (`?theme=light|dark`), `TvTokenOrAuth` (`?token=...`), `Cache::flexible`, and `ETag`/`304` — ready for LibreNMS **External Images** dashboard widgets.
- **Vendor Icons Beside Graph Titles**: Added `grapher_assets` table, `AssetStorageService` (raster-only PNG/JPEG/WebP re-encoded via GD, SVG strictly rejected, SHA-256 deduplicated), `php artisan grapher:sync-assets` + UI `Sync vendors/` button, `VendorIconPicker.vue` in `PanelInspector.vue`, and 3-way rendering parity across `GraphCard.vue`, `pngExport.ts`, and `GdPngRenderer.php`.

### Changed
- Added `ext-gd` to `composer.json` and `lg-light` theme class support to `BuilderApp.vue`.

## [0.1.4] - 2026-12-13

### Fixed
- **Stable `Cur` Readouts & No False Trailing `NO DATA` Gap**: Trimmed not-yet-polled trailing `NaN` RRD buckets (when age is within `2 × step + 60s` grace) instead of marking healthy graphs as `tailMissing` / `Cur --` / `0.0%` between 5-minute LibreNMS poller runs.
- **Complete-Bucket Tail Alignment on Aggregate & Overlay Panels**: Aggregate Sum and Multi-Series Overlay tails are trimmed to the latest bucket where all active (non-down) member ports have valid samples, preventing false right-edge dips when ports finish polling at different seconds.

### Changed
- **Dynamic Staleness Threshold**: `GRAPHER_STALENESS_SECONDS` now defaults to `0` (auto: `2 × RRD step + 60s`, i.e., 11 minutes for 5-minute polling, 3 minutes for 1-minute polling). Setting `GRAPHER_STALENESS_SECONDS > 0` still enforces a fixed threshold.
- **Round X-Axis Time Ticks**: X-axis splits in both the uPlot TV display and PNG exports now snap to round, timezone-aligned intervals per range (`15m` → `5m`, `1h` → `10m`, `3h` → `30m`, `6h` → `1h`, `12h` → `2h`, `24h` → `4h`, `48h` → `8h`, `7d` → `1d`).

## [0.1.3] - 2026-12-13

### Changed
- **Flexible Decimal Capacity Input**: Manual `Speed Capacity (Gbps)` in `PanelInspector.vue` now accepts arbitrary fractional speeds (e.g. `1.3`, `1,3`, `1.25`, `0.5` Gbps) using `inputmode="decimal"` with automatic comma-to-dot normalization, and displays clean fractional capacity labels (`1.3G`, `1.25G`).
- **95th Percentile Hidden by Default**: New panels now default to `show95th: false`, and disabling `Show 95th` hides both the dashed 95th line and the `95th` footer readout in TV cards and PNG exports.

## [0.1.2] - 2026-12-13

### Fixed
- Fixed blank uPlot graph `<canvas>` on TV displays caused by `.uplot .u-wrap { width: 100% !important }` collapsing inside `.uplot { width: min-content }` to `0px` width. Now `.uplot { width: 100% }` lets uPlot's inline pixel sizing on `.u-wrap` and `<canvas>` render cleanly.

## [0.1.1] - 2026-12-13

### Added
- **Shared Playlist TV Tokens (`grapher_tv_tokens`)**: Multi-dashboard read-only TV tokens scoped to selected dashboards so Auto-Carousel rotates cleanly without `403` errors or session timeouts.
- **Bounded Parallel `rrdtool fetch` Pool**: `RrdSeriesFetcher::fetchMany()` executes up to 4 concurrent `rrdtool` processes (`GRAPHER_RRD_CONCURRENCY`) to accelerate multi-port dashboards while protecting LibreNMS poller I/O.
- **Builder `Duplicate`, `Delete`, & Playlist Token Controls**: Full dashboard lifecycle management directly in the Visual Web Builder UI.
- **GitHub Actions CI & Release Workflows**: Automated PHP 8.4/8.5 (`Pint`, `PHPStan Level 8`, `PHPUnit` with real `rrdtool`), Node 22 (`vue-tsc`, `Vitest`, `vite build`, `git diff --exit-code dist/`), and tag-triggered GitHub Releases.

### Changed
- **Stale-While-Revalidate Caching**: `TvController::data()` now uses Laravel `Cache::flexible()` (`30s` fresh, `120s` stale grace) to prevent multi-TV cache stampedes.
- **Poller Safety Isolation**: Batched single-query `LibreNmsPortRepository::findMany()`, per-request port/RRD deduplication in `SeriesAggregator`, `runningInConsole()` guard on permission seeding, `5s` RRD fail-fast timeout, and background-tab pause in `TvApp.vue`.
- **Flicker-Free TV Updates**: `TimeSeriesChart.vue` now calls `uPlot.setData()` on routine telemetry refreshes instead of recreating the plot instance.

### Fixed
- Added `AbortController` + `12s` timeout to `TvApp.vue` telemetry requests and switched prolonged `OFFLINE` handling to a single sliding trailing point (zero unbounded array growth on 24/7 TVs).
- Fixed `Custom Range` default datetime inputs in `TvTopbar.vue` to format in the configured display timezone instead of UTC.

## [0.1.0] - 2026-12-12

### Added
- Initial standalone LibreNMS Plugin v2 release (`badrush/librenms-grapher`).
- Clean NOC TV Display (`/grapher/tv/{slug}`) with `uPlot` Canvas rendering (LibreNMS-native `port_bits` style, zero glow), `3h` default timeframe (`15m`–`7d` + `Custom`), live seconds clock, `DEVICE DOWN` vs `NO DATA` vs `OFFLINE` states, and right-click `Copy/Save Graph (.png)`.
- Support for **Single Port**, **Aggregate Sum** (step-bucket aligned totals & LACP member sums), and **Multi-Series Overlay** (`in`, `out`, `total`, `both`).
- Visual Web Builder with `Display Settings`, symmetric `Capacity / Speed` (`ifSpeed` or manual), `Clean` & `DEFAULT` threshold scales, port search autocomplete, JSON Export/Import, and revocable TV Display Tokens.
