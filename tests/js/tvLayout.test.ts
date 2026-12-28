import { describe, expect, it } from 'vitest';
import type { TvBootstrap } from '@/shared/types';
import {
    buildTvShareUrl,
    computeProportionalZoomSteps,
    defaultTvPrefs,
    loadTvPrefs,
    resolveTvGrid,
    stepProportionalGridZoom,
} from '@/tv/utils/tvLayout';

function makeBootstrap(overrides: Partial<TvBootstrap> = {}): TvBootstrap {
    return {
        slug: 'backbone',
        title: 'Backbone Core',
        layoutCols: 3,
        defaultTimeframe: '3h',
        refreshSeconds: 60,
        theme: 'dark',
        carouselEnabled: true,
        carouselIntervalSeconds: 30,
        carouselSlides: [
            { slug: 'backbone', title: 'Backbone Core', panelCount: 12 },
            { slug: 'upstream', title: 'Upstream', panelCount: 6 },
        ],
        dashboards: [
            { slug: 'backbone', title: 'Backbone Core', panelCount: 12 },
            { slug: 'upstream', title: 'Upstream', panelCount: 6 },
        ],
        timezone: 'Asia/Jakarta',
        token: null,
        dataUrl: '/grapher/api/tv/backbone/data',
        ...overrides,
    };
}

describe('tvLayout utilities', () => {
    it('defaults single-dashboard carousel scope to dashboard for logged-in users and all for playlist tokens', () => {
        const userPrefs = defaultTvPrefs(makeBootstrap({ token: null }));
        expect(userPrefs.rotateSec).toBe(30);
        expect(userPrefs.rotateScope).toBe('dashboard');

        const playlistPrefs = defaultTvPrefs(makeBootstrap({ token: 'secret-playlist-tok' }));
        expect(playlistPrefs.rotateSec).toBe(30);
        expect(playlistPrefs.rotateScope).toBe('all');
    });

    it('computes proportional zoom steps from 1x1 up to viewport capacity and steps smoothly', () => {
        const steps = computeProportionalZoomSteps({ width: 1900, height: 960, maxItems: 12 });
        expect(steps.length).toBeGreaterThanOrEqual(3);
        expect(steps[0]?.cols).toBe(1);
        expect(steps[0]?.rows).toBe(1);

        const zoomIn = stepProportionalGridZoom(0, -1, {
            width: 1900,
            height: 960,
            maxItems: 12,
            currentCols: 3,
            currentRows: 2,
        });
        expect(zoomIn.step.capacity).toBeLessThan(6);

        const zoomOut = stepProportionalGridZoom(zoomIn.gridZoom, 1, {
            width: 1900,
            height: 960,
            maxItems: 12,
            currentCols: zoomIn.step.cols,
            currentRows: zoomIn.step.rows,
        });
        expect(zoomOut.step.capacity).toBeGreaterThan(zoomIn.step.capacity);
    });

    it('resolves custom N×N grid and round-trips reboot-safe URL query parameters', () => {
        const bootstrap = makeBootstrap();
        const loaded = loadTvPrefs('backbone', bootstrap, '?cols=2&rows=3&flow=slides&rotate=15&scope=dashboard');
        expect(loaded.mode).toBe('custom');
        expect(loaded.cols).toBe(2);
        expect(loaded.rows).toBe(3);
        expect(loaded.rotateSec).toBe(15);
        expect(loaded.rotateScope).toBe('dashboard');

        const grid = resolveTvGrid(loaded, 1600, 900, 12, 3);
        expect(grid.cols).toBe(2);
        expect(grid.rows).toBe(3);
        expect(grid.cardsPerPage).toBe(6);
        expect(grid.isSlides).toBe(true);

        const share = buildTvShareUrl('backbone', loaded, '3h', null, 'https://nms.example.test');
        expect(share).toContain('cols=2');
        expect(share).toContain('rows=3');
        expect(share).toContain('rotate=15');
        expect(share).toContain('scope=dashboard');

        const styledBootstrap = makeBootstrap({
            graphStyle: 'in-fill-out-line',
            curveMode: 'linear',
            lineWidth: 'bold',
        });
        const inherited = defaultTvPrefs(styledBootstrap);
        expect(inherited.graphStyle).toBe('in-fill-out-line');
        expect(inherited.curveMode).toBe('linear');
        expect(inherited.lineWidth).toBe('bold');

        const palLoaded = loadTvPrefs(
            'backbone',
            bootstrap,
            '?palette=custom&inColor=%234ca6a8&outColor=%23d19a57&style=mirrored&curve=linear&line=bold',
        );
        expect(palLoaded.colorPalette).toBe('custom');
        expect(palLoaded.customInColor).toBe('#4ca6a8');
        expect(palLoaded.customOutColor).toBe('#d19a57');
        expect(palLoaded.graphStyle).toBe('mirrored');
        expect(palLoaded.curveMode).toBe('linear');
        expect(palLoaded.lineWidth).toBe('bold');

        const palShare = buildTvShareUrl('backbone', palLoaded, '3h', null, 'https://nms.example.test');
        expect(palShare).toContain('palette=custom');
        expect(palShare).toContain('style=mirrored');
        expect(palShare).toContain('curve=linear');
        expect(palShare).toContain('line=bold');
    });
});
