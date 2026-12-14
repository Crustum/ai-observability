<script setup>
import EmptyState from './EmptyState.vue';
import Icon from './Icon.vue';
import StatusBadge from './StatusBadge.vue';
import TimeAgoCell from './TimeAgoCell.vue';

const props = defineProps({
    traces: {
        type: Array,
        default: () => [],
    },
    loading: {
        type: Boolean,
        default: false,
    },
    filtered: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['open', 'clear-filters']);
</script>

<template>
    <div>
        <div v-if="props.loading && props.traces.length === 0">
            <div
                v-for="n in 5"
                :key="n"
                class="placeholder-glow mb-2"
            >
                <span class="placeholder col-12" />
            </div>
        </div>
        <div
            v-else-if="props.traces.length === 0 && props.filtered"
            data-testid="traces-no-matches"
        >
            <EmptyState title="No matching traces">
                <p>
                    Nothing here fits what you're looking for.
                    <button
                        type="button"
                        class="btn btn-link p-0 align-baseline"
                        @click="emit('clear-filters')"
                    >
                        Clear the filters
                    </button>
                    to see everything again.
                </p>
            </EmptyState>
        </div>
        <div
            v-else-if="props.traces.length === 0"
            data-testid="traces-empty"
        >
            <EmptyState title="No traces yet">
                <p>Run an AI agent. Its execution will appear here automatically.</p>
            </EmptyState>
        </div>
        <div
            v-else
            class="table-responsive"
        >
            <table
                class="table"
                data-testid="traces-table"
            >
                <thead>
                    <tr>
                        <th>Agent</th>
                        <th>Status</th>
                        <th>Provider / model</th>
                        <th class="text-end">
                            Tokens
                        </th>
                        <th class="text-end">
                            Cost
                        </th>
                        <th class="text-end">
                            Latency
                        </th>
                        <th>Started</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="trace in props.traces"
                        :key="trace.trace_id"
                        class="trace-row"
                        tabindex="0"
                        @click="emit('open', trace)"
                        @keydown.enter="emit('open', trace)"
                    >
                        <slot
                            name="identity"
                            :trace="trace"
                        >
                            <td>{{ trace.name }}</td>
                        </slot>
                        <slot
                            name="status"
                            :trace="trace"
                        >
                            <td>
                                <StatusBadge
                                    :status="trace.status"
                                    compact
                                />
                            </td>
                        </slot>
                        <slot
                            name="model"
                            :trace="trace"
                        >
                            <td>{{ trace.provider ?? '—' }}</td>
                        </slot>
                        <slot
                            name="tokens"
                            :trace="trace"
                        >
                            <td class="text-end">
                                {{ trace.total_tokens ?? '—' }}
                            </td>
                        </slot>
                        <slot
                            name="cost"
                            :trace="trace"
                        >
                            <td class="text-end">
                                {{ trace.estimated_cost ?? '—' }}
                            </td>
                        </slot>
                        <slot
                            name="latency"
                            :trace="trace"
                        >
                            <td class="text-end">
                                {{ trace.duration_ms ?? '—' }}
                            </td>
                        </slot>
                        <slot
                            name="started"
                            :trace="trace"
                        >
                            <TimeAgoCell :value="trace.started_at ?? ''" />
                        </slot>
                    </tr>
                </tbody>
            </table>
        </div>
        <p
            v-if="props.loading && props.traces.length > 0"
            class="small text-muted mt-2 mb-0 d-flex align-items-center gap-2"
        >
            <Icon
                name="timer"
                class="spin"
            />
            Refreshing…
        </p>
    </div>
</template>

<style scoped>
.trace-row {
    cursor: pointer;
}

.trace-row:hover {
    background: var(--bs-tertiary-bg);
}
</style>
