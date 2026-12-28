import { describe, expect, it } from 'vitest';
import { buildBadgesAndSummary, parseMajor, safeJsonParse } from '../../.github/scripts/generate-dep-badges.mjs';

describe('generate-dep-badges', () => {
    it('emits brightgreen up-to-date and 0-vuln badges when all dependencies are fresh', () => {
        const res = buildBadgesAndSummary({
            composerOutdated: JSON.stringify({ installed: [] }),
            composerAudit: JSON.stringify({ advisories: [], abandoned: [] }),
            npmOutdated: '{}',
            npmAudit: JSON.stringify({
                metadata: { vulnerabilities: { info: 0, low: 0, moderate: 0, high: 0, critical: 0, total: 0 } },
                vulnerabilities: {},
            }),
        });

        expect(res.badges['composer-deps.json']).toMatchObject({
            schemaVersion: 1,
            label: 'Composer Deps',
            message: 'up to date',
            color: 'brightgreen',
        });
        expect(res.badges['npm-deps.json']).toMatchObject({
            schemaVersion: 1,
            label: 'npm Deps',
            message: 'up to date',
            color: 'brightgreen',
        });
        expect(res.badges['security-audit.json']).toMatchObject({
            schemaVersion: 1,
            label: 'Security Audit',
            message: '0 vulns',
            color: 'brightgreen',
        });
    });

    it('flags obsolete/abandoned Composer packages in red and merges outdated + audit abandoned maps', () => {
        const res = buildBadgesAndSummary({
            composerOutdated: JSON.stringify({
                installed: [
                    {
                        name: 'vendor/legacy-lib',
                        version: '1.0.0',
                        latest: '1.2.0',
                        'latest-status': 'semver-safe-update',
                        abandoned: 'vendor/modern-lib',
                    },
                ],
            }),
            composerAudit: JSON.stringify({
                advisories: [],
                abandoned: {
                    'vendor/legacy-lib': 'vendor/modern-lib',
                    'vendor/old-helper': null,
                },
            }),
            npmOutdated: '',
            npmAudit: '',
        });

        expect(res.badges['composer-deps.json']).toMatchObject({
            message: '2 obsolete, 1 outdated',
            color: 'red',
        });
        expect(res.summaryMarkdown).toContain('Obsolete / Abandoned Composer Packages');
        expect(res.summaryMarkdown).toContain('vendor/modern-lib');
        expect(res.summaryMarkdown).toContain('vendor/old-helper');
    });

    it('distinguishes minor/patch (yellow) vs major (orange) updates for Composer and npm', () => {
        const minorOnly = buildBadgesAndSummary({
            composerOutdated: JSON.stringify({
                installed: [
                    { name: 'laravel/pint', version: '1.20.0', latest: '1.21.2', 'latest-status': 'semver-safe-update', abandoned: false },
                ],
            }),
            composerAudit: '{}',
            npmOutdated: JSON.stringify({
                vite: { current: '6.1.0', wanted: '6.2.5', latest: '6.2.5' },
            }),
            npmAudit: '{}',
        });

        expect(minorOnly.badges['composer-deps.json']).toMatchObject({
            message: '1 outdated',
            color: 'yellow',
        });
        expect(minorOnly.badges['npm-deps.json']).toMatchObject({
            message: '1 outdated',
            color: 'yellow',
        });

        const withMajor = buildBadgesAndSummary({
            composerOutdated: JSON.stringify({
                installed: [
                    { name: 'phpunit/phpunit', version: '12.5.0', latest: '13.4.8', 'latest-status': 'update-possible', abandoned: false },
                ],
            }),
            composerAudit: '{}',
            npmOutdated: JSON.stringify({
                vite: { current: '6.1.0', wanted: '6.2.5', latest: '7.0.1' },
                vitest: { current: '3.0.5', wanted: '3.2.7', latest: '3.2.7' },
            }),
            npmAudit: '{}',
        });

        expect(withMajor.badges['composer-deps.json']).toMatchObject({
            message: '1 outdated (1 major)',
            color: 'orange',
        });
        expect(withMajor.badges['npm-deps.json']).toMatchObject({
            message: '2 outdated (1 major)',
            color: 'orange',
        });
    });

    it('escalates security audit badge from yellow (moderate) to red (high/critical)', () => {
        const moderate = buildBadgesAndSummary({
            composerAudit: JSON.stringify({
                advisories: {
                    'foo/bar': [{ advisoryId: 'PKSA-1', cve: 'CVE-2026-0001', severity: 'medium', title: 'Moderate issue' }],
                },
                abandoned: [],
            }),
            npmAudit: JSON.stringify({
                metadata: { vulnerabilities: { info: 0, low: 1, moderate: 0, high: 0, critical: 0, total: 1 } },
            }),
        });

        expect(moderate.badges['security-audit.json']).toMatchObject({
            message: '2 vulns',
            color: 'yellow',
        });

        const severe = buildBadgesAndSummary({
            composerAudit: JSON.stringify({
                advisories: {
                    'foo/bar': [{ advisoryId: 'PKSA-2', cve: 'CVE-2026-9999', severity: 'high', title: 'High severity' }],
                },
                abandoned: [],
            }),
            npmAudit: JSON.stringify({
                metadata: { vulnerabilities: { info: 0, low: 0, moderate: 0, high: 0, critical: 1, total: 1 } },
            }),
        });

        expect(severe.badges['security-audit.json']).toMatchObject({
            message: '2 high/critical',
            color: 'red',
        });
    });

    it('recovers JSON embedded after CLI warning lines and parses major versions cleanly', () => {
        const parsed = safeJsonParse<Record<string, unknown>>('Warning: something\n{"ok":true}\n', {});
        expect(parsed).toEqual({ ok: true });
        expect(parseMajor('v12.4.1')).toBe(12);
        expect(parseMajor('3.5.13')).toBe(3);
        expect(parseMajor('invalid')).toBeNull();
    });
});
