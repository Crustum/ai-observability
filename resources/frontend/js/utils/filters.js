export const FILTER_KEYS = [
    'search',
    'status',
    'provider',
    'model',
    'agent_class',
    'span_type',
    'feature',
    'user',
    'conversation_id',
    'has_error',
    'has_tool_calls',
    'min_duration',
    'started_after',
    'started_before',
    'page',
    'per_page',
];

export const CONVERSATION_FILTER_KEYS = [
    'search',
    'provider',
    'model',
    'agent_class',
    'feature',
    'user',
    'started_after',
    'started_before',
    'page',
    'per_page',
];

export const REPORT_VIEWS = {
    failures: { status: 'failed' },
    tools: { has_tool_calls: '1' },
    slow: { min_duration: '1000' },
};

export function emptyFilters() {
    return {
        search: '',
        status: '',
        provider: '',
        model: '',
        agent_class: '',
        span_type: '',
        feature: '',
        user: '',
        conversation_id: '',
        has_error: '',
        has_tool_calls: '',
        min_duration: '',
        started_after: '',
        started_before: '',
        page: 1,
        per_page: 25,
    };
}

export function emptyConversationFilters() {
    return {
        search: '',
        provider: '',
        model: '',
        agent_class: '',
        feature: '',
        user: '',
        started_after: '',
        started_before: '',
        page: 1,
        per_page: 25,
    };
}

export function activeFilterCount(filters) {
    return FILTER_KEYS.filter(
        (key) => key !== 'page' && key !== 'per_page' && filters[key] !== '' && filters[key] !== null && filters[key] !== undefined,
    ).length;
}

function pickOne(query, key, fallback = '') {
    if (query && typeof query.get === 'function') {
        return query.get(key) ?? fallback;
    }

    const value = query?.[key];

    if (Array.isArray(value)) {
        return value.length > 0 ? String(value[value.length - 1]) : fallback;
    }

    if (value === null || value === undefined) {
        return fallback;
    }

    return String(value);
}

export function fromParams(query, view = null) {
    const filters = {
        ...emptyFilters(),
        ...(REPORT_VIEWS[view] ?? {}),
    };

    for (const key of FILTER_KEYS) {
        if (query && typeof query.has === 'function' && !query.has(key)) {
            continue;
        }

        if (query && typeof query.has !== 'function' && !(key in query)) {
            continue;
        }

        const value = pickOne(query, key, '');

        if (key === 'page' || key === 'per_page') {
            const parsed = Number.parseInt(value, 10);

            if (Number.isInteger(parsed) && parsed > 0) {
                filters[key] = parsed;
            }
        } else {
            filters[key] = value ?? '';
        }
    }

    return filters;
}

export function toParams(filters) {
    const params = new URLSearchParams();
    const empty = emptyFilters();

    for (const [key, value] of Object.entries(filters)) {
        if (value !== empty[key] && value !== '' && value !== null && value !== undefined) {
            params.set(key, String(value));
        }
    }

    return Object.fromEntries(params);
}

export function conversationFromParams(query) {
    const filters = emptyConversationFilters();

    for (const key of CONVERSATION_FILTER_KEYS) {
        if (query && typeof query.has === 'function' && !query.has(key)) {
            continue;
        }

        if (query && typeof query.has !== 'function' && !(key in query)) {
            continue;
        }

        const value = pickOne(query, key, '');

        if (key === 'page' || key === 'per_page') {
            const parsed = Number.parseInt(value, 10);

            if (Number.isInteger(parsed) && parsed > 0) {
                filters[key] = parsed;
            }
        } else {
            filters[key] = value ?? '';
        }
    }

    return filters;
}

export function conversationToParams(filters) {
    const params = new URLSearchParams();
    const empty = emptyConversationFilters();

    for (const [key, value] of Object.entries(filters)) {
        if (value !== empty[key] && value !== '' && value !== null && value !== undefined) {
            params.set(key, String(value));
        }
    }

    return Object.fromEntries(params);
}

export function activeConversationFilterCount(filters) {
    return CONVERSATION_FILTER_KEYS.filter(
        (key) => key !== 'page' && key !== 'per_page' && filters[key] !== '' && filters[key] !== null && filters[key] !== undefined,
    ).length;
}

export function traceListQuery(filters, includeFilterOptions) {
    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(filters)) {
        if (value !== '' && value !== null && value !== undefined) {
            params.set(key, String(value));
        }
    }

    params.set('include_filter_options', includeFilterOptions ? '1' : '0');

    return params.toString();
}
