<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EmptyState from '../components/EmptyState.vue';
import EntryLink from '../components/EntryLink.vue';
import Icon from '../components/Icon.vue';
import PageHeader from '../components/PageHeader.vue';
import Pagination from '../components/Pagination.vue';
import StatusBadge from '../components/StatusBadge.vue';
import TimeAgoCell from '../components/TimeAgoCell.vue';
import TraceFilters from '../components/TraceFilters.vue';
import { useConversations } from '../composables/useConversations';
import { activeConversationFilterCount, conversationFromParams, conversationToParams, emptyConversationFilters } from '../utils/filters';
import { formatCost, formatTokens, shortClass } from '../utils/format';

const route = useRoute();
const router = useRouter();

const filters = computed(() => conversationFromParams(route.query));

const conversationFields = ['provider', 'model', 'agent_class', 'feature', 'user', 'started_after', 'started_before'];

const { conversations, meta, filterOptions, loading, error, refresh } = useConversations(filters);

function open(conversation) {
    if (!conversation?.conversation_id) {
        return;
    }

    router.push(`/conversations/${conversation.conversation_id}`);
}

function setFilters(next) {
    router.replace({ query: conversationToParams(next) });
}

function resetFilters() {
    router.replace({ query: conversationToParams(emptyConversationFilters()) });
}
</script>

<template>
    <div class="p-2">
        <PageHeader
            :title="'Conversations'"
            :count="meta.total ?? null"
            :subtitle="'Every user chat, grouped by conversation.'"
        />
        <div class="mt-4 d-flex justify-content-end">
            <button
                type="button"
                class="btn btn-muted btn-sm d-inline-flex align-items-center gap-2"
                @click.prevent="refresh()"
            >
                <Icon
                    name="timer"
                    :class="loading ? 'spin' : ''"
                />
                Refresh
            </button>
        </div>
        <div class="mt-3">
            <TraceFilters
                :filters="filters"
                :options="filterOptions"
                :fields="conversationFields"
                search-placeholder="Search conversations, prompts, or responses"
                search-title="Search prompts, responses, or conversation IDs"
                @change="(patch) => setFilters({ ...filters, ...patch })"
                @reset="resetFilters"
            />
        </div>
        <div class="mt-4">
            <p
                v-if="error"
                class="alert alert-danger d-flex align-items-center justify-content-between gap-3"
                role="alert"
            >
                <span>{{ error }}</span>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-danger flex-shrink-0"
                    @click.prevent="refresh()"
                >
                    Try again
                </button>
            </p>
            <div v-else-if="loading && conversations.length === 0">
                <div
                    v-for="n in 5"
                    :key="n"
                    class="placeholder-glow mb-2"
                >
                    <span class="placeholder col-12" />
                </div>
            </div>
            <div
                v-else-if="conversations.length === 0 && activeConversationFilterCount(filters) > 0"
                data-testid="conversations-no-matches"
            >
                <EmptyState title="No matching conversations">
                    <p>
                        Nothing here fits what you're looking for.
                        <button
                            type="button"
                            class="btn btn-link p-0 align-baseline"
                            @click="resetFilters"
                        >
                            Clear the filters
                        </button>
                        to see everything again.
                    </p>
                </EmptyState>
            </div>
            <div
                v-else-if="conversations.length === 0"
                data-testid="conversations-empty"
            >
                <EmptyState title="No conversations yet">
                    <p>Chat with an AI agent. Its conversation will appear here automatically.</p>
                </EmptyState>
            </div>
            <div
                v-else
                class="table-responsive"
            >
                <table
                    class="table"
                    data-testid="conversations-table"
                >
                    <thead>
                        <tr>
                            <th>Conversation</th>
                            <th>Status</th>
                            <th class="text-end">
                                Turns
                            </th>
                            <th class="text-end">
                                Tokens
                            </th>
                            <th class="text-end">
                                Cost
                            </th>
                            <th>Last activity</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="conversation in conversations"
                            :key="conversation.conversation_id"
                            class="trace-row"
                            tabindex="0"
                            @click="open(conversation)"
                            @keydown.enter="open(conversation)"
                        >
                            <td>
                                <div class="min-w-0">
                                    <span class="d-inline-flex align-items-center gap-1 min-w-0 mw-100">
                                        <entry-link
                                            :to="`/conversations/${conversation.conversation_id}`"
                                            :text="shortClass(conversation.agent_class) !== '—' ? shortClass(conversation.agent_class) : conversation.conversation_id"
                                            :title="conversation.conversation_id"
                                        />
                                        <Icon name="arrowUpRight" />
                                    </span>
                                    <div class="small text-muted text-truncate">
                                        <span v-if="conversation.user?.id">{{ conversation.user.id }}</span><span v-if="conversation.user?.id && conversation.turn_count > 0"> · </span><span>{{ conversation.turn_count }} {{ conversation.turn_count === 1 ? 'turn' : 'turns' }}</span>
                                    </div>
                                    <div class="small text-muted text-truncate font-monospace">
                                        {{ conversation.conversation_id }}
                                    </div>
                                </div>
                            </td>
                            <td>
                                <StatusBadge
                                    :status="conversation.status"
                                    compact
                                />
                            </td>
                            <td class="text-end">
                                {{ conversation.turn_count }}
                            </td>
                            <td class="text-end">
                                {{ formatTokens(conversation.total_tokens) }}
                            </td>
                            <td class="text-end">
                                <span class="text-muted">{{ formatCost(conversation.estimated_cost, conversation.currency) }}</span>
                            </td>
                            <TimeAgoCell :value="conversation.last_started_at ?? ''" />
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination
                v-if="!error"
                class="mt-3"
                :meta="meta"
                :per-page="filters.per_page"
                @page="(page) => setFilters({ ...filters, page })"
                @per-page="(perPage) => setFilters({ ...filters, page: 1, per_page: perPage })"
            />
        </div>
    </div>
</template>
