<script setup>
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import PageHeader from '../components/PageHeader.vue';
import Icon from '../components/Icon.vue';
import { useOverview } from '../composables/useOverview';
import { formatCost, formatDuration, formatRelativeDate, formatTokens, shortClass } from '../utils/format';

const router = useRouter();

const { overview, loading, error, refresh } = useOverview();

const metrics = computed(() => overview.value?.metrics ?? null);

function open(traceId) {
    if (!traceId) {
        return;
    }

    router.push(`/traces/${traceId}`);
}

function rankedItems(list) {
    return Array.isArray(list) ? list : [];
}
</script>

<template>
    <div class="p-2">
        <PageHeader
            title="Overview"
            subtitle="Today’s AI activity, reliability, and usage"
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

        <div
            v-if="loading && !overview"
            class="mt-4"
        >
            <div
                v-for="n in 3"
                :key="n"
                class="placeholder-glow mb-2"
            >
                <span class="placeholder col-12" />
            </div>
        </div>

        <p
            v-else-if="error"
            class="alert alert-danger d-flex align-items-center justify-content-between gap-3 mt-4"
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

        <template v-else-if="overview">
            <dl class="mt-4 row g-3 overview-metrics">
                <div class="col-6 col-md-4 col-xl-2">
                    <dt class="small text-muted">
                        Traces today
                    </dt>
                    <dd class="fs-4 fw-semibold mb-0">
                        {{ Number(metrics?.trace_count ?? 0).toLocaleString() }}
                    </dd>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <dt class="small text-muted">
                        Failure rate
                    </dt>
                    <dd class="fs-4 fw-semibold mb-0">
                        {{ metrics?.failure_rate ?? 0 }}%
                    </dd>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <dt class="small text-muted">
                        Total tokens
                    </dt>
                    <dd class="fs-4 fw-semibold mb-0">
                        {{ formatTokens(metrics?.total_tokens) }}
                    </dd>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <dt class="small text-muted">
                        Estimated cost
                    </dt>
                    <dd class="fs-4 fw-semibold mb-0">
                        {{ formatCost(metrics?.estimated_cost, metrics?.currency) }}
                    </dd>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <dt class="small text-muted">
                        Average latency
                    </dt>
                    <dd class="fs-4 fw-semibold mb-0">
                        {{ formatDuration(metrics?.average_duration_ms) }}
                    </dd>
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <dt class="small text-muted">
                        P95 latency
                    </dt>
                    <dd class="fs-4 fw-semibold mb-0">
                        {{ formatDuration(metrics?.p95_duration_ms) }}
                    </dd>
                </div>
            </dl>

            <section
                class="mt-5"
                aria-labelledby="usage-reports-heading"
            >
                <h2
                    id="usage-reports-heading"
                    class="fs-5"
                >
                    Usage reports
                </h2>
                <p class="text-muted">
                    The busiest agents, models, and tools today.
                </p>
                <div class="d-grid gap-4">
                    <div>
                        <section class="card overflow-hidden">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <h3 class="h6 m-0">
                                    Top agents
                                </h3>
                            </div>
                            <ol
                                v-if="rankedItems(overview.top_agents).length > 0"
                                class="list-group list-group-flush mb-0"
                            >
                                <li
                                    v-for="(item, index) in overview.top_agents"
                                    :key="`${item.name}-${index}`"
                                    class="list-group-item d-flex align-items-center gap-3"
                                >
                                    <span class="text-muted small">{{ index + 1 }}</span>
                                    <span class="text-truncate fw-medium flex-fill">{{ item.name }}</span>
                                    <span class="text-muted small text-nowrap">{{ item.trace_count }} runs</span>
                                </li>
                            </ol>
                            <p
                                v-else
                                class="mb-0 card-bg-secondary p-4 text-muted"
                            >
                                No agent activity today.
                            </p>
                        </section>
                    </div>
                    <div>
                        <section class="card overflow-hidden">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <h3 class="h6 m-0">
                                    Top models
                                </h3>
                            </div>
                            <ol
                                v-if="rankedItems(overview.top_models).length > 0"
                                class="list-group list-group-flush mb-0"
                            >
                                <li
                                    v-for="(item, index) in overview.top_models"
                                    :key="`${item.name}-${item.provider ?? ''}-${index}`"
                                    class="list-group-item d-flex align-items-center gap-3"
                                >
                                    <span class="text-muted small">{{ index + 1 }}</span>
                                    <span class="min-w-0 flex-fill">
                                        <span class="d-block text-truncate fw-medium">{{ item.name }}</span>
                                        <span
                                            v-if="item.provider"
                                            class="d-block text-truncate small text-muted font-monospace"
                                        >{{ item.provider }}</span>
                                    </span>
                                    <span class="text-muted small text-nowrap">{{ item.trace_count }} calls</span>
                                </li>
                            </ol>
                            <p
                                v-else
                                class="mb-0 card-bg-secondary p-4 text-muted"
                            >
                                No model activity today.
                            </p>
                        </section>
                    </div>
                    <div>
                        <section class="card overflow-hidden">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <h3 class="h6 m-0">
                                    Top tools
                                </h3>
                            </div>
                            <ol
                                v-if="rankedItems(overview.top_tools).length > 0"
                                class="list-group list-group-flush mb-0"
                            >
                                <li
                                    v-for="(item, index) in overview.top_tools"
                                    :key="`${item.name}-${index}`"
                                    class="list-group-item d-flex align-items-center gap-3"
                                >
                                    <span class="text-muted small">{{ index + 1 }}</span>
                                    <span class="text-truncate fw-medium flex-fill">{{ item.name }}</span>
                                    <span class="text-muted small text-nowrap">{{ item.call_count }} calls</span>
                                </li>
                            </ol>
                            <p
                                v-else
                                class="mb-0 card-bg-secondary p-4 text-muted"
                            >
                                No tool activity today.
                            </p>
                        </section>
                    </div>
                </div>
            </section>

            <section
                class="mt-5"
                aria-labelledby="recent-failures-heading"
            >
                <h2
                    id="recent-failures-heading"
                    class="fs-5"
                >
                    Recent failures
                </h2>
                <p class="text-muted">
                    The latest failed workflows across the application.
                </p>
                <div
                    v-if="rankedItems(overview.recent_failures).length > 0"
                    class="card"
                >
                    <div class="list-group list-group-flush">
                        <button
                            v-for="trace in overview.recent_failures"
                            :key="trace.trace_id"
                            type="button"
                            class="list-group-item list-group-item-action d-flex align-items-center gap-3"
                            @click="open(trace.trace_id)"
                        >
                            <span class="min-w-0 flex-fill">
                                <span class="d-flex align-items-center gap-1 fw-medium">
                                    <span class="text-truncate">{{ trace.agent_class ? shortClass(trace.agent_class) : trace.name }}</span>
                                    <Icon name="arrowUpRight" />
                                </span>
                                <span class="small text-muted font-monospace">{{ trace.provider ?? '—' }} / {{ trace.model ?? '—' }}</span>
                                <span class="small text-muted ms-2">{{ formatDuration(trace.duration_ms) }}</span>
                            </span>
                            <time
                                :date-time="trace.started_at"
                                class="small text-muted text-nowrap"
                            >
                                {{ formatRelativeDate(trace.started_at) }}
                            </time>
                        </button>
                    </div>
                </div>
                <p
                    v-else
                    class="text-muted"
                >
                    No failures recorded.
                </p>
            </section>
        </template>
    </div>
</template>

<style scoped>
.overview-metrics dt {
    font-weight: 500;
}
</style>
