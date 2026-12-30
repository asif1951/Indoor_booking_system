import '../css/app.css';

// iPhone Safari CSS er touch-action mane na, tai pinch gesture ekhane atkano
document.addEventListener('gesturestart', (e) => e.preventDefault(), { passive: false });
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue, route } from '../../vendor/tightenco/ziggy';
import { vReveal } from './utils/reveal';

// SaaS: title e nijer client er site name
let appName = import.meta.env.VITE_APP_NAME || 'Indoor Booking';

window.route = route;

const pages = import.meta.glob('./Pages/**/*.vue');

// Customer er baki page gulo page load er pore ana hoy, jate menu te click korle sathe sathe khule
const publicPages = ['Welcome', 'About', 'PublicGallery', 'Contact'];
const warmPublicPages = (current) => {
    if (!publicPages.includes(current) || navigator.connection?.saveData) return;
    const run = () => publicPages.forEach((name) => pages[`./Pages/${name}.vue`]().catch(() => {}));
    const later = () => setTimeout(run, 1500);
    if (document.readyState === 'complete') later();
    else window.addEventListener('load', later, { once: true });
};

createInertiaApp({
    // Title e already site name thakle ('Gallery — Site Name') abar suffix joré na
    title: (title) => (!title || title.includes('—') || title.includes(appName) ? title || appName : `${title} - ${appName}`),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            pages,
        ),
    setup({ el, App, props, plugin }) {
        appName = props.initialPage.props?.settings?.site_name || appName;
        warmPublicPages(props.initialPage.component);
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
