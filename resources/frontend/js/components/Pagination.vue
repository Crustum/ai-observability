<script setup>
import Icon from './Icon.vue';

const props = defineProps({
    meta: {
        type: Object,
        default: null,
    },
    perPage: {
        type: Number,
        default: 25,
    },
});

const emit = defineEmits(['page', 'per-page']);

function from() {
    if (!props.meta || props.meta.total === 0) {
        return 0;
    }

    return (props.meta.current_page - 1) * props.meta.per_page + 1;
}

function to() {
    if (!props.meta) {
        return 0;
    }

    return Math.min(props.meta.current_page * props.meta.per_page, props.meta.total);
}
</script>

<template>
    <nav
        v-if="props.meta"
        class="d-flex flex-column flex-sm-row gap-3 pt-3 border-top align-items-sm-center justify-content-sm-between"
        aria-label="Pagination"
    >
        <p class="text-muted mb-0">
            Showing
            <span class="fw-medium text-body">{{ from() }}</span>–<span class="fw-medium text-body">{{ to() }}</span>
            of
            <span class="fw-medium text-body">{{ Number(props.meta.total ?? 0).toLocaleString() }}</span>
        </p>
        <div class="d-flex align-items-center justify-content-between justify-content-sm-end gap-3">
            <label class="d-flex align-items-center gap-2 mb-0 text-muted">
                <span class="d-none d-sm-inline">Rows</span>
                <select
                    aria-label="Rows per page"
                    class="form-select form-select-sm"
                    :value="props.perPage"
                    @change="emit('per-page', Number($event.target.value))"
                >
                    <option
                        v-for="size in [25, 50, 100]"
                        :key="size"
                        :value="size"
                    >
                        {{ size }} / page
                    </option>
                </select>
            </label>
            <span class="text-muted text-nowrap">
                Page
                <span class="fw-medium text-body">{{ props.meta.current_page }}</span>
                of {{ props.meta.last_page }}
            </span>
            <div class="d-flex align-items-center gap-1">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :disabled="props.meta.current_page <= 1"
                    aria-label="Previous page"
                    @click.prevent="emit('page', props.meta.current_page - 1)"
                >
                    <Icon name="chevronLeft" />
                </button>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :disabled="props.meta.current_page >= props.meta.last_page"
                    aria-label="Next page"
                    @click.prevent="emit('page', props.meta.current_page + 1)"
                >
                    <Icon name="chevronRight" />
                </button>
            </div>
        </div>
    </nav>
</template>
