import { createApp } from 'vue';
import { createPinia } from "pinia";
import { useAccessibiliteStore } from '@stores/accessibiliteStore.js';
import App from './App.vue';
import '@styles/main.scss';
import router from './router';
import { bundles } from '@bundles-registry';
import { CLE_BUNDLES } from '@utils/distribution';
import { registerPermissionDirective } from '@utils';
import { setupInactivityTimer } from '@helpers/authService';
import { registerAllBundleWidgets } from './widgets/registerBundleWidgets';

import Aura from '@primeuix/themes/aura';
import PrimeVue from 'primevue/config';
import ConfirmationService from 'primevue/confirmationservice';
import ToastService from 'primevue/toastservice';
import Ripple from 'primevue/ripple';
import StyleClass from 'primevue/styleclass';
import Tooltip from 'primevue/tooltip';
import { definePreset } from '@primeuix/themes';
import fr from '@config/fr.json';

import './assets/styles.scss';
import './assets/tailwind.css';
import '@styles/forms.css';

const MyPreset = definePreset(Aura, {
    semantic: {
        formField: { borderRadius: 'var(--ui-radius-control)' },
        primary: {
            50: '{violet.50}',
            100: '{violet.100}',
            200: '{violet.200}',
            300: '{violet.300}',
            400: '{violet.400}',
            500: '{violet.500}',
            600: '{violet.600}',
            700: '{violet.700}',
            800: '{violet.800}',
            900: '{violet.900}',
            950: '{violet.950}'
        },
    }
});

const pinia = createPinia();
const app = createApp(App);

registerAllBundleWidgets();

app.provide(CLE_BUNDLES, bundles);
app.use(pinia);
// Avant le montage : la page s'affiche directement avec les réglages mémorisés.
useAccessibiliteStore(pinia).appliquer();
app.use(router);

app.use(PrimeVue, {
    locale : fr.fr,
    theme: {
        preset: MyPreset,
        options: {
            darkModeSelector: '.app-dark'
        }
    },
    ripple: true
});
app.directive('ripple', Ripple);
app.directive('styleclass', StyleClass);
app.directive('tooltip', Tooltip);
app.use(ToastService);
app.use(ConfirmationService);

registerPermissionDirective(app);

// Ajouter un contenu temporaire avant le montage
import GlobalLoader from '@components/loader/GlobalLoader.vue';
const loadingElement = document.createElement('div');
loadingElement.id = 'loading';
document.body.appendChild(loadingElement);

const loaderApp = createApp(GlobalLoader);
loaderApp.mount(loadingElement);

// Initialiser les données et monter l'application
(async () => {
    try {
        await router.isReady();
        setupInactivityTimer();
    } catch (error) {
        console.error('Erreur lors de l\'initialisation de l\'application:', error);
    } finally {
        // Supprimer le contenu temporaire après l'initialisation
        document.body.removeChild(loadingElement);
        // Monter l'application
        app.mount('#app');
    }
})();
