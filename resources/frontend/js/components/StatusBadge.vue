<script setup>
const props = defineProps({
    status: {
        type: String,
        default: null,
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

function badgeClass() {
    switch (props.status) {
        case 'successful':
            return 'badge-success';
        case 'failed':
            return 'badge-danger';
        case 'running':
            return 'badge-warning';
        default:
            return 'badge-secondary';
    }
}
</script>

<template>
    <span
        v-if="props.compact"
        class="status-compact"
        :class="`status-${props.status ?? 'unknown'}`"
    >
        <span class="status-dot" />{{ props.status ?? 'unknown' }}
    </span>
    <span
        v-else
        class="badge"
        :class="badgeClass()"
    >
        {{ props.status ?? 'unknown' }}
    </span>
</template>

<style scoped>
.status-compact {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    font-size: 0.875rem;
    font-weight: 500;
    white-space: nowrap;
}

.status-dot {
    width: 0.375rem;
    height: 0.375rem;
    border-radius: 9999px;
    background: currentColor;
    flex-shrink: 0;
}

.status-successful {
    color: var(--bs-success);
}

.status-failed {
    color: var(--bs-danger);
}

.status-running {
    color: var(--bs-warning);
}

.status-cancelled,
.status-unknown {
    color: var(--bs-secondary-color);
}
</style>
