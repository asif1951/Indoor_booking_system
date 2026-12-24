import '../css/app.css';

// iPhone Safari CSS er touch-action mane na, tai pinch gesture ekhane atkano
document.addEventListener('gesturestart', (e) => e.preventDefault(), { passive: false });
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { vReveal } from './utils/reveal';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    // Title e already site name thakle ('Gallery — Site Name') abar suffix joré na
    title: (title) => (!title || title.includes('—') || title.includes(appName) ? title || appName : `${title} - ${appName}`),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .directive('reveal', vReveal)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});
