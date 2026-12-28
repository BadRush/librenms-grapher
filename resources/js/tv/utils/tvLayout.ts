import {
    DEFAULT_CURVE_MODE,
    DEFAULT_GRAPH_PALETTE,
    DEFAULT_GRAPH_STYLE,
    DEFAULT_LINE_WIDTH,
    normalizeCurveMode,
    normalizeGraphPalette,
    normalizeGraphStyle,
    normalizeLineWidth,
    sanitizeHexColor,
    TV_TIMEFRAMES,
} from '@/shared/format';
import type { GraphCurveMode, GraphLineWidth, GraphPaletteId, GraphStyle, TvBootstrap } from '@/shared/types';

export type TvFlowMode = 'slides' | 'scroll';
export type TvRotateScope = 'dashboard' | 'all';

export interface TvDisplayPrefs {
    mode: 'auto' | 'custom';
    cols: number;
    rows: number;
    flow: TvFlowMode;
    rotateSec: number;
    rotateScope: TvRotateScope;
    chartHeight: number;
    gridZoom: number;
    colorPalette: GraphPaletteId;
    customInColor: string | null;
    customOutColor: string | null;
    graphStyle: GraphStyle;
    curveMode: GraphCurveMode;
    lineWidth: GraphLineWidth;
}

export interface TvZoomStep {
    cols: number;
    rows: number;
    capacity: number;
    cardWidth: number;
    cardHeight: number;
    chartHeight: number;
}

export interface ResolvedTvGrid {
    cols: number;
    rows: number;
    cardsPerPage: number;
    chartHeight: number;
    isSlides: boolean;
    label: string;
}

export const GRID_PRESETS: ReadonlyArray<{ key: string; label: string; cols: number; rows: number }> = [
    { key: 'auto', label: 'Auto', cols: 0, rows: 0 },
    { key: '1x1', label: '1×1', cols: 1, rows: 1 },
    { key: '2x2', label: '2×2', cols: 2, rows: 2 },
    { key: '3x2', label: '3×2', cols: 3, rows: 2 },
    { key: '3x3', label: '3×3', cols: 3, rows: 3 },
    { key: '4x2', label: '4×2', cols: 4, rows: 2 },
    { key: '4x3', label: '4×3', cols: 4, rows: 3 },
    { key: '2x3', label: '2×3', cols: 2, rows: 3 },
];

export const ROTATE_OPTIONS = [0, 15, 30, 60, 120] as const;

const GRID_GAP_PX = 12;
const CARD_CHROME_H = 82;
const MIN_CHART_H = 112;
const MIN_ZOOM_CARD_W = 280;
const MIN_RATIO = 1.85;
const MAX_RATIO = 3.5;
const TARGET_RATIO = 2.35;

export function clampGridDim(raw: unknown, fallback = 2): number {
    const n = typeof raw === 'number' ? raw : Number(raw);
    if (!Number.isFinite(n) || n <= 0) return fallback;
    return Math.max(1, Math.min(6, Math.round(n)));
}

export function clampChartHeight(raw: unknown): number {
    const n = typeof raw === 'number' ? raw : Number(raw);
    if (!Number.isFinite(n) || n <= 0) return 0;
    return Math.max(120, Math.min(440, Math.round(n)));
}

export function clampRotateSec(raw: unknown, fallback = 0): number {
    const n = typeof raw === 'number' ? raw : Number(raw);
    if (!Number.isFinite(n) || n <= 0) return 0;
    if (n >= 15 && n <= 3600) return Math.round(n);
    return fallback;
}

export function clampGridZoom(raw: unknown): number {
    const n = typeof raw === 'number' ? raw : Number(raw);
    if (!Number.isFinite(n) || n <= 0) return 0;
    return Math.max(1, Math.min(36, Math.round(n)));
}

export function defaultTvPrefs(bootstrap: TvBootstrap): TvDisplayPrefs {
    const cols = clampGridDim(bootstrap.layoutCols, 3);
    const isPlaylistToken = Boolean(bootstrap.token) && bootstrap.carouselSlides.length > 1;
    return {
        mode: 'auto',
        cols,
        rows: 2,
        flow: 'slides',
        rotateSec: bootstrap.carouselEnabled ? clampRotateSec(bootstrap.carouselIntervalSeconds, 60) : 0,
        rotateScope: isPlaylistToken ? 'all' : 'dashboard',
        chartHeight: 0,
        gridZoom: 0,
        colorPalette: normalizeGraphPalette(bootstrap.colorPalette),
        customInColor: sanitizeHexColor(bootstrap.customInColor),
        customOutColor: sanitizeHexColor(bootstrap.customOutColor),
        graphStyle: normalizeGraphStyle(bootstrap.graphStyle),
        curveMode: normalizeCurveMode(bootstrap.curveMode),
        lineWidth: normalizeLineWidth(bootstrap.lineWidth),
    };
}

function storageKey(slug: string): string {
    return `grapher.tv.display.v1.${slug}`;
}

export function loadTvPrefs(slug: string, bootstrap: TvBootstrap, search: string): TvDisplayPrefs {
    const base = defaultTvPrefs(bootstrap);
    let merged: TvDisplayPrefs = { ...base };

    if (typeof window !== 'undefined') {
        try {
            const raw = window.localStorage.getItem(storageKey(slug));
            if (raw) {
                const parsed = JSON.parse(raw) as Partial<TvDisplayPrefs>;
                merged = sanitizeTvPrefs(parsed, base);
            }
        } catch {
            // ignore storage errors
        }
    }

    const params = new URLSearchParams(search.startsWith('?') ? search.slice(1) : search);
    const colsParam = params.get('cols');
    const rowsParam = params.get('rows');
    if (colsParam || rowsParam) {
        merged.mode = 'custom';
        if (colsParam) merged.cols = clampGridDim(colsParam, merged.cols);
        if (rowsParam) merged.rows = clampGridDim(rowsParam, merged.rows);
    }
    const flowParam = params.get('flow');
    if (flowParam === 'slides' || flowParam === 'scroll') {
        merged.flow = flowParam;
    }
    const rotParam = params.get('rotate');
    if (rotParam !== null) {
        merged.rotateSec = clampRotateSec(rotParam, 0);
    }
    const scopeParam = params.get('scope');
    if (scopeParam === 'dashboard' || scopeParam === 'all') {
        merged.rotateScope = scopeParam;
    }
    const chartHParam = params.get('chartH');
    if (chartHParam !== null) {
        merged.chartHeight = clampChartHeight(chartHParam);
    }
    const zoomParam = params.get('zoom');
    if (zoomParam !== null) {
        merged.gridZoom = clampGridZoom(zoomParam);
    }
    const paletteParam = params.get('palette');
    if (paletteParam !== null) {
        merged.colorPalette = normalizeGraphPalette(paletteParam);
    }
    const inColorParam = sanitizeHexColor(params.get('inColor'));
    if (inColorParam !== null) {
        merged.customInColor = inColorParam;
    }
    const outColorParam = sanitizeHexColor(params.get('outColor'));
    if (outColorParam !== null) {
        merged.customOutColor = outColorParam;
    }
    const styleParam = params.get('style');
    if (styleParam !== null) {
        merged.graphStyle = normalizeGraphStyle(styleParam);
    }
    const curveParam = params.get('curve');
    if (curveParam !== null) {
        merged.curveMode = normalizeCurveMode(curveParam);
    }
    const lineParam = params.get('line');
    if (lineParam !== null) {
        merged.lineWidth = normalizeLineWidth(lineParam);
    }

    return merged;
}

export function sanitizeTvPrefs(raw: Partial<TvDisplayPrefs>, fallback: TvDisplayPrefs): TvDisplayPrefs {
    return {
        mode: raw.mode === 'custom' ? 'custom' : 'auto',
        cols: raw.cols !== undefined ? clampGridDim(raw.cols, fallback.cols) : fallback.cols,
        rows: raw.rows !== undefined ? clampGridDim(raw.rows, fallback.rows) : fallback.rows,
        flow: raw.flow === 'scroll' ? 'scroll' : 'slides',
        rotateSec: raw.rotateSec !== undefined ? clampRotateSec(raw.rotateSec, fallback.rotateSec) : fallback.rotateSec,
        rotateScope: raw.rotateScope === 'all' ? 'all' : 'dashboard',
        chartHeight: raw.chartHeight !== undefined ? clampChartHeight(raw.chartHeight) : fallback.chartHeight,
        gridZoom: raw.gridZoom !== undefined ? clampGridZoom(raw.gridZoom) : fallback.gridZoom,
        colorPalette: raw.colorPalette !== undefined ? normalizeGraphPalette(raw.colorPalette) : fallback.colorPalette,
        customInColor: raw.customInColor !== undefined ? sanitizeHexColor(raw.customInColor) : fallback.customInColor,
        customOutColor: raw.customOutColor !== undefined ? sanitizeHexColor(raw.customOutColor) : fallback.customOutColor,
        graphStyle: raw.graphStyle !== undefined ? normalizeGraphStyle(raw.graphStyle) : fallback.graphStyle,
        curveMode: raw.curveMode !== undefined ? normalizeCurveMode(raw.curveMode) : fallback.curveMode,
        lineWidth: raw.lineWidth !== undefined ? normalizeLineWidth(raw.lineWidth) : fallback.lineWidth,
    };
}

export function saveTvPrefs(slug: string, prefs: TvDisplayPrefs): void {
    if (typeof window === 'undefined') return;
    try {
        window.localStorage.setItem(storageKey(slug), JSON.stringify(prefs));
    } catch {
        // ignore quota errors
    }
}

export function buildTvShareUrl(
    slug: string,
    prefs: TvDisplayPrefs,
    range: string,
    token: string | null,
    origin: string,
): string {
    const url = new URL(`/grapher/tv/${slug}`, origin);
    if (token) url.searchParams.set('token', token);
    if ((TV_TIMEFRAMES as readonly string[]).includes(range) || range === '48h') {
        url.searchParams.set('range', range);
    }
    if (prefs.gridZoom > 0) {
        url.searchParams.set('zoom', String(prefs.gridZoom));
    } else if (prefs.mode === 'custom') {
        url.searchParams.set('cols', String(prefs.cols));
        url.searchParams.set('rows', String(prefs.rows));
    }
    if (prefs.flow !== 'slides') {
        url.searchParams.set('flow', prefs.flow);
    }
    if (prefs.rotateSec > 0) {
        url.searchParams.set('rotate', String(prefs.rotateSec));
        url.searchParams.set('scope', prefs.rotateScope);
    }
    if (prefs.chartHeight > 0) {
        url.searchParams.set('chartH', String(prefs.chartHeight));
    }
    if (prefs.colorPalette !== DEFAULT_GRAPH_PALETTE) {
        url.searchParams.set('palette', prefs.colorPalette);
    }
    if (prefs.colorPalette === 'custom') {
        if (prefs.customInColor) url.searchParams.set('inColor', prefs.customInColor);
        if (prefs.customOutColor) url.searchParams.set('outColor', prefs.customOutColor);
    }
    if (prefs.graphStyle !== DEFAULT_GRAPH_STYLE) {
        url.searchParams.set('style', prefs.graphStyle);
    }
    if (prefs.curveMode !== DEFAULT_CURVE_MODE) {
        url.searchParams.set('curve', prefs.curveMode);
    }
    if (prefs.lineWidth !== DEFAULT_LINE_WIDTH) {
        url.searchParams.set('line', prefs.lineWidth);
    }
    return url.toString();
}

export function computeProportionalZoomSteps(input: {
    width: number;
    height: number;
    maxItems?: number;
    scrollMode?: boolean;
}): TvZoomStep[] {
    const safeW = Math.max(320, Math.floor(input.width));
    const safeH = Math.max(240, Math.floor(input.height));
    const itemLimit = input.maxItems && input.maxItems > 0 ? input.maxItems : undefined;

    if (input.scrollMode) {
        const rawMaxCols = Math.max(1, Math.min(6, Math.floor((safeW + GRID_GAP_PX) / (MIN_ZOOM_CARD_W + GRID_GAP_PX))));
        const maxCols = itemLimit ? Math.min(rawMaxCols, itemLimit) : rawMaxCols;
        const steps: TvZoomStep[] = [];
        for (let cols = 1; cols <= Math.max(1, maxCols); cols++) {
            const cardWidth = cols === 1 ? safeW : Math.floor((safeW - GRID_GAP_PX * (cols - 1)) / cols);
            const chartHeight = Math.max(
                MIN_CHART_H,
                cols === 1 ? Math.min(safeH - CARD_CHROME_H, Math.round(cardWidth / 2.4)) : Math.min(280, Math.round(cardWidth / TARGET_RATIO)),
            );
            steps.push({
                cols,
                rows: Math.max(1, Math.ceil((itemLimit ?? cols) / cols)),
                capacity: cols,
                cardWidth,
                cardHeight: chartHeight + CARD_CHROME_H,
                chartHeight,
            });
        }
        return steps;
    }

    const maxCols = Math.max(1, Math.min(6, Math.floor((safeW + GRID_GAP_PX) / (MIN_ZOOM_CARD_W + GRID_GAP_PX))));
    const maxRows = Math.max(1, Math.min(6, Math.floor((safeH + GRID_GAP_PX) / (MIN_CHART_H + CARD_CHROME_H + GRID_GAP_PX))));

    interface ScoredStep extends TvZoomStep {
        score: number;
    }
    const candidates: ScoredStep[] = [];

    for (let cols = 1; cols <= maxCols; cols++) {
        for (let rows = 1; rows <= maxRows; rows++) {
            const capacity = cols * rows;
            const cardWidth = cols === 1 ? safeW : Math.floor((safeW - GRID_GAP_PX * (cols - 1)) / cols);
            if (cols > 1 && cardWidth < MIN_ZOOM_CARD_W) continue;

            const maxFitCardH = rows === 1 ? safeH : Math.floor((safeH - GRID_GAP_PX * (rows - 1)) / rows);
            const maxFitChartH = maxFitCardH - CARD_CHROME_H;
            if (maxFitChartH < MIN_CHART_H) continue;

            const capH = cols === 1 && rows === 1 ? Math.round(cardWidth / TARGET_RATIO) : Math.round(cardWidth / MIN_RATIO);
            const chartHeight = Math.max(MIN_CHART_H, Math.min(maxFitChartH, capH));
            const ratio = cardWidth / Math.max(1, chartHeight);
            if (ratio < MIN_RATIO - 0.1 || ratio > MAX_RATIO) continue;

            const cardHeight = chartHeight + CARD_CHROME_H;
            const heightFill = (rows * cardHeight + GRID_GAP_PX * (rows - 1)) / Math.max(1, safeH);
            const ratioDist = Math.abs(ratio - TARGET_RATIO);

            candidates.push({
                cols,
                rows,
                capacity,
                cardWidth,
                cardHeight,
                chartHeight,
                score: heightFill * 2.5 - ratioDist * 1.4,
            });
        }
    }

    if (!candidates.some((c) => c.cols === 1 && c.rows === 1)) {
        const chartHeight = Math.max(MIN_CHART_H, Math.min(Math.round(safeW / TARGET_RATIO), Math.max(MIN_CHART_H, safeH - CARD_CHROME_H)));
        candidates.push({
            cols: 1,
            rows: 1,
            capacity: 1,
            cardWidth: safeW,
            cardHeight: chartHeight + CARD_CHROME_H,
            chartHeight,
            score: 1,
        });
    }

    const byCap = new Map<number, ScoredStep>();
    for (const c of candidates) {
        const prev = byCap.get(c.capacity);
        if (!prev || c.score > prev.score) {
            byCap.set(c.capacity, c);
        }
    }

    const sorted: TvZoomStep[] = Array.from(byCap.values())
        .sort((a, b) => a.capacity - b.capacity)
        .map(({ cols, rows, capacity, cardWidth, cardHeight, chartHeight }) => ({
            cols,
            rows,
            capacity,
            cardWidth,
            cardHeight,
            chartHeight,
        }));

    if (!itemLimit) return sorted;
    const trimmed: TvZoomStep[] = [];
    for (const step of sorted) {
        trimmed.push(step);
        if (step.capacity >= itemLimit) break;
    }
    return trimmed.length > 0 ? trimmed : sorted.slice(0, 1);
}

export function resolveZoomStepForTarget(gridZoom: number, steps: TvZoomStep[]): { step: TvZoomStep; index: number } {
    const fallback: TvZoomStep = steps[0] ?? {
        cols: 1,
        rows: 1,
        capacity: 1,
        cardWidth: 320,
        cardHeight: 240,
        chartHeight: 158,
    };
    let bestIdx = 0;
    let bestDist = Number.POSITIVE_INFINITY;
    for (let i = 0; i < steps.length; i++) {
        const d = Math.abs(steps[i]!.capacity - gridZoom);
        if (d < bestDist) {
            bestDist = d;
            bestIdx = i;
        }
    }
    return { step: steps[bestIdx] ?? fallback, index: bestIdx };
}

export function stepProportionalGridZoom(
    currentGridZoom: number,
    direction: -1 | 1,
    input: {
        width: number;
        height: number;
        maxItems?: number;
        scrollMode?: boolean;
        currentCols: number;
        currentRows: number;
    },
): { gridZoom: number; step: TvZoomStep } {
    const steps = computeProportionalZoomSteps({
        width: input.width,
        height: input.height,
        maxItems: input.maxItems,
        scrollMode: input.scrollMode,
    });

    let curIdx: number;
    if (currentGridZoom > 0) {
        curIdx = resolveZoomStepForTarget(currentGridZoom, steps).index;
    } else {
        const exactIdx = steps.findIndex(
            (s) => s.cols === input.currentCols && (input.scrollMode || s.rows === input.currentRows),
        );
        if (exactIdx >= 0) {
            curIdx = exactIdx;
        } else {
            const curCap = input.scrollMode ? input.currentCols : input.currentCols * input.currentRows;
            if (direction < 0) {
                let smaller = 0;
                for (let i = 0; i < steps.length; i++) {
                    if (steps[i]!.capacity < curCap) smaller = i;
                }
                const picked = steps[smaller]!;
                return { gridZoom: picked.capacity, step: picked };
            }
            const larger = steps.findIndex((s) => s.capacity > curCap);
            const picked = steps[larger >= 0 ? larger : steps.length - 1]!;
            return { gridZoom: picked.capacity, step: picked };
        }
    }

    const nextIdx = Math.max(0, Math.min(steps.length - 1, curIdx + direction));
    const nextStep = steps[nextIdx]!;
    return { gridZoom: nextStep.capacity, step: nextStep };
}

export function resolveTvGrid(
    prefs: TvDisplayPrefs,
    stageWidth: number,
    stageHeight: number,
    itemCount: number,
    defaultCols: number,
): ResolvedTvGrid {
    const safeW = Math.max(320, Math.floor(stageWidth));
    const safeH = Math.max(240, Math.floor(stageHeight));
    const isMobile = safeW < 640;
    const isSlides = !isMobile && prefs.flow === 'slides';

    if (isMobile) {
        return {
            cols: 1,
            rows: Math.max(1, itemCount),
            cardsPerPage: Math.max(1, itemCount),
            chartHeight: prefs.chartHeight > 0 ? prefs.chartHeight : 168,
            isSlides: false,
            label: '1 Col Mobile',
        };
    }

    if (prefs.gridZoom > 0) {
        const steps = computeProportionalZoomSteps({
            width: safeW,
            height: safeH,
            maxItems: Math.max(1, itemCount),
            scrollMode: !isSlides,
        });
        const { step } = resolveZoomStepForTarget(prefs.gridZoom, steps);
        const chartHeight = prefs.chartHeight > 0 ? prefs.chartHeight : step.chartHeight;
        return {
            cols: step.cols,
            rows: step.rows,
            cardsPerPage: isSlides ? step.cols * step.rows : Math.max(1, itemCount),
            chartHeight,
            isSlides,
            label: isSlides ? `${step.cols}×${step.rows}` : `${step.cols} Cols`,
        };
    }

    let cols: number;
    let rows: number;
    if (prefs.mode === 'custom') {
        cols = clampGridDim(prefs.cols, defaultCols);
        rows = clampGridDim(prefs.rows, 2);
    } else {
        // Auto Best-Fit respecting Builder's layoutCols as preferred column count
        cols = safeW < 1024 ? Math.min(2, clampGridDim(defaultCols, 2)) : clampGridDim(defaultCols, 3);
        if (itemCount <= 1) {
            cols = 1;
            rows = 1;
        } else if (itemCount <= cols) {
            cols = itemCount;
            rows = 1;
        } else {
            const fitRows = Math.max(1, Math.min(4, Math.floor((safeH + GRID_GAP_PX) / (150 + CARD_CHROME_H + GRID_GAP_PX))));
            rows = Math.min(fitRows, Math.max(2, Math.ceil(itemCount / cols)));
        }
    }

    let chartHeight: number;
    if (prefs.chartHeight > 0) {
        chartHeight = prefs.chartHeight;
    } else if (isSlides) {
        const cardH = rows === 1 ? safeH : Math.floor((safeH - GRID_GAP_PX * (rows - 1)) / rows);
        const cardW = cols === 1 ? safeW : Math.floor((safeW - GRID_GAP_PX * (cols - 1)) / cols);
        const idealH = Math.round(cardW / (cols === 1 && rows === 1 ? 2.4 : 2.1));
        chartHeight = Math.max(MIN_CHART_H, Math.min(cardH - CARD_CHROME_H, idealH));
    } else {
        const cardW = cols === 1 ? safeW : Math.floor((safeW - GRID_GAP_PX * (cols - 1)) / cols);
        chartHeight = Math.max(150, Math.min(240, Math.round(cardW / TARGET_RATIO)));
    }

    return {
        cols,
        rows,
        cardsPerPage: isSlides ? Math.max(1, cols * rows) : Math.max(1, itemCount),
        chartHeight,
        isSlides,
        label: prefs.mode === 'auto' ? `Auto (${cols}×${rows})` : `${cols}×${rows}`,
    };
}
