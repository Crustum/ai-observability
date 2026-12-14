import Overview from './screens/Overview.vue';
import Traces from './screens/Traces.vue';
import TraceDetail from './screens/TraceDetail.vue';
import Conversations from './screens/Conversations.vue';
import ConversationDetail from './screens/ConversationDetail.vue';

export const TRACE_QUERY_PARAM = 'trace';

export function traceQueryRedirect(to) {
    if (to.path !== '/traces') {
        return null;
    }

    const traceId = Array.isArray(to.query[TRACE_QUERY_PARAM])
        ? to.query[TRACE_QUERY_PARAM][0]
        : to.query[TRACE_QUERY_PARAM];

    if (typeof traceId !== 'string' || traceId === '') {
        return null;
    }

    const query = { ...to.query };

    delete query[TRACE_QUERY_PARAM];

    return { path: `/traces/${traceId}`, query };
}

export default [
    { path: '/', name: 'home', redirect: '/overview' },
    { path: '/overview', name: 'overview', component: Overview },
    {
        path: '/traces',
        children: [
            { path: '', name: 'traces', component: Traces },
            { path: ':traceId', name: 'trace', component: TraceDetail, props: true },
        ],
    },
    {
        path: '/conversations',
        children: [
            { path: '', name: 'conversations', component: Conversations },
            { path: ':conversationId', name: 'conversation', component: ConversationDetail, props: true },
        ],
    },
];
