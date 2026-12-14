import api, { apiBaseUrl } from '../utils/api';
import { traceListQuery } from '../utils/filters';

function tracesPath() {
    if (window.AiObservability?.apiBase) {
        return window.AiObservability.apiBase;
    }

    return `${apiBaseUrl()}/traces`;
}

function conversationsPath() {
    if (window.AiObservability?.conversationsApi) {
        return window.AiObservability.conversationsApi;
    }

    return `${apiBaseUrl()}/conversations`;
}

function overviewPath() {
    if (window.AiObservability?.overviewApi) {
        return window.AiObservability.overviewApi;
    }

    return `${apiBaseUrl()}/overview`;
}

function toRelative(path) {
    const base = apiBaseUrl();

    if (path.startsWith(`${base}/`)) {
        return path.slice(base.length);
    }

    return path;
}

function friendlyError(reason) {
    const status = reason?.response?.status;

    if (status === 404) {
        return new Error('This trace could not be found.');
    }

    return new Error('AI Observatory could not load this data.');
}

export function toQuery(filters = {}) {
    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(filters)) {
        if (value !== '' && value !== null && value !== undefined) {
            params.set(key, String(value));
        }
    }

    return params.toString();
}

export function getTraces(filters = {}, includeFilterOptions = false, signal = null) {
    const query = traceListQuery(filters, includeFilterOptions);

    return api.get(`${toRelative(tracesPath())}${query ? `?${query}` : ''}`, { signal })
        .then((response) => response.data)
        .catch((reason) => {
            throw signal?.aborted ? reason : friendlyError(reason);
        });
}

export function getTrace(traceId, signal = null) {
    return api.get(`${toRelative(tracesPath())}/${encodeURIComponent(traceId)}`, { signal })
        .then((response) => response.data?.data ?? response.data)
        .catch((reason) => {
            throw signal?.aborted ? reason : friendlyError(reason);
        });
}

export function getConversations(filters = {}, includeFilterOptions = false, signal = null) {
    const params = { ...filters };

    if (includeFilterOptions) {
        params.include_filter_options = '1';
    } else {
        params.include_filter_options = '0';
    }

    const query = toQuery(params);

    return api.get(`${toRelative(conversationsPath())}${query ? `?${query}` : ''}`, { signal })
        .then((response) => response.data)
        .catch((reason) => {
            throw signal?.aborted ? reason : friendlyError(reason);
        });
}

export function getConversation(conversationId, filters = {}, signal = null) {
    const query = toQuery(filters);

    return api.get(
        `${toRelative(conversationsPath())}/${encodeURIComponent(conversationId)}${query ? `?${query}` : ''}`,
        { signal },
    )
        .then((response) => response.data?.data ?? response.data)
        .catch((reason) => {
            throw signal?.aborted ? reason : friendlyError(reason);
        });
}

export function getOverview(signal = null) {
    return api.get(toRelative(overviewPath()), { signal })
        .then((response) => response.data?.data ?? response.data)
        .catch((reason) => {
            throw signal?.aborted ? reason : friendlyError(reason);
        });
}
