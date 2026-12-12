import '@/shared/style.css';
import { createApp } from 'vue';
import type { TvBootstrap } from '@/shared/types';
import TvApp from '@/tv/TvApp.vue';

const el = document.getElementById('grapher-tv-app');
if (el) {
    const raw = el.getAttribute('data-bootstrap') ?? '{}';
    const bootstrap = JSON.parse(raw) as TvBootstrap;
    createApp(TvApp, { bootstrap }).mount(el);
}
