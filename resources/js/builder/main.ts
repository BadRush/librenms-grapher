import '@/shared/style.css';
import { createApp } from 'vue';
import type { BuilderBootstrap } from '@/shared/types';
import BuilderApp from '@/builder/BuilderApp.vue';

const el = document.getElementById('grapher-builder-app');
if (el) {
    const raw = el.getAttribute('data-bootstrap') ?? '{}';
    const bootstrap = JSON.parse(raw) as BuilderBootstrap;
    createApp(BuilderApp, { bootstrap }).mount(el);
}
