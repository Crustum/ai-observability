import { ref } from 'vue';

export const CONTEXT_TABS = ['tags', 'metadata'];
export const SPAN_TABS = ['request', 'response', 'metadata'];

export const DEFAULT_CONTEXT_TAB = 'tags';
export const DEFAULT_SPAN_TAB = 'request';

export function parseDetailHash(hash) {
    const clean = String(hash || '').replace(/^#/, '');
    const [context, span] = clean.split('.');

    return {
        context: CONTEXT_TABS.includes(context) ? context : null,
        span: SPAN_TABS.includes(span) ? span : null,
    };
}

export function buildDetailHash(contextTab, spanTab) {
    return `#${contextTab}.${spanTab}`;
}

function firstAvailable(available, fallback) {
    return available.includes(fallback) ? fallback : (available[0] ?? fallback);
}

export function useDetailTabs(route, router, sources) {
    const activeContextTab = ref(DEFAULT_CONTEXT_TAB);
    const activeTab = ref(DEFAULT_SPAN_TAB);

    function contextTabs() {
        const available = sources.contextAvailable();

        return Array.isArray(available) && available.length > 0 ? available : [...CONTEXT_TABS];
    }

    function spanTabs() {
        const available = sources.spanAvailable();

        return Array.isArray(available) && available.length > 0 ? available : [...SPAN_TABS];
    }

    function restore() {
        const { context, span } = parseDetailHash(route.hash);
        const contexts = contextTabs();
        const spans = spanTabs();

        activeContextTab.value = context && contexts.includes(context) ? context : firstAvailable(contexts, DEFAULT_CONTEXT_TAB);
        activeTab.value = span && spans.includes(span) ? span : firstAvailable(spans, DEFAULT_SPAN_TAB);
    }

    function persist() {
        const next = buildDetailHash(activeContextTab.value, activeTab.value);

        if (route.hash !== next) {
            router.replace({ hash: next });
        }
    }

    function selectContextTab(tab) {
        if (!contextTabs().includes(tab)) {
            return;
        }

        activeContextTab.value = tab;
        persist();
    }

    function selectSpanTab(tab) {
        if (!spanTabs().includes(tab)) {
            return;
        }

        activeTab.value = tab;
        persist();
    }

    return { activeContextTab, activeTab, restore, selectContextTab, selectSpanTab };
}
