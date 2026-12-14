<script setup>
import { onMounted, onBeforeUnmount, provide, reactive, ref, computed } from 'vue';
import Alert from './components/Alert.vue';
import Sidebar from './components/Sidebar.vue';
import { ALERT_KEY } from './composables/useAlert';

const COLLAPSED_KEY = 'ai-observability-sidebar-collapsed';

function readStoredCollapsed() {
    try {
        if (typeof window === 'undefined' || !window.localStorage) {
            return false;
        }

        return window.localStorage.getItem(COLLAPSED_KEY) === '1';
    } catch {
        return false;
    }
}

function storeCollapsed(value) {
    try {
        if (typeof window === 'undefined' || !window.localStorage) {
            return;
        }

        window.localStorage.setItem(COLLAPSED_KEY, value ? '1' : '0');
    } catch {
        // Storage unavailable (private mode, jsdom) — sidebar state stays in memory.
    }
}

const collapsed = ref(readStoredCollapsed());
const narrowMedia = window.matchMedia('(max-width: 860px)');
const narrow = ref(narrowMedia.matches);

// Zoomed or narrow viewports automatically ride the icon rail so the content
// never squeezes into a page-level horizontal scrollbar. The stored
// preference still applies on wide screens.
const effectiveCollapsed = computed(() => collapsed.value || narrow.value);

const alert = reactive({
    type: null,
    autoClose: 0,
    message: '',
    confirmationProceed: null,
    confirmationCancel: null,
});

provide(ALERT_KEY, alert);

const version = ref(window.AiObservability?.version ?? 'dev');
const recordingMode = ref(window.AiObservability?.recordingMode ?? '');

function onNarrowChange(event) {
    narrow.value = event.matches;
}

function toggleSidebar() {
    collapsed.value = !collapsed.value;
    storeCollapsed(collapsed.value);
}

function clearAlert() {
    alert.type = null;
    alert.autoClose = false;
    alert.message = '';
    alert.confirmationProceed = null;
    alert.confirmationCancel = null;
}

onMounted(() => {
    narrowMedia.addEventListener('change', onNarrowChange);
});

onBeforeUnmount(() => {
    narrowMedia.removeEventListener('change', onNarrowChange);
});

defineExpose({ alert, collapsed });
</script>

<template>
    <div class="ai-observability-shell d-flex overflow-hidden w-100">
        <Alert
            v-if="alert.type"
            :message="alert.message"
            :type="alert.type"
            :auto-close="alert.autoClose"
            :confirmation-proceed="alert.confirmationProceed"
            :confirmation-cancel="alert.confirmationCancel"
            @closed="clearAlert"
        />

        <Sidebar
            :collapsed="effectiveCollapsed"
            :version="version"
            :recording-mode="recordingMode"
            @toggle="toggleSidebar"
        />

        <main class="ai-observability-main flex-fill d-flex flex-column overflow-hidden">
            <div
                class="flex-fill d-flex flex-column p-4 overflow-y-auto"
                style="min-height: 0;"
            >
                <RouterView />
            </div>
        </main>
    </div>
</template>

<style scoped>
.ai-observability-shell {
    min-height: 100vh;
}

.ai-observability-main {
    min-width: 0;
}
</style>
