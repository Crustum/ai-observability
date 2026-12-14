import { describe, expect, it } from 'vitest';
import {
    activeConversationFilterCount,
    activeFilterCount,
    conversationFromParams,
    conversationToParams,
    emptyConversationFilters,
    emptyFilters,
    fromParams,
    toParams,
} from '../utils/filters';

describe('filters', () => {
    it('starts empty', () => {
        expect(activeFilterCount(emptyFilters())).toBe(0);
    });

    it('counts set filters', () => {
        expect(activeFilterCount({ ...emptyFilters(), search: 'refund', status: 'failed' })).toBe(2);
        expect(activeFilterCount({ ...emptyFilters(), provider: 'openai', model: 'gpt-4o' })).toBe(2);
    });

    it('ignores pagination in the count', () => {
        expect(activeFilterCount({ ...emptyFilters(), page: 3, per_page: 50 })).toBe(0);
    });

    it('round-trips through the URL', () => {
        const filters = {
            ...emptyFilters(),
            search: 'refund',
            status: 'failed',
            provider: 'openai',
            model: 'gpt-4o',
            min_duration: '1000',
            page: 2,
            per_page: 50,
        };
        const restored = fromParams(toParams(filters));

        expect(restored.search).toBe('refund');
        expect(restored.status).toBe('failed');
        expect(restored.provider).toBe('openai');
        expect(restored.model).toBe('gpt-4o');
        expect(restored.min_duration).toBe('1000');
        expect(restored.page).toBe(2);
        expect(restored.per_page).toBe(50);
    });

    it('omits defaults from the URL', () => {
        expect(toParams(emptyFilters())).toEqual({});
    });

    it('applies report view presets', () => {
        expect(fromParams({}, 'failures').status).toBe('failed');
        expect(fromParams({}, 'tools').has_tool_calls).toBe('1');
        expect(fromParams({}, 'slow').min_duration).toBe('1000');
    });

    it('passes conversation ids through trace filters', () => {
        expect(fromParams({ conversation_id: 'conv-1' }).conversation_id).toBe('conv-1');
    });

    it('starts conversation filters empty', () => {
        expect(activeConversationFilterCount(emptyConversationFilters())).toBe(0);
    });

    it('round-trips conversation filters through the URL', () => {
        const filters = {
            ...emptyConversationFilters(),
            search: 'password',
            agent_class: 'ChatAgent',
            page: 2,
            per_page: 50,
        };
        const restored = conversationFromParams(conversationToParams(filters));

        expect(restored.search).toBe('password');
        expect(restored.agent_class).toBe('ChatAgent');
        expect(restored.page).toBe(2);
        expect(restored.per_page).toBe(50);
    });

    it('omits conversation defaults from the URL', () => {
        expect(conversationToParams(emptyConversationFilters())).toEqual({});
    });
});
