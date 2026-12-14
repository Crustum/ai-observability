<script setup>
import { useRoute, RouterLink } from 'vue-router';
import BrandLogo from './BrandLogo.vue';
import Icon from './Icon.vue';
import SchemeToggler from './SchemeToggler.vue';

const props = defineProps({
    collapsed: {
        type: Boolean,
        default: false,
    },
    version: {
        type: String,
        default: '',
    },
    recordingMode: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['toggle']);

const route = useRoute();

const groups = [
    {
        label: 'Observe',
        items: [
            { id: 'overview', label: 'Overview', icon: 'chart', to: '/overview' },
            { id: 'conversations', label: 'Conversations', icon: 'chat', to: '/conversations' },
            { id: 'traces', label: 'Traces', icon: 'database', to: '/traces' },
        ],
    },
    {
        label: 'Reports',
        items: [
            { id: 'failures', label: 'Failures', icon: 'alert', to: '/traces?view=failures' },
            { id: 'tools', label: 'Tool calls', icon: 'wrench', to: '/traces?view=tools' },
            { id: 'slow', label: 'Slow traces', icon: 'clock', to: '/traces?view=slow' },
        ],
    },
];

function isActive(item) {
    if (item.id === 'overview') {
        return route.path === '/overview' || route.path === '/';
    }

    if (item.id === 'conversations') {
        return route.path === '/conversations' || route.path.startsWith('/conversations/');
    }

    if (route.path !== '/traces' && !route.path.startsWith('/traces/')) {
        return false;
    }

    if (item.id === 'traces') {
        return route.query.view === undefined || route.query.view === null || route.query.view === '';
    }

    return route.query.view === item.id;
}

function statusLine() {
    return props.recordingMode || '';
}
</script>

<template>
    <aside
        class="sidebar ai-observability-sidebar d-flex flex-column flex-shrink-0 border-end"
        :class="props.collapsed ? 'is-collapsed' : ''"
        data-testid="sidebar"
    >
        <div class="d-flex align-items-center justify-content-between px-3 sidebar-top">
            <RouterLink
                v-if="!props.collapsed"
                to="/overview"
                class="d-flex align-items-center gap-2 fs-5 fw-semibold text-decoration-none sidebar-brand"
            >
                <BrandLogo :size="22" />AI Observatory
            </RouterLink>
            <button
                class="ai-observability-icon-btn flex-shrink-0"
                :title="props.collapsed ? 'Expand' : 'Collapse'"
                :aria-label="props.collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                @click.prevent="emit('toggle')"
            >
                <Icon name="panel" />
            </button>
        </div>

        <nav class="workspace-nav px-3 py-2 flex-fill">
            <div
                v-for="group in groups"
                :key="group.label"
                class="mb-4"
            >
                <p
                    v-if="!props.collapsed"
                    class="workspace-title px-2 small text-uppercase fw-medium text-muted"
                >
                    {{ group.label }}
                </p>
                <ul class="nav flex-column">
                    <li
                        v-for="item in group.items"
                        :key="item.id"
                        class="nav-item"
                    >
                        <RouterLink
                            :to="item.to"
                            class="nav-link d-flex align-items-center"
                            :class="{ active: isActive(item) }"
                            :aria-current="isActive(item) ? 'page' : undefined"
                        >
                            <Icon :name="item.icon" />
                            <span v-if="!props.collapsed">{{ item.label }}</span>
                        </RouterLink>
                    </li>
                </ul>
            </div>
        </nav>

        <nav
            class="workspace-nav border-top px-3 py-2 flex-shrink-0"
            aria-label="Appearance"
        >
            <ul class="nav flex-column mb-0">
                <li class="nav-item">
                    <SchemeToggler :collapsed="props.collapsed" />
                </li>
            </ul>
        </nav>

        <div class="recording-footer d-flex align-items-center gap-2 px-3 py-3 flex-shrink-0 border-top">
            <span class="recording-dot flex-shrink-0" />
            <div
                v-if="!props.collapsed"
                class="min-w-0"
            >
                <div class="small fw-medium">
                    Recording enabled
                </div>
                <div
                    v-if="statusLine()"
                    class="small text-muted text-truncate"
                >
                    {{ statusLine() }}
                </div>
            </div>
        </div>

        <div class="d-flex align-items-center justify-content-between border-top px-3 py-3 flex-shrink-0">
            <span
                v-if="!props.collapsed"
                class="small text-muted"
                data-testid="sidebar-footer"
            >v{{ props.version }}</span>
        </div>
    </aside>
</template>

<style scoped>
.sidebar-top {
    min-height: 3.5rem;
}

.sidebar-brand {
    color: inherit;
}

.ai-observability-sidebar.is-collapsed .sidebar-top {
    justify-content: center;
    padding-left: 0.5rem;
    padding-right: 0.5rem;
}

.ai-observability-sidebar.is-collapsed .nav-link {
    justify-content: center;
}

.ai-observability-sidebar.is-collapsed .recording-footer {
    justify-content: center;
    padding-left: 0.5rem;
    padding-right: 0.5rem;
}

.recording-dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 9999px;
    background: var(--bs-success);
}
</style>
