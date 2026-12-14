<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EntryLink from '../components/EntryLink.vue';
import PageHeader from '../components/PageHeader.vue';
import TimeAgoCell from '../components/TimeAgoCell.vue';
import TraceFilters from '../components/TraceFilters.vue';
import TraceTable from '../components/TraceTable.vue';
import Pagination from '../components/Pagination.vue';
import StatusBadge from '../components/StatusBadge.vue';
import Icon from '../components/Icon.vue';
import { useTraces } from '../composables/useTraces';
import { activeFilterCount, fromParams, toParams } from '../utils/filters';
import { formatCost, formatDuration, formatTokens, shortClass } from '../utils/format';

const route = useRoute();
const router = useRouter();

const view = computed(() => {
    const value = route.query.view;

    return typeof value === 'string' ? value : null;
});

const filters = computed(() => fromParams(route.query, view.value));

const { traces, meta, filterOptions, loading, error, refresh } = useTraces(filters);

function open(trace) {
    if (!trace?.trace_id) {
        return;
    }

    router.push(`/traces/${trace.trace_id}`);
}

function setFilters(next) {
    const query = toParams(next);

    if (view.value) {
        query.view = view.value;
    }

    router.replace({ query });
}

function resetFilters() {
    const base = fromParams({}, view.value);
    const query = toParams(base);

    if (view.value) {
        query.view = view.value;
    }

    router.replace({ query });
}

function title() {
    switch (view.value) {
        case 'failures':
            return 'Failures';
        case 'tools':
            return 'Tool calls';
        case 'slow':
            return 'Slow traces';
        default:
            return 'Traces';
    }
}

function subtitle() {
    switch (view.value) {
        case 'failures':
            return 'Traces that ended in failure.';
        case 'tools':
            return 'Traces that called tools.';
        case 'slow':
            return 'Traces slower than one second.';
        default:
            return 'Every recorded AI execution.';
    }
}
</script>

<template>
    <div class="p-2">
        <PageHeader
            :title="title()"
            :count="meta.total ?? null"
            :subtitle="subtitle()"
        />
        <div class="mt-4 d-flex justify-content-end">
            <button
                type="button"
                class="btn btn-muted btn-sm d-inline-flex align-items-center gap-2"
                @click.prevent="refresh()"
            >
                <Icon
                    name="timer"
                    :class="loading ? 'spin' : ''"
                />
                Refresh
            </button>
        </div>
        <div class="mt-3">
            <TraceFilters
                :filters="filters"
                :options="filterOptions"
                @change="(patch) => setFilters({ ...filters, ...patch })"
                @reset="resetFilters"
            />
        </div>
        <div class="mt-4">
            <p
                v-if="error"
                class="alert alert-danger d-flex align-items-center justify-content-between gap-3"
                role="alert"
            >
                <span>{{ error }}</span>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-danger flex-shrink-0"
                    @click.prevent="refresh()"
                >
                    Try again
                </button>
            </p>
            <TraceTable
                v-else
                :traces="traces"
                :loading="loading"
                :filtered="activeFilterCount(filters) > 0"
                @open="open"
                @clear-filters="resetFilters"
            >
                <template #identity="{ trace }">
                    <td>
                        <div class="min-w-0">
                            <span class="d-inline-flex align-items-center gap-1 min-w-0 mw-100">
                                <entry-link
                                    :to="`/traces/${trace.trace_id}`"
                                    :text="shortClass(trace.agent_class) !== '—' ? shortClass(trace.agent_class) : trace.name"
                                />
                                <Icon name="arrowUpRight" />
                            </span>
                            <div class="small text-muted text-truncate">
                                <span v-if="trace.feature">{{ trace.feature }}</span><span v-if="trace.feature && trace.tool_count > 0"> · </span><span v-if="trace.tool_count > 0">{{ trace.tool_count }} {{ trace.tool_count === 1 ? 'tool call' : 'tool calls' }}</span><span v-if="!trace.feature && trace.tool_count === 0">{{ trace.name }}</span>
                            </div>
                            <div
                                v-if="trace.conversation_id"
                                class="small text-muted text-truncate font-monospace"
                            >
                                <entry-link
                                    :to="`/conversations/${trace.conversation_id}`"
                                    :text="trace.conversation_id"
                                />
                            </div>
                        </div>
                    </td>
                </template>
                <template #status="{ trace }">
                    <td>
                        <StatusBadge
                            :status="trace.status"
                            compact
                        />
                    </td>
                </template>
                <template #model="{ trace }">
                    <td>
                        <div>{{ trace.provider ?? '—' }}</div>
                        <div class="small text-muted text-truncate font-monospace">
                            {{ trace.model ?? '—' }}
                        </div>
                    </td>
                </template>
                <template #tokens="{ trace }">
                    <td class="text-end">
                        {{ formatTokens(trace.total_tokens) }}
                    </td>
                </template>
                <template #cost="{ trace }">
                    <td class="text-end">
                        <span class="text-muted">{{ formatCost(trace.estimated_cost, trace.currency) }}</span>
                    </td>
                </template>
                <template #latency="{ trace }">
                    <td class="text-end">
                        {{ formatDuration(trace.duration_ms) }}
                    </td>
                </template>
                <template #started="{ trace }">
                    <TimeAgoCell :value="trace.started_at ?? ''" />
                </template>
            </TraceTable>
            <Pagination
                v-if="!error"
                class="mt-3"
                :meta="meta"
                :per-page="filters.per_page"
                @page="(page) => setFilters({ ...filters, page })"
                @per-page="(perPage) => setFilters({ ...filters, page: 1, per_page: perPage })"
            />
        </div>
    </div>
</template>
