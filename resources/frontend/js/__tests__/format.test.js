import { describe, expect, it } from 'vitest';
import { isMarkdown } from '../utils/format';

describe('isMarkdown', () => {
    it('detects fenced code blocks', () => {
        expect(isMarkdown('result:\n```json\n{"a": 1}\n```')).toBe(true);
    });

    it('detects headings, lists, links, and quotes in multiline text', () => {
        expect(isMarkdown('# Summary\n\nDone.')).toBe(true);
        expect(isMarkdown('Points:\n- first\n- second')).toBe(true);
        expect(isMarkdown('Steps:\n1. first\n2. second')).toBe(true);
        expect(isMarkdown('See [docs](https://example.com)\nfor details.')).toBe(true);
        expect(isMarkdown('Note:\n> quoted line')).toBe(true);
    });

    it('leaves plain text, code, and single lines alone', () => {
        expect(isMarkdown('Ticket summarized.')).toBe(false);
        expect(isMarkdown('# just a comment')).toBe(false);
        expect(isMarkdown('2024-01-01')).toBe(false);
        expect(isMarkdown('at foo (bar.js:1:2)\nat baz (bar.js:3:4)')).toBe(false);
        expect(isMarkdown('')).toBe(false);
        expect(isMarkdown(null)).toBe(false);
        expect(isMarkdown({ content: '# Hi' })).toBe(false);
    });
});
