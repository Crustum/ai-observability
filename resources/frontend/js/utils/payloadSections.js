/**
 * Normalize a span's request/response payloads into display sections.
 *
 * Only known shapes produce sections; anything else falls through to the
 * raw payload tabs, which always stay available below. Nothing is
 * transformed in storage — this is display-only.
 *
 * Real shapes (from production data):
 * - agent: request {prompt, attachments_count}, response {text, pending_approvals?}
 * - model: request {step}, response {text, tool_calls: [{id, name, arguments}], finish_reason}
 * - tool: request {arguments}, response {result} (often a JSON-encoded string)
 *
 * @param {object|null} span Selected span with type/request/response.
 * @returns {Array<object>} Display sections (possibly empty).
 */
export function spanSections(span) {
    if (!span || typeof span !== 'object') {
        return [];
    }

    const request = span.request ?? {};
    const response = span.response ?? {};
    const sections = [];

    if (span.type === 'agent') {
        if (typeof request.prompt === 'string' && request.prompt !== '') {
            sections.push({ kind: 'prompt', title: 'User prompt', text: request.prompt });
        }

        if (typeof response.text === 'string' && response.text !== '') {
            sections.push({ kind: 'text', title: 'Response', text: response.text });
        }

        return sections;
    }

    if (span.type === 'model') {
        const chips = [];

        if (request.step !== null && request.step !== undefined) {
            chips.push({ label: 'step', value: String(request.step) });
        }

        if (response.finish_reason !== null && response.finish_reason !== undefined && response.finish_reason !== '') {
            chips.push({ label: 'finish_reason', value: String(response.finish_reason) });
        }

        if (chips.length > 0) {
            sections.push({ kind: 'chips', items: chips });
        }

        if (typeof response.text === 'string' && response.text !== '') {
            sections.push({ kind: 'text', title: 'Response', text: response.text });
        }

        if (Array.isArray(response.tool_calls) && response.tool_calls.length > 0) {
            sections.push({ kind: 'toolcalls', title: 'Tool calls', calls: response.tool_calls });
        }

        return sections;
    }

    if (span.type === 'tool' || span.type === 'mcp') {
        if (request.arguments !== undefined && request.arguments !== null) {
            sections.push({ kind: 'payload', title: 'Arguments', value: request.arguments });
        }

        if (response.result !== undefined && response.result !== null && response.result !== '') {
            sections.push({ kind: 'payload', title: 'Result', value: tryParse(response.result) });
        }

        return sections;
    }

    return sections;
}

/**
 * Parse JSON-encoded strings into values, leave the rest untouched.
 *
 * @param {unknown} value Candidate value.
 * @returns {unknown} Parsed object/array, or the original value.
 */
function tryParse(value) {
    if (typeof value !== 'string') {
        return value;
    }

    try {
        const parsed = JSON.parse(value);

        return parsed !== null && typeof parsed === 'object' ? parsed : value;
    } catch {
        return value;
    }
}
