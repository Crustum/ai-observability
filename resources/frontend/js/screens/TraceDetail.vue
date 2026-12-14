<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AttributeRow from '../components/AttributeRow.vue';
import EntryLink from '../components/EntryLink.vue';
import FlagBadge from '../components/FlagBadge.vue';
import Icon from '../components/Icon.vue';
import JsonView from '../components/JsonView.vue';
import SpanContent from '../components/SpanContent.vue';
import StatusBadge from '../components/StatusBadge.vue';
import { useDetailTabs } from '../composables/useDetailTabs';
import { useTrace } from '../composables/useTrace';
import { goBack } from '../utils/navigation';
import { flattenSpans, formatCost, formatDate, formatDuration, formatTokens, shortClass } from '../utils/format';
import { spanSections } from '../utils/payloadSections';

const props = defineProps({
    traceId: {
        type: String,
        required: true,
    },
});

const router = useRouter();
const route = useRoute();

const traceIdRef = computed(() => props.traceId);
const { trace, loading, error, refresh } = useTrace(traceIdRef);

const selectedSpan = ref(null);

function availableSpanTabs(span) {
    return [
        ['request', span?.request],
        ['response', span?.response],
        ['metadata', span?.metadata],
    ]
        .filter(([, value]) => value !== null && value !== undefined)
        .map(([name]) => name);
}

const { activeTab, activeContextTab, restore, selectContextTab, selectSpanTab } = useDetailTabs(route, router, {
    contextAvailable: () => {
        if (!trace.value) {
            return ['tags', 'metadata'];
        }

        return trace.value.tags ? ['tags', 'metadata'] : ['metadata'];
    },
    spanAvailable: () => availableSpanTabs(selectedSpan.value),
});

watch(() => trace.value?.trace_id, () => {
    selectedSpan.value = null;
    restore();
});

watch(selectedSpan, () => {
    restore();
});

const spans = computed(() => flattenSpans(trace.value?.spans ?? []));
const contentSections = computed(() => spanSections(selectedSpan.value));

const typeIcons = {
    agent: 'sparkles',
    model: 'zap',
    tool: 'wrench',
    mcp: 'plug',
    embedding: 'database',
    rerank: 'arrowUpDown',
    vector_store: 'database',
    image: 'image',
    audio: 'audio',
    transcription: 'timer',
    internal: 'info',
};

function iconFor(type) {
    return typeIcons[type] ?? 'dots';
}

function spanPosition(span) {
    const traceStart = new Date(trace.value.started_at).getTime();
    const spanStart = new Date(span.started_at).getTime();
    const traceDuration = Math.max(Number(trace.value.duration_ms) || 1, 1);
    const spanDuration = Math.max(Number(span.duration_ms) || 0, 1);

    if (!Number.isFinite(traceStart) || !Number.isFinite(spanStart)) {
        return { left: 0, width: 3 };
    }

    const left = Math.max(0, Math.min(97, ((spanStart - traceStart) / traceDuration) * 100));
    const width = Math.max(3, Math.min(100 - left, (spanDuration / traceDuration) * 100));

    return { left, width };
}

function barClass(span) {
    if (span.status === 'failed') {
        return 'bg-danger';
    }

    if (span.type === 'model') {
        return 'bg-warning';
    }

    if (span.type === 'tool' || span.type === 'mcp') {
        return 'bg-info';
    }

    return 'bg-secondary';
}

function back() {
    goBack(router, '/traces');
}

function onKeydown(event) {
    if (event.key !== 'Escape') {
        return;
    }

    if (selectedSpan.value) {
        selectedSpan.value = null;
    } else {
        back();
    }
}

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
    restore();
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
});

function metricItems() {
    if (!trace.value) {
        return [];
    }

    return [
        ['Status', trace.value.status],
        ['Duration', formatDuration(trace.value.duration_ms)],
        ['Total tokens', formatTokens(trace.value.total_tokens)],
        ['Estimated cost', formatCost(trace.value.estimated_cost, trace.value.currency)],
        ['Spans / tools', `${trace.value.span_count} / ${trace.value.tool_count}`],
        ['Started', formatDate(trace.value.started_at)],
    ];
}
</script>

<template>
    <div class="p-2">
        <div v-if="loading || !trace">
            <div
                v-if="error"
                class="card"
            >
                <div class="card-body text-center py-5">
                    <h1 class="fs-5">
                        Trace could not be loaded
                    </h1>
                    <p class="text-muted">
                        {{ error }}
                    </p>
                    <div class="d-flex justify-content-center gap-2">
                        <button
                            type="button"
                            class="btn btn-muted btn-sm"
                            @click.prevent="back()"
                        >
                            Back
                        </button>
                        <button
                            type="button"
                            class="btn btn-primary btn-sm"
                            @click.prevent="refresh()"
                        >
                            Try again
                        </button>
                    </div>
                </div>
            </div>
            <div v-else>
                <div
                    v-for="n in 3"
                    :key="n"
                    class="placeholder-glow mb-2"
                >
                    <span class="placeholder col-12" />
                </div>
            </div>
        </div>

        <template v-else>
            <button
                type="button"
                class="btn btn-sm d-inline-flex align-items-center gap-1 mb-3"
                @click.prevent="back()"
            >
                <Icon name="chevronLeft" />
                All traces
            </button>

            <header class="d-grid gap-3 pb-4 border-bottom">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <StatusBadge :status="trace.status" />
                    <span
                        v-if="trace.feature"
                        class="badge badge-chip"
                    >{{ trace.feature }}</span>
                    <flag-badge
                        :show="trace.status === 'failed'"
                        label="Failed"
                        variant="danger"
                    />
                </div>
                <h1 class="fs-4 mb-0">
                    {{ trace.name }}
                </h1>
                <div class="d-flex flex-wrap gap-x-4 gap-y-1 small text-muted">
                    <span>{{ shortClass(trace.agent_class) }}</span>
                    <span class="font-monospace">{{ trace.provider ?? '—' }} / {{ trace.model ?? '—' }}</span>
                </div>
            </header>

            <dl class="row g-3 py-4 border-bottom">
                <div
                    v-for="[label, value] in metricItems()"
                    :key="label"
                    class="col-6 col-md-4 col-xl-2"
                >
                    <dt class="small text-muted fw-medium">
                        {{ label }}
                    </dt>
                    <dd class="fw-medium mb-0">
                        {{ value }}
                    </dd>
                </div>
            </dl>

            <p
                v-if="trace.detail_limits?.spans_truncated || trace.detail_limits?.events_truncated"
                class="alert alert-warning mt-4"
                role="note"
            >
                This trace is larger than the dashboard display limit. Showing up to
                {{ Number(trace.detail_limits.max_spans).toLocaleString() }} spans and
                {{ Number(trace.detail_limits.max_events).toLocaleString() }} lifecycle events.
            </p>

            <section
                aria-label="Run context"
                class="my-4"
            >
                <div class="card-bg-secondary">
                    <div class="row g-0 mx-0">
                        <div class="col-12 col-md-6">
                            <table class="table mb-0 table-borderless">
                                <tbody>
                                    <attribute-row
                                        title="Trace ID"
                                        :value="trace.trace_id"
                                        code
                                    />
                                    <attribute-row
                                        title="Agent"
                                        :value="trace.agent_class ?? '—'"
                                        code
                                    />
                                    <attribute-row
                                        title="Provider"
                                        :value="trace.provider ?? '—'"
                                    />
                                    <attribute-row
                                        title="Model"
                                        :value="trace.model ?? '—'"
                                        code
                                    />
                                </tbody>
                            </table>
                        </div>
                        <div class="col-12 col-md-6">
                            <table class="table mb-0 table-borderless">
                                <tbody>
                                    <attribute-row title="Started">
                                        {{ formatDate(trace.started_at) }}
                                    </attribute-row>
                                    <attribute-row title="Input / output">
                                        {{ formatTokens(trace.input_tokens) }} / {{ formatTokens(trace.output_tokens) }}
                                    </attribute-row>
                                    <attribute-row title="User">
                                        {{ trace.user?.id ?? '—' }}
                                    </attribute-row>
                                    <attribute-row
                                        v-if="trace.conversation_id"
                                        title="Conversation"
                                    >
                                        <entry-link
                                            :to="`/conversations/${trace.conversation_id}`"
                                            :text="trace.conversation_id"
                                            code
                                        />
                                    </attribute-row>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div
                    v-if="trace.tags || trace.metadata"
                    class="mt-3"
                >
                    <div
                        class="info-tabs nav"
                        role="tablist"
                        aria-label="Trace context payloads"
                    >
                        <div
                            v-for="tab in [['tags', 'Tags'], ['metadata', 'Metadata']]"
                            :key="tab[0]"
                            class="nav-item"
                        >
                            <button
                                v-if="trace[tab[0]]"
                                type="button"
                                role="tab"
                                :aria-selected="activeContextTab === tab[0]"
                                class="nav-link"
                                :class="{ active: activeContextTab === tab[0] }"
                                @click.prevent="selectContextTab(tab[0])"
                            >
                                {{ tab[1] }}
                            </button>
                        </div>
                    </div>
                    <JsonView
                        v-if="activeContextTab === 'tags' && trace.tags"
                        class="mt-3"
                        label="Tags"
                        :value="trace.tags"
                    />
                    <JsonView
                        v-if="activeContextTab === 'metadata' && trace.metadata"
                        class="mt-3"
                        label="Metadata"
                        :value="trace.metadata"
                    />
                </div>
                <div
                    v-if="(trace.events ?? []).length > 0"
                    class="card-body border-top"
                >
                    <h2 class="fs-6">
                        Lifecycle events
                    </h2>
                    <p class="small text-muted">
                        Provider, retry, streaming, and failover events recorded during this trace.
                    </p>
                    <details
                        v-for="event in trace.events"
                        :key="event.id"
                        class="card mb-2"
                    >
                        <summary class="card-body py-2 d-flex align-items-center justify-content-between gap-3">
                            <span class="font-monospace small fw-medium text-break">{{ event.event_type }}</span>
                            <span class="small text-muted text-nowrap">{{ formatDate(event.occurred_at) }}</span>
                        </summary>
                        <div
                            v-if="event.payload"
                            class="px-3 pb-3"
                        >
                            <JsonView
                                label="Event payload"
                                :value="event.payload"
                            />
                        </div>
                    </details>
                </div>
            </section>

            <section aria-labelledby="timeline-heading">
                <div class="d-flex align-items-end justify-content-between gap-4 pb-3 border-bottom">
                    <div>
                        <h2
                            id="timeline-heading"
                            class="fs-5 mb-1"
                        >
                            Trace timeline
                        </h2>
                        <p class="text-muted small mb-0">
                            Select a span to inspect its request, response, usage, and errors.
                        </p>
                    </div>
                    <div class="small text-muted text-nowrap">
                        {{ trace.span_count }} spans
                    </div>
                </div>
                <div>
                    <button
                        v-for="span in spans"
                        :key="span.span_id"
                        type="button"
                        class="span-row d-grid w-100 text-start"
                        :style="{ paddingLeft: `${span.depth * 1.25}rem` }"
                        @click="selectedSpan = span"
                    >
                        <Icon :name="iconFor(span.type)" />
                        <span class="min-w-0">
                            <span class="d-flex align-items-center gap-2 min-w-0">
                                <span class="text-truncate fw-medium">{{ span.name }}</span>
                                <span class="badge badge-chip font-monospace">{{ span.type }}</span>
                            </span>
                            <span class="d-flex flex-wrap gap-2 small text-muted">
                                <span>#{{ span.sequence }}</span>
                                <span v-if="span.provider">{{ span.provider }}</span>
                                <span
                                    v-if="span.model"
                                    class="text-truncate font-monospace"
                                >{{ span.model }}</span>
                                <span>{{ formatDuration(span.duration_ms) }}</span>
                            </span>
                            <span
                                v-if="span.error?.message"
                                class="d-block text-truncate small text-danger"
                            >{{ span.error.message }}</span>
                        </span>
                        <span class="span-bar">
                            <span
                                class="span-bar-fill"
                                :class="barClass(span)"
                                :style="{ left: `${spanPosition(span).left}%`, width: `${spanPosition(span).width}%` }"
                            />
                        </span>
                        <Icon name="chevronRight" />
                    </button>
                </div>
            </section>
        </template>

        <div
            v-if="selectedSpan"
            class="span-drawer-backdrop"
            @click="selectedSpan = null"
        />
        <aside
            v-if="selectedSpan"
            class="span-drawer"
            role="dialog"
            aria-modal="true"
            aria-labelledby="span-title"
        >
            <div class="d-flex align-items-start justify-content-between gap-4 p-4 border-bottom">
                <div class="min-w-0 d-grid gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <StatusBadge :status="selectedSpan.status" />
                        <span class="badge badge-chip font-monospace">{{ selectedSpan.type }}</span>
                        <span
                            v-if="selectedSpan.metadata?.pricing?.tier"
                            class="badge badge-chip font-monospace"
                            :title="`Pricing tier applied to this span: ${selectedSpan.metadata.pricing.tier} rates`"
                        >{{ selectedSpan.metadata.pricing.tier }}</span>
                    </div>
                    <h2
                        id="span-title"
                        class="fs-5 mb-0"
                    >
                        {{ selectedSpan.name }}
                    </h2>
                    <div class="font-monospace small text-muted text-break">
                        {{ selectedSpan.span_id }}
                    </div>
                </div>
                <button
                    type="button"
                    class="ai-observability-icon-btn flex-shrink-0"
                    aria-label="Close span details"
                    @click.prevent="selectedSpan = null"
                >
                    <Icon name="x" />
                </button>
            </div>
            <div class="p-4 overflow-y-auto">
                <dl class="row g-3">
                    <div class="col-6 col-md-4">
                        <dt class="small text-muted">
                            Duration
                        </dt>
                        <dd class="mb-0">
                            {{ formatDuration(selectedSpan.duration_ms) }}
                        </dd>
                    </div>
                    <div class="col-6 col-md-4">
                        <dt class="small text-muted">
                            Tokens
                        </dt>
                        <dd class="mb-0">
                            {{ formatTokens(selectedSpan.total_tokens) }}
                        </dd>
                    </div>
                    <div class="col-6 col-md-4">
                        <dt class="small text-muted">
                            Parent span
                        </dt>
                        <dd class="mb-0 font-monospace text-truncate">
                            {{ selectedSpan.parent_span_id ?? 'Root' }}
                        </dd>
                    </div>
                    <div class="col-6 col-md-4">
                        <dt class="small text-muted">
                            Provider
                        </dt>
                        <dd class="mb-0">
                            {{ selectedSpan.provider ?? '—' }}
                        </dd>
                    </div>
                    <div class="col-6 col-md-4">
                        <dt class="small text-muted">
                            Model
                        </dt>
                        <dd class="mb-0 font-monospace text-truncate">
                            {{ selectedSpan.model ?? '—' }}
                        </dd>
                    </div>
                    <div class="col-6 col-md-4">
                        <dt class="small text-muted">
                            Estimated cost
                        </dt>
                        <dd class="mb-0">
                            {{ formatCost(selectedSpan.estimated_cost, selectedSpan.currency) }}
                        </dd>
                    </div>
                    <div class="col-6 col-md-4">
                        <dt class="small text-muted">
                            Time to first token
                        </dt>
                        <dd class="mb-0">
                            {{ formatDuration(selectedSpan.metadata?.time_to_first_token_ms) }}
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="selectedSpan.error?.message"
                    class="alert alert-danger mt-4"
                    role="alert"
                >
                    <div class="d-flex gap-2">
                        <Icon name="alert" />
                        <div>
                            <h3 class="fs-6">
                                {{ selectedSpan.error.type ?? 'Span failed' }}
                            </h3>
                            <p class="mb-0 text-break">
                                {{ selectedSpan.error.message }}
                            </p>
                        </div>
                    </div>
                </div>

                <SpanContent
                    v-if="contentSections.length > 0"
                    class="mt-4"
                    :sections="contentSections"
                />

                <div
                    class="mt-4"
                    role="tablist"
                    aria-label="Span payloads"
                >
                    <div class="info-tabs nav">
                        <div
                            v-for="tab in [['request', 'Request'], ['response', 'Response'], ['metadata', 'Metadata']]"
                            :key="tab[0]"
                            class="nav-item"
                        >
                            <button
                                v-if="selectedSpan[tab[0]] !== null && selectedSpan[tab[0]] !== undefined"
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === tab[0]"
                                class="nav-link"
                                :class="{ active: activeTab === tab[0] }"
                                @click.prevent="selectSpanTab(tab[0])"
                            >
                                {{ tab[1] }}
                            </button>
                        </div>
                    </div>
                    <JsonView
                        v-if="activeTab === 'request' && selectedSpan.request !== null"
                        class="mt-3"
                        label="Request payload"
                        :value="selectedSpan.request"
                    />
                    <JsonView
                        v-if="activeTab === 'response' && selectedSpan.response !== null"
                        class="mt-3"
                        label="Response payload"
                        :value="selectedSpan.response"
                    />
                    <JsonView
                        v-if="activeTab === 'metadata' && selectedSpan.metadata !== null"
                        class="mt-3"
                        label="Span metadata"
                        :value="selectedSpan.metadata"
                    />
                </div>
            </div>
        </aside>
    </div>
</template>

<style scoped>
.span-row {
    grid-template-columns: auto minmax(0, 1fr) auto;
    gap: 0.75rem;
    align-items: start;
    padding: 1rem 0.5rem 1rem 0;
    border: 0;
    border-bottom: 1px solid var(--bs-border-color);
    background: transparent;
    border-radius: 0;
    color: inherit;
    cursor: pointer;
}

.span-bar {
    display: none;
}

.span-drawer-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1040;
}

.span-drawer {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    z-index: 1050;
    width: 100%;
    max-width: 42rem;
    display: flex;
    flex-direction: column;
    box-shadow: var(--bs-box-shadow-lg);
    overflow: hidden;
}

@media (min-width: 992px) {
    .span-row {
        grid-template-columns: auto minmax(12rem, 3fr) minmax(8rem, 2fr) auto;
        align-items: center;
    }

    .span-bar {
        display: block;
        position: relative;
        height: 1.75rem;
        overflow: hidden;
        border-radius: 0.375rem;
    }

    .span-bar-fill {
        position: absolute;
        top: 0.5rem;
        height: 0.75rem;
        min-width: 0.25rem;
        border-radius: 0.125rem;
    }
}
</style>
