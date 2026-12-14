function createMemoryStorage() {
    const store = new Map();

    return {
        get length() {
            return store.size;
        },
        key(index) {
            return [...store.keys()][index] ?? null;
        },
        getItem(key) {
            return store.has(String(key)) ? store.get(String(key)) : null;
        },
        setItem(key, value) {
            store.set(String(key), String(value));
        },
        removeItem(key) {
            store.delete(String(key));
        },
        clear() {
            store.clear();
        },
    };
}

if (typeof window !== 'undefined' && !window.localStorage) {
    Object.defineProperty(window, 'localStorage', {
        value: createMemoryStorage(),
        configurable: true,
        writable: true,
    });
}

if (typeof globalThis !== 'undefined' && !globalThis.localStorage) {
    try {
        Object.defineProperty(globalThis, 'localStorage', {
            value: window.localStorage,
            configurable: true,
            writable: true,
        });
    } catch {
        globalThis.localStorage = window.localStorage;
    }
}
