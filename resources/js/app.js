import './bootstrap';
import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ZiggyVue } from '../../vendor/tightenco/ziggy/dist/index.esm.js';
import { setGlobalCurrency } from './utils/currency';

import AppLayout from './layouts/AppLayout.vue';
import UiButton from './components/UiButton.vue';
import UiInput from './components/UiInput.vue';
import UiSelect from './components/UiSelect.vue';
import UiTextarea from './components/UiTextarea.vue';
import UiCard from './components/UiCard.vue';
import UiModal from './components/UiModal.vue';
import UiToast from './components/UiToast.vue';
import PageHeader from './components/PageHeader.vue';
import SidebarItem from './components/SidebarItem.vue';

setGlobalCurrency('PKR');

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
const pages = import.meta.glob('./pages/**/*.vue');

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: async (name) => {
        const importer = pages[`./pages/${name}.vue`];
        if (!importer) {
            throw new Error(`Inertia page not found: ${name}`);
        }
        const page = await importer();
        if (!name.startsWith('Auth/')) {
            page.default.layout = page.default.layout || AppLayout;
        }
        return page;
    },
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue);

        app.component('AppLayout', AppLayout);
        app.component('UiButton', UiButton);
        app.component('UiInput', UiInput);
        app.component('UiSelect', UiSelect);
        app.component('UiTextarea', UiTextarea);
        app.component('UiCard', UiCard);
        app.component('UiModal', UiModal);
        app.component('UiToast', UiToast);
        app.component('PageHeader', PageHeader);
        app.component('SidebarItem', SidebarItem);

        return app.mount(el);
    },
    progress: {
        delay: 40,
        color: '#f97316',
        includeCSS: true,
        showSpinner: false,
    },
});

document.addEventListener('inertia:success', () => {
    if (window.updateCSRFToken) {
        window.updateCSRFToken();
    }
});

document.addEventListener('inertia:error', (event) => {
    const errors = event.detail?.page?.props?.errors || {};
    if (errors['419']) {
        window.location.reload();
    }
});

