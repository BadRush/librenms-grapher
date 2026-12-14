import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import TvTopbar from '@/tv/components/TvTopbar.vue';

describe('TvTopbar', () => {
    it('renders clean single-line header with 15m/1h/3h/Custom and live clock', () => {
        const wrapper = mount(TvTopbar, {
            props: {
                title: 'Upstream & IIX — Core NOC',
                activeRange: '3h',
                timezone: 'Asia/Jakarta',
                isOffline: false,
            },
        });

        expect(wrapper.text()).toContain('Upstream & IIX — Core NOC');
        expect(wrapper.text()).toContain('15m');
        expect(wrapper.text()).toContain('1h');
        expect(wrapper.text()).toContain('3h');
        expect(wrapper.text()).toContain('Custom');
        expect(wrapper.text()).not.toContain('OFFLINE');
    });

    it('shows OFFLINE indicator when LibreNMS connection drops and emits range changes', async () => {
        const wrapper = mount(TvTopbar, {
            props: {
                title: 'Upstream & IIX — Core NOC',
                activeRange: '3h',
                timezone: 'Asia/Jakarta',
                isOffline: true,
            },
        });

        expect(wrapper.text()).toContain('OFFLINE');

        const btn15m = wrapper.findAll('button').find((b) => b.text() === '15m');
        await btn15m?.trigger('click');
        expect(wrapper.emitted('selectRange')?.[0]).toEqual(['15m']);
    });

    it('renders flat SVG icons for settings and shortcuts and only shows page arrows when multi-page', () => {
        const single = mount(TvTopbar, {
            props: {
                title: 'Backbone',
                activeRange: '3h',
                timezone: 'Asia/Jakarta',
                isOffline: false,
                canNavigate: false,
            },
        });
        expect(single.find('button[aria-label="Previous page"]').exists()).toBe(false);
        expect(single.find('button[aria-label="Display Settings"] svg').exists()).toBe(true);
        expect(single.find('button[aria-label="Keyboard Shortcuts"] svg').exists()).toBe(true);

        const multi = mount(TvTopbar, {
            props: {
                title: 'Backbone',
                activeRange: '3h',
                timezone: 'Asia/Jakarta',
                isOffline: false,
                canNavigate: true,
                totalPages: 2,
                pageIndex: 0,
            },
        });
        expect(multi.find('button[aria-label="Previous page"] svg').exists()).toBe(true);
        expect(multi.find('button[aria-label="Next page"] svg').exists()).toBe(true);
    });
});
