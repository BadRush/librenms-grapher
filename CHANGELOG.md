# Changelog

All notable changes to **`badrush/librenms-grapher`** will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.2.2] - 2026-12-28

### Added
- **Curated Non-Neon Graph Color Palettes & Custom Hex Picker**: Added 7 curated low-glare palettes (`Sage & Slate` default, `Nord Matte`, `Seafoam & Indigo`, `Eucalyptus & Sand`, `Steel & Terracotta`, `Olive & Lavender`, `Classic Vivid`) plus `Custom` IN/OUT hex color pickers tuned for both Dark NOC and Light themes.
- **4 Graph Render Styles (`graphStyle`)**:
  - `Smooth Gradient` (`gradient`, default): soft vertical gradient fade on both IN & OUT with zero vertical crossover walls.
  - `Classic (OUT Line)` (`in-fill-out-line`): soft vertical gradient fade on IN with a crisp line-only OUT curve (zero fill overlap).
  - `Mirrored (Up/Down)` (`mirrored`): IN fills upward above `0`, OUT fills downward below `0` with positive absolute Y-axis labels and a crisp `0` baseline.
  - `Lines Only` (`lines`): crisp IN & OUT lines with zero fill.
- **Curve & Line Width Controls**: Added `Smooth Curve` (monotone-clamped cubic spline, default) vs `Linear Curve` and 3 line thickness presets (`Thin`, `Normal`, `Bold`).
- **Full Persistence & Overrides**: Palette, Graph Style, Curve, and Line Width are persisted per-dashboard in Builder **Display Settings** (via migration `2026_12_28_000004_add_graph_palette_to_dashboards.php` with graceful fallback if unmigrated), live-adjustable in the TV **Display Settings Drawer** (`s` / `,`) with reboot-safe `?palette=&style=&curve=&line=` URL params, and supported on server `.png` endpoints (`/grapher/tv/{slug}.png` & `/panel/{id}.png`).

### Changed
- **Smooth Overlapping IN/OUT Gradient Rendering**: Replaced flat split-band fills with soft vertical gradient overlays (`~38% → 5%` Dark / `~30% → 4%` Light) + monotone-clamped cubic strokes and muted `95th` dashed lines across `TimeSeriesChart.vue`, `pngExport.ts`, and `GdPngRenderer.php` — eliminating harsh vertical stripe transitions when IN and OUT series cross over.

## [0.2.1] - 2026-12-14

### Changed
- **Full-Bleed Borderless TV Layout**: Removed outer margin and rounded border wrapper around `/grapher/tv/{slug}` so the topbar and graph grid fill the viewport edge-to-edge.
- **Flat Material SVG Topbar Controls**: Replaced uneven Unicode glyphs (`‹`, `›`, `⚙`, `?`, `▶`, `❚❚`) in `TvTopbar.vue` with crisp, subtle 14px flat outline SVG icons (`chevron-left`, `chevron-right`, `play`/`pause`, `sliders`, `help-circle`) and only show page arrows when the active dashboard has more than one page.
- **Focused `←` / `→` Page Navigation**: Pressing Left/Right arrows (or clicking topbar chevrons) now strictly paginates within the active dashboard without switching to another dashboard slug (use `p` for the Quick Dashboard Switcher).

## [0.2.0] - 2026-12-14

### Added
- **Native LibreNMS Dashboard Widget (`Grapher Dashboards`)**: Registered `POST /ajax/dash/grapher-list` (auto-discovered by LibreNMS `Add Widgets`) rendering accessible Grapher displays in **Compact List** or **Tile Grid** layouts, opening `/grapher/tv/{slug}` in a new tab (`target="_blank"`), with standard LibreNMS widget settings (Custom Title, Layout, Refresh Interval).
- **3-Way Zoom & Inspect Mode**:
  - `Ctrl+Scroll` proportional grid zoom (`1×1` fullscreen up to viewport max) + `Ctrl+0` reset to Auto Best-Fit with HUD toast.
  - Click any panel title or `⤢` button to open the focused **Panel Inspect Modal** with independent timeframe selection (`15m..30d`, backed by lightweight `?panel={id}` telemetry fetch), drag time-zoom, and PNG export.
  - Horizontal drag-to-zoom directly on any uPlot chart with `Reset` button / double-click restore.
- **Custom `N×N` Grid, Live Display Settings Drawer & Single-Dashboard Auto-Carousel**:
  - Live **Display Settings Drawer** (`s` / `,`) on `/grapher/tv/{slug}` with `Auto` / `1×1`..`4×3` presets, custom `Cols × Rows` (`1–6 × 1–6`), `Slides (Paginated)` vs `Scroll`, custom chart height, reboot-safe URL copy, and **Auto-Carousel** supporting **single-dashboard page rotation** (`This Dashboard Only`, e.g., cycling pages within Backbone alone) as well as multi-dashboard playlists.
  - Exposed **Carousel Interval** (`15s`–`300s`) in Builder Display Settings and added `3d` / `30d` timeframes (`1`–`9` shortcuts synced with `BadRush/smoker`).
- **Full NOC Keyboard Shortcuts**: Adopted `←`/`→` (prev/next page & cross-dashboard at ends), `Space` (play/pause auto-carousel), `f` (fullscreen), `p` (Quick Dashboard Switcher), `s`/`,` (Display Settings), `Ctrl+F`/`/` (graph search), `a` (alert/down/≥80% filter), `1`–`9` (timeframes), `?` (cheatsheet modal), and smart `Esc` cascade.

### Changed
- **Seamless Dual-Solid Split-Band IN/OUT Rendering**: Both Inbound (green) and Outbound (blue) series now render as contiguous solid translucent areas with the smaller series always cleanly in front and crisp `2px` strokes on top — zero hidden OUT lines and zero vertical alpha seams across `TimeSeriesChart.vue`, `pngExport.ts`, and `GdPngRenderer.php` (Dark & Light themes).
- **Guest Login Redirect with Intended URL**: Unauthenticated browser visits to `/grapher/tv/{slug}` (without `?token=`) now redirect to the LibreNMS login page via `redirect()->guest()` and return directly to the requested TV display immediately after login, while invalid tokens, `.png` snapshots, and JSON APIs remain strictly `403`.
- **95th Percentile Enabled by Default**: New panels in Builder and `PanelDef` now default to `show95th: true`.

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
