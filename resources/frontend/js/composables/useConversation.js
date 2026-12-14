import { onBeforeUnmount, ref, watch } from 'vue';
import { getConversation } from '../services/api';

export function useConversation(conversationIdRef, filtersRef = null) {
    const conversation = ref(null);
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

        const conversationId = conversationIdRef.value;

        if (!conversationId) {
            conversation.value = null;
            error.value = null;
            loading.value = false;

            return;
        }

        controller = new AbortController();
        const current = controller;

        conversation.value = null;
        loading.value = true;
        error.value = null;

        getConversation(conversationId, filtersRef?.value ?? {}, current.signal)
            .then((data) => {
                conversation.value = data;
                error.value = null;
            })
            .catch((reason) => {
                if (!current.signal.aborted) {
                    error.value = reason instanceof Error ? reason.message : 'This conversation could not be found.';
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

    watch(
        () => [conversationIdRef.value, filtersRef?.value.search, revision.value],
        fetch,
        { immediate: true },
    );

    return { conversation, loading, error, refresh };
}
