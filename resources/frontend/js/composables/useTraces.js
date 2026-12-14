import { onMounted, onBeforeUnmount, ref, watch } from 'vue';
import { getTraces } from '../services/api';

const SEARCH_DEBOUNCE_MS = 250;

export function useTraces(filtersRef) {
    const traces = ref([]);
    const meta = ref({ current_page: 1, last_page: 1, per_page: 25, total: 0 });
    const filterOptions = ref({});
    const loading = ref(true);
    const error = ref(null);
    const revision = ref(0);

    function refresh() {
        revision.value += 1;
    }

    let timer = null;
    let controller = null;
    let first = true;
    let optionsLoaded = false;

    function fetch() {
        if (controller) {
            controller.abort();
        }

        controller = new AbortController();
        const current = controller;
        const filters = filtersRef.value;
        const delay = first ? 0 : filters.search ? SEARCH_DEBOUNCE_MS : 0;

        first = false;
        loading.value = true;

        clearTimeout(timer);
        timer = setTimeout(() => {
            const includeOptions = !optionsLoaded;

            getTraces(filters, includeOptions, current.signal)
                .then((page) => {
                    traces.value = page.data ?? [];

                    if (page.meta?.filter_options) {
                        optionsLoaded = true;
                        filterOptions.value = page.meta.filter_options;
                    }

                    meta.value = { ...(page.meta ?? {}), filter_options: filterOptions.value };
                    error.value = null;
                })
                .catch((reason) => {
                    if (!current.signal.aborted) {
                        error.value = reason instanceof Error ? reason.message : 'Could not load traces.';
                    }
                })
                .finally(() => {
                    if (!current.signal.aborted) {
                        loading.value = false;
                    }
                });
        }, delay);
    }

    onMounted(() => {
        fetch();
    });

    onBeforeUnmount(() => {
        clearTimeout(timer);

        if (controller) {
            controller.abort();
        }
    });

    watch(
        () => [
            filtersRef.value.search,
            filtersRef.value.status,
            filtersRef.value.provider,
            filtersRef.value.model,
            filtersRef.value.agent_class,
            filtersRef.value.span_type,
            filtersRef.value.feature,
            filtersRef.value.user,
            filtersRef.value.conversation_id,
            filtersRef.value.has_error,
            filtersRef.value.has_tool_calls,
            filtersRef.value.min_duration,
            filtersRef.value.started_after,
            filtersRef.value.started_before,
            filtersRef.value.page,
            filtersRef.value.per_page,
            revision.value,
        ],
        fetch,
    );

    return { traces, meta, filterOptions, loading, error, refresh };
}
