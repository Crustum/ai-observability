import { mount } from '@vue/test-utils';
import { readFileSync } from 'fs';
import { dirname, resolve } from 'path';
import { fileURLToPath } from 'url';
import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import Routes, { traceQueryRedirect } from '../routes';

const root = dirname(fileURLToPath(import.meta.url));
const sidebarSource = readFileSync(resolve(root, '../components/Sidebar.vue'), 'utf8');

const sidebarTargets = [...sidebarSource.matchAll(/to: '([^']+)'/g)].map((match) => match[1]);
const plainSidebarPaths = [...new Set(sidebarTargets.map((to) => to.split('?')[0]))];

function fullPaths(records, prefix = '') {
    return records.flatMap((record) => {
        if (record.redirect) {
            return [];
        }

        if (!record.children) {
            return [prefix + record.path];
        }

        return record.children.map((child) => {
            if (child.path === '') {
                return prefix + record.path;
            }

            return `${prefix + record.path}/${child.path}`;
        });
    });
}

function makeRouter() {
    return createRouter({ history: createMemoryHistory(), routes: Routes });
}

async function activeLinksAt(path) {
    const router = makeRouter();

    await router.push(path);
    await router.isReady();

    const wrapper = mount(
        {
            template: `<div>
                <router-link v-for="link in sidebar" :key="link" :to="link" active-class="active">{{ link }}</router-link>
            </div>`,
            data: () => ({ sidebar: plainSidebarPaths }),
        },
        { global: { plugins: [router] } },
    );

    return wrapper.findAll('a.active').map((link) => link.text());
}

describe('routes', () => {
    const paths = fullPaths(Routes);

    it('reads the sidebar links from Sidebar.vue', () => {
        expect(sidebarTargets).toContain('/overview');
        expect(sidebarTargets).toContain('/conversations');
        expect(sidebarTargets).toContain('/traces');
        expect(plainSidebarPaths).toEqual(['/overview', '/conversations', '/traces']);
    });

    it('exposes overview, traces and trace detail', () => {
        expect(paths).toContain('/overview');
        expect(paths).toContain('/traces');
        expect(paths).toContain('/traces/:traceId');
    });

    it('exposes conversations and conversation detail', () => {
        expect(paths).toContain('/conversations');
        expect(paths).toContain('/conversations/:conversationId');
    });

    it('redirects home to overview', () => {
        const home = Routes.find((route) => route.path === '/');

        expect(home?.redirect).toBe('/overview');
    });

    it('redirects trace query links to the trace page', () => {
        expect(traceQueryRedirect({ path: '/traces', query: { trace: 'abc' } })).toEqual({
            path: '/traces/abc',
            query: {},
        });
    });

    it('ignores other paths and empty trace params', () => {
        expect(traceQueryRedirect({ path: '/overview', query: { trace: 'abc' } })).toBeNull();
        expect(traceQueryRedirect({ path: '/traces', query: {} })).toBeNull();
    });

    it('marks only the matching sidebar link active on a list screen', async () => {
        for (const link of plainSidebarPaths) {
            expect(await activeLinksAt(link)).toEqual([link]);
        }
    });

    it('keeps the list link active on a preview screen', async () => {
        for (const link of ['/traces', '/conversations']) {
            expect(await activeLinksAt(`${link}/entry-id`)).toEqual([link]);
        }
    });

    it('resolves the named list and preview routes', () => {
        const router = makeRouter();

        expect(router.resolve({ name: 'traces' }).path).toBe('/traces');
        expect(router.resolve({ name: 'trace', params: { traceId: 'abc' } }).path).toBe('/traces/abc');
        expect(router.resolve({ name: 'conversations' }).path).toBe('/conversations');
        expect(router.resolve({ name: 'conversation', params: { conversationId: 'abc' } }).path).toBe(
            '/conversations/abc',
        );
    });
});
