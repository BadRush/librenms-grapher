import { computeNanGaps, computeTimeSplits, formatAxisTick, formatBps, formatCapacity } from '@/shared/format';
import type { PanelTelemetry, ThemeMode } from '@/shared/types';

function loadVendorIcon(url: string | null | undefined): Promise<HTMLImageElement | null> {
    if (!url) return Promise.resolve(null);
    return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = url;
    });
}

export function renderCardToPngBlob(
    panel: PanelTelemetry,
    rangeLabel: string,
    theme: ThemeMode,
    timezone: string,
): Promise<Blob | null> {
    return loadVendorIcon(panel.iconUrl).then(
        (iconImg) =>
            new Promise((resolve) => {
        const isLight = theme === 'light';
        const W = 640;
        const H = 310;
        const dpr = 2;

        const canvas = document.createElement('canvas');
        canvas.width = W * dpr;
        canvas.height = H * dpr;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            resolve(null);
            return;
        }
        ctx.scale(dpr, dpr);

        const bg = isLight ? '#ffffff' : '#131b2b';
        const border = isLight ? '#cbd5e1' : '#1e293b';
        const fg = isLight ? '#0f172a' : '#f8fafc';
        const muted = isLight ? '#475569' : '#94a3b8';
        const gridColor = isLight ? 'rgba(15, 23, 42, 0.10)' : 'rgba(148, 163, 184, 0.14)';
        const inFill = isLight ? 'rgba(0, 204, 0, 0.72)' : 'rgba(22, 163, 74, 0.72)';
        const inLine = isLight ? '#009900' : '#22c55e';
        const outLine = isLight ? '#0000ff' : '#38bdf8';

        const frameColor =
            panel.status === 'down'
                ? '#ef4444'
                : panel.status === 'stale' || panel.status === 'offline'
                  ? '#f59e0b'
                  : border;

        ctx.fillStyle = bg;
        ctx.fillRect(0, 0, W, H);
        ctx.strokeStyle = frameColor;
        ctx.lineWidth = 2;
        ctx.strokeRect(1, 1, W - 2, H - 2);

        ctx.fillStyle = panel.scaleColor;
        ctx.fillRect(0, 0, W, 3);

        let titleX = 16;
        if (iconImg && iconImg.naturalWidth > 0 && iconImg.naturalHeight > 0) {
            const scale = Math.min(44 / iconImg.naturalWidth, 16 / iconImg.naturalHeight);
            const drawW = Math.max(8, Math.round(iconImg.naturalWidth * scale));
            const drawH = Math.max(8, Math.round(iconImg.naturalHeight * scale));
            const pillW = drawW + 8;
            const pillH = 20;
            const pillY = 14;
            ctx.fillStyle = '#f8fafc';
            ctx.fillRect(titleX, pillY, pillW, pillH);
            ctx.strokeStyle = '#cbd5e1';
            ctx.lineWidth = 1;
            ctx.strokeRect(titleX + 0.5, pillY + 0.5, pillW - 1, pillH - 1);
            ctx.drawImage(iconImg, titleX + 4, pillY + Math.round((pillH - drawH) / 2), drawW, drawH);
            titleX += pillW + 8;
        }
        ctx.font = '600 14px system-ui, -apple-system, sans-serif';
        ctx.fillStyle = fg;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        ctx.fillText(panel.title, titleX, 24);

        const capLabel = formatCapacity(panel.capacityBps);
        const headerRight =
            panel.status === 'down'
                ? `DEVICE DOWN · 0% · ${rangeLabel}`
                : panel.status === 'offline'
                  ? `${capLabel} · OFFLINE · ${rangeLabel}`
                  : panel.status === 'stale'
                    ? `${capLabel} · STALE ${panel.staleMinutes ?? 1}m · ${rangeLabel}`
                    : `${capLabel} · ${panel.utilizationPct.toFixed(1)}% · ${rangeLabel}`;

        ctx.font = '600 13px ui-monospace, SFMono-Regular, Menlo, monospace';
        ctx.fillStyle = panel.scaleColor;
        ctx.textAlign = 'right';
        ctx.fillText(headerRight, W - 16, 24);

        ctx.strokeStyle = border;
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(0, 44);
        ctx.lineTo(W, 44);
        ctx.stroke();

        // Draw plot area
        const padL = 56;
        const padR = 16;
        const padT = 54;
        const padB = 244;
        const plotW = W - padL - padR;
        const plotH = padB - padT;

        const ts = panel.timestamps;
        if (ts.length >= 2) {
            let rawMax = 1_000_000;
            if (panel.overlaySeries) {
                for (const s of panel.overlaySeries) {
                    for (const v of s.values) {
                        if (v !== null && v > rawMax) rawMax = v;
                    }
                }
            } else {
                for (const v of panel.inBps ?? []) {
                    if (v !== null && v > rawMax) rawMax = v;
                }
                for (const v of panel.outBps ?? []) {
                    if (v !== null && v > rawMax) rawMax = v;
                }
            }

            const yMax =
                panel.yAxisMode === 'capacity' && panel.capacityBps > 0
                    ? panel.capacityBps
                    : Math.max(1_000_000, rawMax * 1.15);

            const xFor = (i: number): number => padL + (i / (ts.length - 1)) * plotW;
            const yFor = (bps: number): number =>
                padT + plotH - (Math.min(yMax, Math.max(0, bps)) / yMax) * plotH;

            ctx.font = '12px ui-monospace, SFMono-Regular, Menlo, monospace';
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';
            for (let i = 0; i <= 4; i++) {
                const v = (yMax / 4) * i;
                const y = Math.round(yFor(v)) + 0.5;
                ctx.strokeStyle = gridColor;
                ctx.beginPath();
                ctx.moveTo(padL, y);
                ctx.lineTo(padL + plotW, y);
                ctx.stroke();
                ctx.fillStyle = muted;
                ctx.fillText(formatBps(v), padL - 6, y);
            }

            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            const minTs = ts[0] ?? 0;
            const maxTs = ts[ts.length - 1] ?? minTs;
            const spanTs = Math.max(1, maxTs - minTs);
            const xForTs = (t: number): number => padL + ((t - minTs) / spanTs) * plotW;
            const splits = computeTimeSplits(minTs, maxTs, rangeLabel, timezone);
            for (const splitTs of splits) {
                const x = Math.round(xForTs(splitTs)) + 0.5;
                if (x < padL || x > padL + plotW) continue;
                ctx.strokeStyle = gridColor;
                ctx.beginPath();
                ctx.moveTo(x, padT);
                ctx.lineTo(x, padB);
                ctx.stroke();
                ctx.fillStyle = muted;
                ctx.fillText(formatAxisTick(splitTs, rangeLabel, timezone), x, padB + 4);
            }

            const gapSample = panel.overlaySeries
                ? (panel.overlaySeries[0]?.values ?? [])
                : (panel.inBps ?? []);
            const gaps = computeNanGaps(ts, gapSample);
            for (const [gs, ge] of gaps) {
                const gx1 = xFor(Math.max(0, gs - 0.5));
                const gx2 = xFor(Math.min(ts.length - 1, ge + 0.5));
                ctx.fillStyle = 'rgba(245, 158, 11, 0.12)';
                ctx.fillRect(gx1, padT, Math.max(2, gx2 - gx1), plotH);
            }

            if (panel.overlaySeries) {
                for (const s of panel.overlaySeries) {
                    ctx.save();
                    if (s.dashed) ctx.setLineDash([5, 3]);
                    ctx.strokeStyle = s.color;
                    ctx.lineWidth = s.dashed ? 1.5 : 1.8;
                    let drawing = false;
                    ctx.beginPath();
                    s.values.forEach((v, i) => {
                        if (v === null) {
                            drawing = false;
                            return;
                        }
                        if (!drawing) {
                            ctx.moveTo(xFor(i), yFor(v));
                            drawing = true;
                        } else {
                            ctx.lineTo(xFor(i), yFor(v));
                        }
                    });
                    ctx.stroke();
                    ctx.restore();
                }
            } else {
                const inArr = panel.inBps ?? [];
                const outArr = panel.outBps ?? [];
                // Draw segmented In area + Out line
                let segStart: number | null = null;
                const drawSeg = (from: number, to: number): void => {
                    ctx.beginPath();
                    ctx.moveTo(xFor(from), yFor(0));
                    for (let i = from; i <= to; i++) {
                        ctx.lineTo(xFor(i), yFor(inArr[i] ?? 0));
                    }
                    ctx.lineTo(xFor(to), yFor(0));
                    ctx.closePath();
                    ctx.fillStyle = inFill;
                    ctx.fill();

                    ctx.beginPath();
                    for (let i = from; i <= to; i++) {
                        if (i === from) ctx.moveTo(xFor(i), yFor(inArr[i] ?? 0));
                        else ctx.lineTo(xFor(i), yFor(inArr[i] ?? 0));
                    }
                    ctx.strokeStyle = inLine;
                    ctx.lineWidth = 1.25;
                    ctx.stroke();

                    ctx.beginPath();
                    for (let i = from; i <= to; i++) {
                        if (i === from) ctx.moveTo(xFor(i), yFor(outArr[i] ?? 0));
                        else ctx.lineTo(xFor(i), yFor(outArr[i] ?? 0));
                    }
                    ctx.strokeStyle = outLine;
                    ctx.lineWidth = 1.6;
                    ctx.stroke();
                };

                for (let i = 0; i < ts.length; i++) {
                    if (inArr[i] !== null && inArr[i] !== undefined) {
                        if (segStart === null) segStart = i;
                    } else if (segStart !== null) {
                        drawSeg(segStart, i - 1);
                        segStart = null;
                    }
                }
                if (segStart !== null) {
                    drawSeg(segStart, ts.length - 1);
                }

                if (panel.show95th && panel.stats) {
                    const y95 = Math.round(yFor(panel.stats.in.p95)) + 0.5;
                    ctx.save();
                    ctx.setLineDash([4, 3]);
                    ctx.strokeStyle = '#ef4444';
                    ctx.lineWidth = 1;
                    ctx.beginPath();
                    ctx.moveTo(padL, y95);
                    ctx.lineTo(padL + plotW, y95);
                    ctx.stroke();
                    ctx.restore();
                }
            }
        }

        // Footer divider & stats
        ctx.strokeStyle = border;
        ctx.beginPath();
        ctx.moveTo(0, 258);
        ctx.lineTo(W, 258);
        ctx.stroke();

        ctx.font = '500 12px ui-monospace, SFMono-Regular, Menlo, monospace';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';

        if (panel.overlaySeries) {
            panel.overlaySeries.slice(0, 4).forEach((s, idx) => {
                const col = idx % 2;
                const row = Math.floor(idx / 2);
                const x = col === 0 ? 16 : 330;
                const y = row === 0 ? 274 : 295;
                ctx.fillStyle = s.color;
                ctx.fillRect(x, y - 4, 8, 8);
                ctx.fillStyle = fg;
                ctx.fillText(s.label.slice(0, 18), x + 14, y);
                ctx.fillStyle = muted;
                ctx.fillText(`Cur ${formatBps(s.stats.cur)} · Max ${formatBps(s.stats.max)}`, x + 150, y);
            });
        } else if (panel.stats) {
            ctx.font = '600 12px ui-monospace, SFMono-Regular, Menlo, monospace';
            ctx.fillStyle = inLine;
            ctx.fillText('IN', 16, 274);
            ctx.fillStyle = outLine;
            ctx.fillText('OUT', 16, 295);

            ctx.font = '500 12px ui-monospace, SFMono-Regular, Menlo, monospace';
            const s = panel.stats;
            const cols = panel.show95th
                ? [
                      { label: 'Cur', inV: formatBps(s.in.cur), outV: formatBps(s.out.cur), x: 70 },
                      { label: 'Avg', inV: formatBps(s.in.avg), outV: formatBps(s.out.avg), x: 205 },
                      { label: 'Max', inV: formatBps(s.in.max), outV: formatBps(s.out.max), x: 340 },
                      { label: '95th', inV: formatBps(s.in.p95), outV: formatBps(s.out.p95), x: 475 },
                  ]
                : [
                      { label: 'Cur', inV: formatBps(s.in.cur), outV: formatBps(s.out.cur), x: 90 },
                      { label: 'Avg', inV: formatBps(s.in.avg), outV: formatBps(s.out.avg), x: 265 },
                      { label: 'Max', inV: formatBps(s.in.max), outV: formatBps(s.out.max), x: 440 },
                  ];
            for (const c of cols) {
                ctx.fillStyle = muted;
                ctx.fillText(c.label, c.x, 274);
                ctx.fillText(c.label, c.x, 295);
                ctx.fillStyle = fg;
                ctx.fillText(c.inV, c.x + 38, 274);
                ctx.fillText(c.outV, c.x + 38, 295);
            }
        }

        canvas.toBlob((blob) => resolve(blob), 'image/png');
            }),
    );
}

export async function copyOrDownloadPanelPng(
    panel: PanelTelemetry,
    rangeLabel: string,
    theme: ThemeMode,
    timezone: string,
    mode: 'copy' | 'save',
): Promise<'copied' | 'saved'> {
    const blob = await renderCardToPngBlob(panel, rangeLabel, theme, timezone);
    if (!blob) {
        return 'saved';
    }

    if (mode === 'copy' && typeof navigator !== 'undefined' && navigator.clipboard && typeof ClipboardItem !== 'undefined') {
        try {
            await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
            return 'copied';
        } catch {
            // Fall back to download if clipboard access is denied
        }
    }

    const safeName = panel.title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'graph';
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${safeName}-${rangeLabel}.png`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    return 'saved';
}
