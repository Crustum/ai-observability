import { describe, expect, it } from 'vitest';
import { toQuery } from '../services/api';

describe('toQuery', () => {
    it('omits empty filters', () => {
        expect(toQuery({})).toBe('');
    });

    it('encodes search, status, page and per-page', () => {
        expect(toQuery({ search: 'refund', status: 'failed', page: 2, per_page: 50 })).toBe(
            'search=refund&status=failed&page=2&per_page=50',
        );
    });

    it('omits defaults', () => {
        expect(toQuery({ search: '', page: 1, per_page: 25 })).toBe('page=1&per_page=25');
    });
});
