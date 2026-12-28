import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

/**
 * Safely parse JSON text, returning fallback on empty or malformed input.
 */
export function safeJsonParse(raw, fallback) {
    if (typeof raw !== 'string') {
        return fallback;
    }
    const trimmed = raw.trim();
    if (trimmed === '') {
        return fallback;
    }
    try {
        return JSON.parse(trimmed);
    } catch {
        // Some CLI tools prepend warnings before the JSON object; try extracting outermost object.
        const firstBrace = trimmed.indexOf('{');
        const lastBrace = trimmed.lastIndexOf('}');
        if (firstBrace >= 0 && lastBrace > firstBrace) {
            try {
                return JSON.parse(trimmed.slice(firstBrace, lastBrace + 1));
            } catch {
                return fallback;
            }
        }
        return fallback;
    }
}

/**
 * Extract leading numeric major version from a version string (e.g. "v1.2.3" -> 1).
 */
export function parseMajor(version) {
    if (typeof version !== 'string') {
        return null;
    }
    const match = version.trim().match(/^v?(\d+)/);
    return match ? Number.parseInt(match[1], 10) : null;
}

/**
 * Parse `composer outdated --direct --format=json` output.
 */
export function parseComposerOutdated(raw) {
    const data = typeof raw === 'string' ? safeJsonParse(raw, {}) : raw ?? {};
    const installed = Array.isArray(data?.installed) ? data.installed : [];

    const items = [];
    const abandoned = new Map();

    for (const pkg of installed) {
        if (!pkg || typeof pkg.name !== 'string') {
            continue;
        }
        const status = typeof pkg['latest-status'] === 'string' ? pkg['latest-status'] : '';
        const current = String(pkg.version ?? '');
        const latest = String(pkg.latest ?? '');
        const isAbandoned = Boolean(pkg.abandoned);

        if (isAbandoned) {
            abandoned.set(pkg.name, typeof pkg.abandoned === 'string' ? pkg.abandoned : null);
        }

        if (status === 'up-to-date') {
            continue;
        }

        const isMajor = status === 'update-possible' || (() => {
            const cMaj = parseMajor(current);
            const lMaj = parseMajor(latest);
            return cMaj !== null && lMaj !== null && lMaj > cMaj;
        })();

        items.push({
            name: pkg.name,
            current,
            latest,
            status: status || (isMajor ? 'update-possible' : 'semver-safe-update'),
            isMajor,
            abandoned: isAbandoned ? (typeof pkg.abandoned === 'string' ? pkg.abandoned : true) : false,
        });
    }

    return {
        outdated: items,
        majorCount: items.filter((p) => p.isMajor).length,
        abandoned,
    };
}

/**
 * Parse `composer audit --format=json --abandoned=report` output.
 */
export function parseComposerAudit(raw) {
    const data = typeof raw === 'string' ? safeJsonParse(raw, {}) : raw ?? {};
    const advisories = [];
    const abandoned = new Map();

    const rawAdvisories = data?.advisories;
    if (rawAdvisories && typeof rawAdvisories === 'object' && !Array.isArray(rawAdvisories)) {
        for (const [pkgName, list] of Object.entries(rawAdvisories)) {
            if (!Array.isArray(list)) {
                continue;
            }
            for (const adv of list) {
                if (!adv || typeof adv !== 'object') {
                    continue;
                }
                const sev = String(adv.severity ?? 'medium').toLowerCase();
                advisories.push({
                    ecosystem: 'composer',
                    package: pkgName,
                    id: String(adv.cve || adv.advisoryId || 'ADVISORY'),
                    severity: sev,
                    title: String(adv.title ?? 'Security advisory'),
                });
            }
        }
    }

    const rawAbandoned = data?.abandoned;
    if (rawAbandoned && typeof rawAbandoned === 'object' && !Array.isArray(rawAbandoned)) {
        for (const [pkgName, replacement] of Object.entries(rawAbandoned)) {
            abandoned.set(pkgName, typeof replacement === 'string' && replacement.trim() !== '' ? replacement : null);
        }
    }

    return { advisories, abandoned };
}

/**
 * Parse `npm outdated --json` output.
 */
export function parseNpmOutdated(raw) {
    const data = typeof raw === 'string' ? safeJsonParse(raw, {}) : raw ?? {};
    if (!data || typeof data !== 'object' || Array.isArray(data)) {
        return { outdated: [], majorCount: 0 };
    }

    const items = [];
    for (const [name, info] of Object.entries(data)) {
        if (!info || typeof info !== 'object') {
            continue;
        }
        const current = String(info.current ?? '');
        const wanted = String(info.wanted ?? '');
        const latest = String(info.latest ?? '');
        if (current !== '' && latest !== '' && current === latest) {
            continue;
        }
        const cMaj = parseMajor(current);
        const lMaj = parseMajor(latest);
        const isMajor = cMaj !== null && lMaj !== null && lMaj > cMaj;

        items.push({
            name,
            current: current || 'missing',
            wanted: wanted || latest,
            latest: latest || wanted,
            isMajor,
        });
    }

    return {
        outdated: items,
        majorCount: items.filter((p) => p.isMajor).length,
    };
}

/**
 * Parse `npm audit --json` output.
 */
export function parseNpmAudit(raw) {
    const data = typeof raw === 'string' ? safeJsonParse(raw, {}) : raw ?? {};
    const counts = data?.metadata?.vulnerabilities ?? {};

    const critical = Number(counts.critical ?? 0) || 0;
    const high = Number(counts.high ?? 0) || 0;
    const moderate = Number(counts.moderate ?? 0) || 0;
    const low = Number(counts.low ?? 0) || 0;
    const total = Number(counts.total ?? (critical + high + moderate + low)) || 0;

    const advisories = [];
    const vulns = data?.vulnerabilities;
    if (vulns && typeof vulns === 'object' && !Array.isArray(vulns)) {
        for (const [pkgName, info] of Object.entries(vulns)) {
            if (!info || typeof info !== 'object') {
                continue;
            }
            const sev = String(info.severity ?? 'moderate').toLowerCase();
            if (sev === 'info') {
                continue;
            }
            advisories.push({
                ecosystem: 'npm',
                package: pkgName,
                id: Array.isArray(info.via) && info.via.length > 0 && typeof info.via[0] === 'object' && info.via[0]?.source
                    ? `GHSA/NPM-${info.via[0].source}`
                    : 'NPM-AUDIT',
                severity: sev,
                title: Array.isArray(info.via) && info.via.length > 0 && typeof info.via[0] === 'object' && info.via[0]?.title
                    ? String(info.via[0].title)
                    : `Vulnerable dependency (${sev})`,
            });
        }
    }

    return {
        critical,
        high,
        moderate,
        low,
        total,
        advisories,
    };
}

function makeEndpointBadge(label, message, color) {
    return {
        schemaVersion: 1,
        label,
        message,
        color,
        cacheSeconds: 3600,
    };
}

/**
 * Build Shields.io endpoint JSON objects and Markdown summary report.
 */
export function buildBadgesAndSummary(inputs) {
    const composerOutdated = parseComposerOutdated(inputs.composerOutdated);
    const composerAudit = parseComposerAudit(inputs.composerAudit);
    const npmOutdated = parseNpmOutdated(inputs.npmOutdated);
    const npmAudit = parseNpmAudit(inputs.npmAudit);

    // Merge abandoned/obsolete Composer packages from both `outdated` and `audit`
    const abandonedMap = new Map(composerOutdated.abandoned);
    for (const [pkg, repl] of composerAudit.abandoned.entries()) {
        if (!abandonedMap.has(pkg) || abandonedMap.get(pkg) === null) {
            abandonedMap.set(pkg, repl);
        }
    }

    const abandonedCount = abandonedMap.size;
    const composerOutCount = composerOutdated.outdated.length;
    const composerMajorCount = composerOutdated.majorCount;

    let composerBadge;
    if (abandonedCount > 0) {
        const msg = composerOutCount > 0
            ? `${abandonedCount} obsolete, ${composerOutCount} outdated`
            : `${abandonedCount} obsolete`;
        composerBadge = makeEndpointBadge('Composer Deps', msg, 'red');
    } else if (composerOutCount === 0) {
        composerBadge = makeEndpointBadge('Composer Deps', 'up to date', 'brightgreen');
    } else if (composerMajorCount > 0) {
        composerBadge = makeEndpointBadge(
            'Composer Deps',
            `${composerOutCount} outdated (${composerMajorCount} major)`,
            'orange',
        );
    } else {
        composerBadge = makeEndpointBadge('Composer Deps', `${composerOutCount} outdated`, 'yellow');
    }

    const npmOutCount = npmOutdated.outdated.length;
    const npmMajorCount = npmOutdated.majorCount;
    let npmBadge;
    if (npmOutCount === 0) {
        npmBadge = makeEndpointBadge('npm Deps', 'up to date', 'brightgreen');
    } else if (npmMajorCount > 0) {
        npmBadge = makeEndpointBadge(
            'npm Deps',
            `${npmOutCount} outdated (${npmMajorCount} major)`,
            'orange',
        );
    } else {
        npmBadge = makeEndpointBadge('npm Deps', `${npmOutCount} outdated`, 'yellow');
    }

    const composerHighCrit = composerAudit.advisories.filter(
        (a) => a.severity === 'critical' || a.severity === 'high',
    ).length;
    const totalHighCrit = composerHighCrit + npmAudit.critical + npmAudit.high;
    const totalVulns = composerAudit.advisories.length + npmAudit.total;

    let securityBadge;
    if (totalVulns === 0) {
        securityBadge = makeEndpointBadge('Security Audit', '0 vulns', 'brightgreen');
    } else if (totalHighCrit > 0) {
        securityBadge = makeEndpointBadge('Security Audit', `${totalHighCrit} high/critical`, 'red');
    } else {
        securityBadge = makeEndpointBadge('Security Audit', `${totalVulns} vulns`, 'yellow');
    }

    const lines = [
        '## Dependency & Security Badge Report',
        '',
        '| Check | Status |',
        '| --- | --- |',
        `| **Composer Deps** | \`${composerBadge.message}\` |`,
        `| **npm Deps** | \`${npmBadge.message}\` |`,
        `| **Security Audit** | \`${securityBadge.message}\` |`,
        '',
    ];

    if (abandonedCount > 0) {
        lines.push('### Obsolete / Abandoned Composer Packages', '');
        lines.push('| Package | Suggested Replacement |', '| --- | --- |');
        for (const [pkg, repl] of abandonedMap.entries()) {
            lines.push(`| \`${pkg}\` | ${repl ? `\`${repl}\`` : '_(none)_'} |`);
        }
        lines.push('');
    }

    if (composerOutCount > 0) {
        lines.push('### Outdated Direct Composer Packages', '');
        lines.push('| Package | Current | Latest | Type |', '| --- | --- | --- | --- |');
        for (const pkg of composerOutdated.outdated) {
            lines.push(`| \`${pkg.name}\` | \`${pkg.current}\` | \`${pkg.latest}\` | ${pkg.isMajor ? 'major' : 'minor/patch'} |`);
        }
        lines.push('');
    }

    if (npmOutCount > 0) {
        lines.push('### Outdated Direct npm Packages', '');
        lines.push('| Package | Current | Wanted | Latest | Type |', '| --- | --- | --- | --- | --- |');
        for (const pkg of npmOutdated.outdated) {
            lines.push(`| \`${pkg.name}\` | \`${pkg.current}\` | \`${pkg.wanted}\` | \`${pkg.latest}\` | ${pkg.isMajor ? 'major' : 'minor/patch'} |`);
        }
        lines.push('');
    }

    const allAdvisories = [...composerAudit.advisories, ...npmAudit.advisories];
    if (allAdvisories.length > 0) {
        lines.push('### Security Advisories', '');
        lines.push('| Ecosystem | Package | Severity | ID | Title |', '| --- | --- | --- | --- | --- |');
        for (const adv of allAdvisories) {
            lines.push(`| ${adv.ecosystem} | \`${adv.package}\` | **${adv.severity}** | \`${adv.id}\` | ${adv.title} |`);
        }
        lines.push('');
    }

    return {
        badges: {
            'composer-deps.json': composerBadge,
            'npm-deps.json': npmBadge,
            'security-audit.json': securityBadge,
        },
        summaryMarkdown: `${lines.join('\n')}\n`,
    };
}

function parseCliArgs(argv) {
    const args = {};
    for (const entry of argv) {
        if (!entry.startsWith('--')) {
            continue;
        }
        const eq = entry.indexOf('=');
        if (eq > 2) {
            args[entry.slice(2, eq)] = entry.slice(eq + 1);
        }
    }
    return args;
}

function readOptionalFile(filePath) {
    if (!filePath || !fs.existsSync(filePath)) {
        return '';
    }
    return fs.readFileSync(filePath, 'utf8');
}

function runCli() {
    const args = parseCliArgs(process.argv.slice(2));
    const outDir = args['out-dir'] || '.badges-out';
    const result = buildBadgesAndSummary({
        composerOutdated: readOptionalFile(args['composer-outdated']),
        composerAudit: readOptionalFile(args['composer-audit']),
        npmOutdated: readOptionalFile(args['npm-outdated']),
        npmAudit: readOptionalFile(args['npm-audit']),
    });

    fs.mkdirSync(outDir, { recursive: true });
    for (const [filename, payload] of Object.entries(result.badges)) {
        fs.writeFileSync(path.join(outDir, filename), `${JSON.stringify(payload, null, 2)}\n`, 'utf8');
    }

    if (args.summary) {
        fs.appendFileSync(args.summary, result.summaryMarkdown, 'utf8');
    }

    process.stdout.write(result.summaryMarkdown);
}

if (process.argv[1] && import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href) {
    runCli();
}
