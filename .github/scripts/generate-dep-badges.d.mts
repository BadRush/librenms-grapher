export interface ShieldsEndpointBadge {
    schemaVersion: 1;
    label: string;
    message: string;
    color: string;
    cacheSeconds: number;
}

export interface BadgeGeneratorInputs {
    composerOutdated?: string | Record<string, unknown>;
    composerAudit?: string | Record<string, unknown>;
    npmOutdated?: string | Record<string, unknown>;
    npmAudit?: string | Record<string, unknown>;
}

export interface BadgeGeneratorResult {
    badges: {
        'composer-deps.json': ShieldsEndpointBadge;
        'npm-deps.json': ShieldsEndpointBadge;
        'security-audit.json': ShieldsEndpointBadge;
    };
    summaryMarkdown: string;
}

export function safeJsonParse<T>(raw: unknown, fallback: T): T;
export function parseMajor(version: string): number | null;
export function buildBadgesAndSummary(inputs: BadgeGeneratorInputs): BadgeGeneratorResult;
