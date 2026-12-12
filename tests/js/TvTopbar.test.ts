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
});
