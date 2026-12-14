<script setup>
import { computed, ref } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
    filters: {
        type: Object,
        required: true,
    },
    options: {
        type: Object,
        default: () => ({}),
    },
    fields: {
        type: Array,
        default: null,
    },
    searchPlaceholder: {
        type: String,
        default: 'Search prompt, response, tool, error, or trace ID',
    },
    searchTitle: {
        type: String,
        default: 'Search prompts, responses, tools, errors, or trace IDs',
    },
});

const emit = defineEmits(['change', 'reset']);

const open = ref(false);

function show(name) {
    return !props.fields || props.fields.includes(name);
}

const labels = {
    status: 'Status',
    provider: 'Provider',
    model: 'Model',
    agent_class: 'Agent',
    span_type: 'Span',
    feature: 'Feature',
    has_error: 'Errors',
    has_tool_calls: 'Tools',
    min_duration: 'Min duration',
    started_after: 'After',
    started_before: 'Before',
    user: 'User',
    conversation_id: 'Conversation',
};

const activeFilters = computed(() => Object.entries(props.filters).filter(
    ([key, value]) => !['page', 'per_page', 'search'].includes(key) && value !== '' && value !== null && value !== undefined,
));

function change(event) {
    emit('change', { [event.target.name]: event.target.value });
}

function optionList(values) {
    return (values ?? []).map((value) => ({ value: String(value), label: String(value) }));
}

const booleanLabels = {
    has_error: { 1: 'Has errors', 0: 'No errors' },
    has_tool_calls: { 1: 'Has tool calls', 0: 'No tool calls' },
};

function displayValue(name, value) {
    const mapping = booleanLabels[name];

    if (mapping && (value === '1' || value === 1 || value === '0' || value === 0)) {
        return mapping[Number(value)];
    }

    return String(value);
}
</script>

<template>
    <section
        class="trace-filter-bar grid gap-3"
        aria-label="Trace search and filters"
    >
        <div class="d-flex flex-column flex-sm-row gap-2">
            <div class="history-filters flex-fill d-flex">
                <div
                    class="form-control-with-icon flex-fill"
                    style="min-width: 14rem;"
                >
                    <div class="icon-wrapper">
                        <Icon name="search" />
                    </div>
                    <input
                        type="search"
                        name="search"
                        class="form-control w-100"
                        :placeholder="props.searchPlaceholder"
                        aria-label="Search"
                        :title="props.searchTitle"
                        :value="props.filters.search"
                        @input="change($event)"
                    >
                </div>
            </div>
            <div class="d-flex flex-shrink-0 gap-2">
                <button
                    type="button"
                    class="btn btn-muted btn-sm d-inline-flex align-items-center gap-2"
                    aria-controls="trace-filters"
                    :aria-expanded="open"
                    @click.prevent="open = !open"
                >
                    <Icon name="arrowUpDown" />
                    Filters
                    <span
                        v-if="activeFilters.length > 0"
                        class="badge badge-warning"
                    >{{ activeFilters.length }}</span>
                </button>
                <button
                    v-if="activeFilters.length > 0 || props.filters.search"
                    type="button"
                    class="btn btn-sm d-inline-flex align-items-center gap-1"
                    @click.prevent="emit('reset')"
                >
                    <Icon name="x" />
                    Clear
                </button>
            </div>
        </div>

        <ul
            v-if="activeFilters.length > 0 && !open"
            class="d-flex flex-wrap gap-2 list-unstyled mt-1 mb-0"
        >
            <li
                v-for="[name, value] in activeFilters"
                :key="name"
                class="badge badge-chip"
            >
                <span class="fw-medium">{{ labels[name] ?? name }}:</span> {{ displayValue(name, value) }}
            </li>
        </ul>

        <div
            v-if="open"
            id="trace-filters"
            class="card"
        >
            <div class="card-body">
                <div class="row g-2">
                    <div
                        v-if="show('status')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <select
                            id="filter-status"
                            name="status"
                            class="form-select"
                            aria-label="Status"
                            title="Filter by trace status"
                            :value="props.filters.status"
                            @change="change($event)"
                        >
                            <option value="">
                                [All Statuses]
                            </option>
                            <option
                                v-for="option in optionList(props.options.statuses)"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="show('provider')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <select
                            id="filter-provider"
                            name="provider"
                            class="form-select"
                            aria-label="Provider"
                            title="Filter by provider"
                            :value="props.filters.provider"
                            @change="change($event)"
                        >
                            <option value="">
                                [All Providers]
                            </option>
                            <option
                                v-for="option in optionList(props.options.providers)"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="show('model')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <select
                            id="filter-model"
                            name="model"
                            class="form-select"
                            aria-label="Model"
                            title="Filter by model"
                            :value="props.filters.model"
                            @change="change($event)"
                        >
                            <option value="">
                                [All Models]
                            </option>
                            <option
                                v-for="option in optionList(props.options.models)"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="show('agent_class')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <select
                            id="filter-agent"
                            name="agent_class"
                            class="form-select"
                            aria-label="Agent"
                            title="Filter by agent class"
                            :value="props.filters.agent_class"
                            @change="change($event)"
                        >
                            <option value="">
                                [All Agents]
                            </option>
                            <option
                                v-for="option in optionList(props.options.agents)"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="show('span_type')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <select
                            id="filter-span-type"
                            name="span_type"
                            class="form-select"
                            aria-label="Span type"
                            title="Filter by span type"
                            :value="props.filters.span_type"
                            @change="change($event)"
                        >
                            <option value="">
                                [All Span Types]
                            </option>
                            <option
                                v-for="option in optionList(props.options.span_types)"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="show('feature')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <select
                            id="filter-feature"
                            name="feature"
                            class="form-select"
                            aria-label="Feature"
                            title="Filter by feature tag"
                            :value="props.filters.feature"
                            @change="change($event)"
                        >
                            <option value="">
                                [All Features]
                            </option>
                            <option
                                v-for="option in optionList(props.options.features)"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="show('has_error')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <select
                            id="filter-has-error"
                            name="has_error"
                            class="form-select"
                            aria-label="Errors"
                            title="Show only traces with (or without) errors"
                            :value="props.filters.has_error"
                            @change="change($event)"
                        >
                            <option value="">
                                [All Errors]
                            </option>
                            <option value="1">
                                Has errors
                            </option>
                            <option value="0">
                                No errors
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="show('has_tool_calls')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <select
                            id="filter-has-tools"
                            name="has_tool_calls"
                            class="form-select"
                            aria-label="Tool calls"
                            title="Show only traces with (or without) tool calls"
                            :value="props.filters.has_tool_calls"
                            @change="change($event)"
                        >
                            <option value="">
                                [All Tool Calls]
                            </option>
                            <option value="1">
                                Has tool calls
                            </option>
                            <option value="0">
                                No tool calls
                            </option>
                        </select>
                    </div>
                    <div
                        v-if="show('min_duration')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <input
                            id="filter-min-duration"
                            type="number"
                            min="0"
                            name="min_duration"
                            class="form-control"
                            aria-label="Minimum duration"
                            title="Show only traces slower than this many milliseconds"
                            placeholder="Duration in ms…"
                            :value="props.filters.min_duration"
                            @input="change($event)"
                        >
                    </div>
                    <div
                        v-if="show('started_after')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <input
                            id="filter-after"
                            type="date"
                            name="started_after"
                            class="form-control"
                            aria-label="Started after"
                            title="Show only traces started on or after this date"
                            :value="props.filters.started_after"
                            @input="change($event)"
                        >
                    </div>
                    <div
                        v-if="show('started_before')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <input
                            id="filter-before"
                            type="date"
                            name="started_before"
                            class="form-control"
                            aria-label="Started before"
                            title="Show only traces started on or before this date"
                            :value="props.filters.started_before"
                            @input="change($event)"
                        >
                    </div>
                    <div
                        v-if="show('user')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <input
                            id="filter-user"
                            name="user"
                            class="form-control"
                            aria-label="User ID"
                            title="Filter by user ID"
                            placeholder="User ID…"
                            :value="props.filters.user"
                            @input="change($event)"
                        >
                    </div>
                    <div
                        v-if="show('conversation_id')"
                        class="col-12 col-md-6 col-xl-3"
                    >
                        <input
                            id="filter-conversation"
                            name="conversation_id"
                            class="form-control font-monospace"
                            aria-label="Conversation ID"
                            title="Filter by conversation ID"
                            placeholder="Conversation ID…"
                            :value="props.filters.conversation_id"
                            @input="change($event)"
                        >
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
