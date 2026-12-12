# LibreNMS Grapher (`badrush/librenms-grapher`)

Clean NOC TV traffic dashboard and custom graph builder plugin for **LibreNMS 26.x+**.

## Features

- **Clean NOC TV Display**: Uncluttered grid cards (`Single Port`, `Aggregate Sum`, `Multi-Series Overlay`) with `3h` default timeframe (`15m`, `1h`, `3h`, `6h`, `12h`, `24h`, `48h`, `7d`, and `Custom`), live seconds clock, and LibreNMS-native `port_bits` graph styling without glow.
- **Accurate RRD & Live DB Telemetry**: Reads `rrdtool fetch` (`rrdcached`-aware, `realpath`-jailed) + LibreNMS `ports`/`devices` tables, distinguishing `DEVICE DOWN` (`0 bps`) from `NO DATA` (`NaN` SNMP/RRD gaps) and `OFFLINE` (server disconnect).
- **Symmetric Capacity & Threshold Scales**: `ifSpeed` auto-detection or symmetric manual speed (`inBps === outBps`) paired with `Clean` and `DEFAULT` threshold color scales.
- **Right-Click PNG Export**: Right-click any graph card to copy or save a self-contained `.png` snapshot for NOC reporting.
- **Visual Web Builder & TV Tokens**: Authenticated builder inside LibreNMS with port search autocomplete, JSON Export/Import, and revocable read-only TV Display Tokens.

## Installation on LibreNMS 26.x+

```bash
cd /opt/librenms
./scripts/composer_wrapper.php require badrush/librenms-grapher
./lnms plugin:add badrush/librenms-grapher
```
