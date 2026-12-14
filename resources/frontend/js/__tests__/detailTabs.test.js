import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { createRouter, createWebHistory, useRoute, useRouter } from 'vue-router';
import { onMounted } from 'vue';
import { buildDetailHash, parseDetailHash, useDetailTabs } from '../composables/useDetailTabs';
import { canGoBack, goBack } from '../utils/navigation';

const CONTEXTS = ['tags', 'metadata'];
const SPANS = ['request', 'response', 'metadata'];

function makeTabsComponent() {
    return {
        template: `<div>
            <div class="ctx">
                <button
                    v-for="t in contexts"
                    :key="t"
                    :class="{ active: activeContextTab === t }"
                    @click="selectContextTab(t)"
                >{{ t }}</button>
            </div>
            <div class="span">
                <button
                    v-for="t in spans"
                    :key="t"
                    :class="{ active: activeTab === t }"
                    @click="selectSpanTab(t)"
                >{{ t }}</button>
            </div>
        </div>`,
        setup() {
            const route = useRoute();
            const router = useRouter();
            const tabs = useDetailTabs(route, router, {
                contextAvailable: () => CONTEXTS,
                spanAvailable: () => SPANS,
            });

            onMounted(tabs.restore);

            return { ...tabs, contexts: CONTEXTS, spans: SPANS };
        },
    };
}

const listStub = { template: '<div />' };

function makeRouter() {
    return createRouter({
        history: createWebHistory('/'),
        routes: [
            { path: '/traces/:traceId', component: listStub },
            { path: '/conversations/:conversationId', component: listStub },
        ],
    });
}

function ctxTab(wrapper, title) {
    return wrapper.findAll('.ctx button').find((button) => button.text() === title);
}

function spanTab(wrapper, title) {
    return wrapper.findAll('.span button').find((button) => button.text() === title);
}

describe('detail tabs', () => {
    it('parses and builds the combined hash', () => {
        expect(parseDetailHash('#tags.request')).toEqual({ context: 'tags', span: 'request' });
        expect(parseDetailHash('#metadata.response')).toEqual({ context: 'metadata', span: 'response' });
        expect(parseDetailHash('')).toEqual({ context: null, span: null });
        expect(parseDetailHash('#nope.bogus')).toEqual({ context: null, span: null });
        expect(buildDetailHash('tags', 'request')).toBe('#tags.request');
    });

    it('defaults to the first tab without a hash', async () => {
        const router = makeRouter();

        await router.push('/traces/trace-id');

        const wrapper = mount(makeTabsComponent(), { global: { plugins: [router] } });
        await flushPromises();

        expect(ctxTab(wrapper, 'tags').classes()).toContain('active');
        expect(spanTab(wrapper, 'request').classes()).toContain('active');
    });

    it('restores both tab groups from the hash on mount', async () => {
        const router = makeRouter();

        await router.push('/traces/trace-id#metadata.response');

        const wrapper = mount(makeTabsComponent(), { global: { plugins: [router] } });
        await flushPromises();

        expect(ctxTab(wrapper, 'metadata').classes()).toContain('active');
        expect(spanTab(wrapper, 'response').classes()).toContain('active');
    });

    it('restores the selected tabs when going back to the entry', async () => {
        const router = makeRouter();

        await router.push('/traces/trace-id');

        const wrapper = mount(makeTabsComponent(), { global: { plugins: [router] } });
        await flushPromises();

        expect(ctxTab(wrapper, 'tags').classes()).toContain('active');

        await ctxTab(wrapper, 'metadata').trigger('click');
        await flushPromises();

        expect(router.currentRoute.value.hash).toBe('#metadata.request');

        await spanTab(wrapper, 'response').trigger('click');
        await flushPromises();

        expect(router.currentRoute.value.hash).toBe('#metadata.response');

        await router.push('/conversations/conversation-id');

        const returned = new Promise((resolve) => window.addEventListener('popstate', resolve, { once: true }));
        window.history.back();
        await returned;
        await flushPromises();

        expect(window.location.pathname + window.location.hash).toBe('/traces/trace-id#metadata.response');

        const remounted = mount(makeTabsComponent(), { global: { plugins: [router] } });
        await flushPromises();

        expect(ctxTab(remounted, 'metadata').classes()).toContain('active');
        expect(spanTab(remounted, 'response').classes()).toContain('active');
    });
});

describe('goBack', () => {
    it('detects router history state', () => {
        expect(canGoBack({ options: { history: { state: { back: null } } } })).toBe(false);
        expect(canGoBack({ options: { history: { state: { back: '/traces' } } } })).toBe(true);
    });

    it('pushes the fallback on a direct entry', async () => {
        const router = makeRouter();

        await router.replace('/traces/trace-id');

        expect(canGoBack(router)).toBe(false);

        goBack(router, '/traces');
        await flushPromises();

        expect(router.currentRoute.value.path).toBe('/traces');
    });

    it('goes back without pushing a new entry', async () => {
        const router = makeRouter();

        await router.push('/traces');
        await router.push('/traces/trace-id');

        expect(canGoBack(router)).toBe(true);

        const returned = new Promise((resolve) => window.addEventListener('popstate', resolve, { once: true }));
        goBack(router, '/traces');
        await returned;
        await flushPromises();

        expect(router.currentRoute.value.path).toBe('/traces');
        expect(window.location.pathname).toBe('/traces');
    });
});
