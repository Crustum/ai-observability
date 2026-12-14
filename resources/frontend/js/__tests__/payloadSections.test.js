import { describe, expect, it } from 'vitest';
import { spanSections } from '../utils/payloadSections';

describe('spanSections', () => {
    it('extracts agent prompt and response text', () => {
        expect(spanSections({
            type: 'agent',
            request: { prompt: 'analyze chatv3 implementaiton', attachments_count: 0 },
            response: { text: '## Report\n\nDone.' },
        })).toEqual([
            { kind: 'prompt', title: 'User prompt', text: 'analyze chatv3 implementaiton' },
            { kind: 'text', title: 'Response', text: '## Report\n\nDone.' },
        ]);
    });

    it('extracts model step, finish reason, text, and tool calls', () => {
        const calls = [{ id: 'call-1', name: 'AskUser', arguments: { options: ['a'] } }];

        expect(spanSections({
            type: 'model',
            request: { step: 12 },
            response: { text: 'Pick one.', tool_calls: calls, finish_reason: 'tool_calls' },
        })).toEqual([
            { kind: 'chips', items: [{ label: 'step', value: '12' }, { label: 'finish_reason', value: 'tool_calls' }] },
            { kind: 'text', title: 'Response', text: 'Pick one.' },
            { kind: 'toolcalls', title: 'Tool calls', calls },
        ]);
    });

    it('parses JSON-encoded tool results into values', () => {
        expect(spanSections({
            type: 'tool',
            request: { arguments: { order_id: '1' } },
            response: { result: '{"options":["a"],"question":"Pick?"}' },
        })).toEqual([
            { kind: 'payload', title: 'Arguments', value: { order_id: '1' } },
            { kind: 'payload', title: 'Result', value: { options: ['a'], question: 'Pick?' } },
        ]);
    });

    it('leaves plain tool results untouched and ignores unknown shapes', () => {
        expect(spanSections({
            type: 'tool',
            request: { arguments: {} },
            response: { result: 'Refund declined.' },
        })).toEqual([
            { kind: 'payload', title: 'Arguments', value: {} },
            { kind: 'payload', title: 'Result', value: 'Refund declined.' },
        ]);
        expect(spanSections({ type: 'embedding', request: { input: 'x' }, response: {} })).toEqual([]);
        expect(spanSections(null)).toEqual([]);
        expect(spanSections({ type: 'model', request: null, response: null })).toEqual([]);
    });
});
