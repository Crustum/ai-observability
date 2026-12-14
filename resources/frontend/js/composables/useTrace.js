import { onBeforeUnmount, ref, watch } from 'vue';
import { getTrace } from '../services/api';

export function useTrace(traceIdRef) {
    const trace = ref(null);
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

        const traceId = traceIdRef.value;

        if (!traceId) {
            trace.value = null;
            error.value = null;
            loading.value = false;

            return;
        }

        controller = new AbortController();
        const current = controller;

        trace.value = null;
        loading.value = true;
        error.value = null;

        getTrace(traceId, current.signal)
            .then((data) => {
                trace.value = data;
                error.value = null;
            })
            .catch((reason) => {
                if (!current.signal.aborted) {
                    error.value = reason instanceof Error ? reason.message : 'This trace could not be found.';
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

    watch(() => [traceIdRef.value, revision.value], fetch, { immediate: true });

    return { trace, loading, error, refresh };
}
