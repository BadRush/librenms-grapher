export type PanelType = 'single' | 'aggregate' | 'overlay';
export type OverlayMetric = 'in' | 'out' | 'total' | 'both';
export type CapacitySource = 'ifSpeed' | 'manual';
export type YAxisMode = 'auto' | 'capacity';
export type ThemeMode = 'dark' | 'light';
export type GraphPaletteId =
    | 'sage-slate'
    | 'nord-matte'
    | 'ocean-indigo'
    | 'eucalyptus-sand'
    | 'steel-terracotta'
    | 'olive-lavender'
    | 'classic'
    | 'custom';
export type GraphStyle = 'gradient' | 'in-fill-out-line' | 'mirrored' | 'lines';
export type GraphCurveMode = 'smooth' | 'linear';
export type GraphLineWidth = 'thin' | 'normal' | 'bold';

export interface ScaleStop {
    minPct: number;
    maxPct: number;
    rgb: [number, number, number];
}

export interface ScaleDef {
    name: string;
    stops: ScaleStop[];
}

export interface CapacityDef {
    source: CapacitySource;
    bps: number;
    inBps: number;
    outBps: number;
}

export interface PanelDef {
    id: number | null;
    title: string;
    iconAssetId?: number | null;
    type: PanelType;
    portIds: number[];
    overlayMetric: OverlayMetric;
    capacity: CapacityDef;
    scaleName: string;
    yAxisMode: YAxisMode;
    show95th: boolean;
    colSpan: number;
}

export interface VendorAssetItem {
    id: number;
    kind: string;
    name: string;
    mime: string;
    width: number;
    height: number;
    url: string;
}

export interface DashboardDef {
    id?: number;
    plugin?: string;
    slug: string;
    title: string;
    layoutCols: number;
    defaultTimeframe: string;
    refreshSeconds: number;
    theme: ThemeMode;
    colorPalette?: GraphPaletteId;
    customInColor?: string | null;
    customOutColor?: string | null;
    graphStyle?: GraphStyle;
    curveMode?: GraphCurveMode;
    lineWidth?: GraphLineWidth;
    carouselEnabled: boolean;
    carouselIntervalSeconds: number;
    tvTokenEnabled?: boolean;
    tvUrl?: string;
    scales: ScaleDef[];
    panels: PanelDef[];
}

export interface SeriesStats {
    cur: number | null;
    last: number;
    avg: number;
    max: number;
    p95: number;
}

export interface OverlaySeriesItem {
    portId: number;
    label: string;
    color: string;
    dashed: boolean;
    values: Array<number | null>;
    stats: SeriesStats;
}

export interface PanelTelemetry {
    id: number | null;
    title: string;
    iconAssetId?: number | null;
    iconUrl?: string | null;
    type: PanelType;
    overlayMetric?: OverlayMetric;
    yAxisMode: YAxisMode;
    show95th: boolean;
    colSpan: number;
    capacityBps: number;
    utilizationPct: number;
    scaleColor: string;
    status: 'up' | 'down' | 'stale' | 'offline';
    staleMinutes: number | null;
    primaryDeviceId?: number | null;
    primaryPortId?: number | null;
    timestamps: number[];
    inBps?: Array<number | null>;
    outBps?: Array<number | null>;
    stats?: {
        in: SeriesStats;
        out: SeriesStats;
    };
    overlaySeries?: OverlaySeriesItem[];
}

export interface TvTelemetryPayload {
    slug: string;
    title: string;
    range: string;
    start: number;
    end: number;
    generatedAt: number;
    panels: PanelTelemetry[];
}

export interface TvDashboardLink {
    slug: string;
    title: string;
    panelCount?: number;
}

export interface TvBootstrap {
    slug: string;
    title: string;
    layoutCols: number;
    defaultTimeframe: string;
    refreshSeconds: number;
    theme: ThemeMode;
    colorPalette?: GraphPaletteId;
    customInColor?: string | null;
    customOutColor?: string | null;
    graphStyle?: GraphStyle;
    curveMode?: GraphCurveMode;
    lineWidth?: GraphLineWidth;
    carouselEnabled: boolean;
    carouselIntervalSeconds: number;
    carouselSlides: TvDashboardLink[];
    dashboards?: TvDashboardLink[];
    timezone: string;
    token: string | null;
    dataUrl: string;
}

export interface PortLookupItem {
    port_id: number;
    device_id: number;
    hostname: string;
    ifName: string;
    ifAlias: string;
    ifSpeed: number;
    ifOperStatus: string;
}

export interface BuilderBootstrap {
    activeSlug: string | null;
    canEdit: boolean;
    timezone: string;
    dashboards: DashboardDef[];
    defaultScales: ScaleDef[];
    routes: {
        apiBase: string;
        tvBase: string;
    };
}
