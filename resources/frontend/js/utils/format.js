function dateFrom(value) {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

export function formatDate(value) {
    const date = dateFrom(value);

    if (!date) {
        return '—';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'medium',
    }).format(date);
}

export function formatRelativeDate(value) {
    const date = dateFrom(value);

    if (!date) {
        return '—';
    }

    const seconds = Math.round((date.getTime() - Date.now()) / 1000);
    const formatter = new Intl.RelativeTimeFormat(undefined, {
        numeric: 'auto',
    });
    const units = [
        ['year', 31_536_000],
        ['month', 2_592_000],
        ['day', 86_400],
        ['hour', 3_600],
        ['minute', 60],
    ];

    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) {
            return formatter.format(Math.round(seconds / size), unit);
        }
    }

    return formatter.format(seconds, 'second');
}

export function formatDuration(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    const duration = Number(value);

    if (!Number.isFinite(duration)) {
        return '—';
    }

    if (duration < 1_000) {
        return `${Math.round(duration)} ms`;
    }

    if (duration < 60_000) {
        return `${(duration / 1_000).toFixed(duration < 10_000 ? 2 : 1)} s`;
    }

    return `${(duration / 60_000).toFixed(1)} min`;
}

export function formatTokens(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    const tokens = Number(value);

    if (!Number.isFinite(tokens)) {
        return '—';
    }

    return new Intl.NumberFormat(undefined, {
        notation: tokens >= 10_000 ? 'compact' : 'standard',
        maximumFractionDigits: 1,
    }).format(tokens);
}

export function formatCost(value, currency) {
    if (value === null || value === undefined || !currency) {
        return '—';
    }

    const cost = Number(value);

    if (!Number.isFinite(cost)) {
        return '—';
    }

    try {
        return new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency,
            maximumFractionDigits: 6,
        }).format(cost);
    } catch {
        return '—';
    }
}

export function shortClass(value) {
    if (!value) {
        return '—';
    }

    return value.split('\\').at(-1);
}

export function truncate(value, length = 70) {
    if (!value) {
        return '';
    }

    const text = String(value);

    if (text.length <= length) {
        return text;
    }

    return text.slice(0, Math.max(0, length - 3)).replace(/,? +$/, '') + '...';
}

/**
 * Detect markdown-looking plain text.
 *
 * Conservative on purpose: fenced code blocks always count, every other
 * marker requires multiline text so single-line code comments (`# foo`)
 * and dates never trigger the rendered view. Anything ambiguous falls
 * back to plain source rendering with a manual toggle.
 *
 * @param {unknown} value Candidate value.
 * @returns {boolean} True when the value reads like markdown.
 */
export function isMarkdown(value) {
    if (typeof value !== 'string') {
        return false;
    }

    const text = value.trim();

    if (text.length < 8) {
        return false;
    }

    if (text.includes('```')) {
        return true;
    }

    if (!text.includes('\n')) {
        return false;
    }

    return /^#{1,6}\s+\S/m.test(text)
        || /^(\*|-|\d+[.)])\s+\S/m.test(text)
        || /\[[^\]]+\]\([^)]+\)/.test(text)
        || /^>\s+\S/m.test(text);
}

export function flattenSpans(spans, depth = 0) {
    return spans.flatMap((span) => [
        { ...span, depth },
        ...flattenSpans(span.children ?? [], depth + 1),
    ]);
}
