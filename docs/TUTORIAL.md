# LibreNMS Grapher — Tutorial & Operations Guide

This guide walks you through installing **`badrush/librenms-grapher`** on LibreNMS 26.x+, configuring NOC TV dashboards (including **2 Border Routers + 4 IIX**, **Aggregate Sum**, **LACP**, and **Multi-Series Overlay**), enabling unattended TV displays, and exporting graphs.

---

## 1. Installation & Upgrades on LibreNMS 26.x+

Always run plugin commands as the `librenms` user from `/opt/librenms` using LibreNMS's wrappers (`./scripts/composer_wrapper.php` and `./lnms plugin:add`):

### Install Directly via LibreNMS Plugin CLI (Packagist — Recommended)

Because `badrush/librenms-grapher` is published on [Packagist](https://packagist.org/packages/badrush/librenms-grapher), you can add it directly with `./lnms plugin:add` (no extra Composer repository configuration required):

```bash
su - librenms
cd /opt/librenms

./lnms plugin:add badrush/librenms-grapher
./lnms migrate
php artisan optimize:clear
```

### Alternative: Install from GitHub (VCS Repository)

```bash
su - librenms
cd /opt/librenms

./scripts/composer_wrapper.php config --global repositories.librenms-grapher vcs https://github.com/BadRush/librenms-grapher
./lnms plugin:add badrush/librenms-grapher '^0.1'
./lnms migrate
php artisan optimize:clear
```

### Enable the Plugin in LibreNMS

1. Log in as an administrator and go to **Overview → Plugins → Plugin Admin**.
2. Enable **`librenms-grapher`**.
3. Open **Plugin Settings** (`/plugin/settings/librenms-grapher`) to optionally configure:
   - **Editor Roles**: comma-separated LibreNMS roles (e.g., `noc-engineer, netops`) allowed to edit dashboards.
   - **Display Timezone**: IANA timezone for TV clocks and graph axes (defaults to `Asia/Jakarta`).

### Upgrading & Nightly `daily.sh`

When releasing updates or syncing plugins on LibreNMS:

```bash
cd /opt/librenms
./lnms plugin:sync
./lnms migrate
php artisan optimize:clear
```

Because `dist/` is pre-built inside the Composer package, **Node.js and Vite are never required on your LibreNMS server**.

---

## 2. Building Your First NOC TV Dashboard (2 Border + 4 IIX)

1. Open **Overview → Plugins → LibreNMS Grapher** (or navigate to `/grapher`).
2. In **Display Settings** (left column):
   - **Dashboard Title**: `Upstream & IIX — Core NOC`
   - **Default Range**: `3h` *(quick presets: `15m`, `1h`, `3h`, plus `Custom ▾` for `6h`–`7d` or custom `From–To`)*
   - **Refresh**: `60s`
   - **Grid Columns**: `3 Columns` (ideal for a `3×2` grid on 1080p / 4K TVs)
   - **Theme**: `Dark NOC` (or `Light LibreNMS`)
   - **Auto-Carousel**: keep `OFF (Pinned)` so the TV remains fixed on this dashboard.
3. In **Grid Panels** (middle column), add 6 panels:
   - `Border-1 · Indosat` (`Single Port`) → search `border1` or `Indosat` in **LibreNMS Port Target(s)**
   - `Border-2 · Telin` (`Single Port`)
   - `IIX-1 · JKT-CIX` (`Single Port`)
   - `IIX-2 · OpenIXP` (`Single Port`)
   - `IIX-3 · IIX-APJII` (`Single Port`)
   - `IIX-4 · CDIX` (`Single Port`)
4. Click **Save Dashboard**, then click **Open TV Display**.

---

## 3. Aggregate Sum Panels (Upstream, IIX, Metro & LACP)

Use **Aggregate Sum** whenever you want the **combined total bandwidth** of multiple links rendered as a single `In / Out` graph:

- **All Upstream Total**:
  - **Panel Type**: `Aggregate Sum (Multi-Port / LACP)`
  - **Ports**: select `Border-1` + `Border-2`
  - **Capacity / Speed**: `Auto (ifSpeed)` automatically sums both port speeds (e.g., `10G + 10G = 20G`).
- **All IIX Total** / **Metro-Jabalink Total**:
  - Select all 4 IIX ports (`40G` auto-sum) or `Path-A + Path-B` (`20G`).
- **LACP Monitoring (2 Options)**:
  1. **Logical Bundle Interface**: use `Single Port` and select the router/switch aggregate port (`ae0`, `Bundle-Ether1`, or `Port-Channel10`).
  2. **Physical Member Sum**: if your switch does not expose accurate bundle counters, use `Aggregate Sum` and select all physical member interfaces (e.g., `xe-0/0/4` + `xe-0/0/5`) — the backend aligns timestamps by RRD step before summing.

---

## 4. Comparing Links with Multi-Series Overlay

Use **Multi-Series Overlay** when you want to **compare ports side-by-side** on the same time axis (without summing them):

1. Set **Panel Type** to `Multi-Series Overlay`.
2. Choose **Overlay Direction / Metric**:
   - **Inbound (`Rx` only)**: ideal for checking BGP inbound load balance (`Border-1` vs `Border-2`) or comparing `IIX-1..4` utilization.
   - **Outbound (`Tx` only)**: compare egress distribution across upstream/peering links.
   - **Total (`In + Out`)**: compare combined load per port.
   - **Both (`In = Solid, Out = Dashed`)**: best for 2-port comparisons (e.g., `Border-1` vs `Border-2` In+Out simultaneously).
3. Select 2–4 ports in **LibreNMS Port Target(s)**.

---

## 5. Symmetric Capacity & Threshold Scales

### Capacity / Speed
- **`Auto (ifSpeed)`**: reads `ifSpeed` / `ifHighSpeed` directly from LibreNMS.
- **`Manual (Symmetric In/Out)`**: enter a single `Speed Capacity (Gbps)` value (sets `inBps === outBps`). Useful when a physical `10G` port has a committed CIR of `4G` or `5G` so utilization percentages reflect real capacity.

### Threshold Scale
- **`Clean`** *(default)*: `0–50%` Green, `50–70%` Lime, `70–85%` Amber, `85–95%` Orange, `95–100%` Red.
- **`DEFAULT`**: classic PHP Network Weathermap 0.98a 9-stop scale.

The active stop color subtly highlights the `2px` top card bar and header utilization percentage without cluttering the graph area.

---

## 6. Unattended 24/7 TV Setup (TV Display Token)

To prevent browser sessions from expiring on Raspberry Pi / Mini PC / Smart TV displays:

1. In the Builder's **Display Settings**, click **Rotate Token**.
2. Copy the generated URL (e.g., `https://librenms.example.com/grapher/tv/upstream-iix?token=lg_...`).
3. Open that URL in fullscreen mode on your NOC TV browser (`chromium --kiosk` / fullscreen F11).
4. To revoke access immediately if a screen is decommissioned or a URL leaks, click **Revoke** or **Rotate Token** in the Builder.

---

## 7. Reading Outages vs. Telemetry Gaps & Copying PNGs

| Visual State | Meaning | Behavior |
| :--- | :--- | :--- |
| **`DEVICE DOWN · 0%`** (Red border & `0 bps` flatline) | LibreNMS reports device or port `DOWN` | Shows exact drop to `0 bps`; healthy cards stay normal |
| **`STALE Xm` + `NO DATA` amber band** | SNMP timeout or `rrdcached` delay (`NaN` in RRD beyond `2 × step + 60s`) | Graph breaks cleanly instead of dropping falsely to `0`; `Cur` shows `--` |
| **`OFFLINE` in Topbar + trailing amber band** | TV browser cannot reach LibreNMS API | Retains last rendered curves on screen and retries automatically |

> **Note on RRD resolution & staleness**: LibreNMS polls every 5 minutes (`300s`) by default, so each point on the graph represents a 5-minute RRD bucket. `GRAPHER_STALENESS_SECONDS` defaults to `0` (auto = `2 × RRD step + 60s`, i.e., 11 minutes for 5-minute polling); set a positive integer in `.env` if you want a fixed override.

### Copying Graphs for Reports & LibreNMS Dashboard Widgets (`.png`)

- **Right-click PNG**: Right-click any card on the TV display to **Copy Graph (.png)** or **Save Graph (.png)**.
- **LibreNMS External Images Widget**:
  1. Add an **External Images** widget on your LibreNMS Home Dashboard.
  2. Set the image URL to `/grapher/tv/{slug}.png?token=...` (full dashboard) or `/grapher/tv/{slug}/panel/{id}.png?token=...` (single panel). Optional query parameters: `&range=3h`, `&theme=light` or `&theme=dark`.
- **Vendor Icons**: Upload `PNG/JPG/WebP` logos in **Panel Inspector → Vendor Icon**, or drop files into `storage/app/grapher/assets/vendors/` and click **Sync vendors/** (or run `php artisan grapher:sync-assets`).
- **Right-click any graph card** on the TV Display and click **`Copy Graph (.png)`** (or **`Save Graph (.png)`**).
- The exported PNG includes the card title, capacity/utilization, active timeframe, crisp chart, and `Cur / Avg / Max / 95th` stats on a solid background, ready to paste into incident reports, Telegram/Slack, or documents.
- **Operator Shortcut**: `Double-Click` any Single Port card to open that port's native LibreNMS detail page in a new tab.

---

## 8. Troubleshooting

- **Graphs show `NO DATA` on a newly installed LibreNMS**:
  - Verify `rrd_dir` and `rrdcached` settings in LibreNMS `config.php` or `.env`.
  - Confirm the `librenms` PHP-FPM / web user has read permissions on `/opt/librenms/rrd` (or access to the `rrdcached` socket/TCP daemon) and that `rrdtool` is installed (`which rrdtool`).
- **`15m` timeframe looks sparse**:
  - Check whether LibreNMS 1-minute polling (`step=60`) is enabled. On 5-minute (`step=300`) RRDs, a `15m` window naturally contains 3–4 RRD buckets plus the latest live `ports` counter.
