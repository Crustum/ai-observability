export function canGoBack(router) {
    try {
        const state = router?.options?.history?.state;

        if (state && typeof state === 'object' && 'back' in state) {
            return state.back !== null && state.back !== undefined;
        }
    } catch {
        // History state unreadable — fall through to the length check.
    }

    return typeof window !== 'undefined' && window.history.length > 1;
}

export function goBack(router, fallback) {
    if (canGoBack(router)) {
        router.back();
    } else {
        router.push(fallback);
    }
}
