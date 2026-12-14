import { onBeforeUnmount, ref, watch } from 'vue';
import { getOverview } from '../services/api';

export function useOverview() {
    const overview = ref(null);
    const loading = ref(true);
    const error = ref(null);
    const revision = ref(0);

    function refresh() {
        revision.value += 1;
    }

    let controller = null;

    function fetch() {
        if (controller) {
            controller.abort();
        }

        controller = new AbortController();
        const current = controller;

        loading.value = true;
        error.value = null;

        getOverview(current.signal)
            .then((data) => {
                overview.value = data;
                error.value = null;
            })
            .catch((reason) => {
                if (!current.signal.aborted) {
                    error.value = reason instanceof Error ? reason.message : 'The overview could not be loaded.';
                }
            })
            .finally(() => {
                if (!current.signal.aborted) {
                    loading.value = false;
                }
            });
    }

    onBeforeUnmount(() => {
        if (controller) {
            controller.abort();
        }
    });

    watch(() => revision.value, fetch, { immediate: true });

    return { overview, loading, error, refresh };
}
