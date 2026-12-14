import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import VueJsonPretty from 'vue-json-pretty';
import 'vue-json-pretty/lib/styles.css';
import Routes, { traceQueryRedirect } from './routes';
import AppShell from './App.vue';
import Alert from './components/Alert.vue';
import SchemeToggler from './components/SchemeToggler.vue';
import EmptyState from './components/EmptyState.vue';
import { spaBasePath } from './utils/api';
import { initTheme } from './composables/useTheme';

window.AiObservability = window.AiObservability || { path: 'ai-observability', version: 'dev' };

initTheme();

const router = createRouter({
    history: createWebHistory(spaBasePath()),
    routes: Routes,
});

router.beforeEach((to) => traceQueryRedirect(to) ?? undefined);

const app = createApp(AppShell);

app.config.globalProperties.AiObservability = window.AiObservability;

app.use(router);

app.component('VueJsonPretty', VueJsonPretty);
app.component('Alert', Alert);
app.component('SchemeToggler', SchemeToggler);
app.component('EmptyState', EmptyState);

app.mount('#ai-observability');
