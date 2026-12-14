<script setup>
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import EmptyState from '../components/EmptyState.vue';
import EntryLink from '../components/EntryLink.vue';
import Icon from '../components/Icon.vue';
import MarkdownView from '../components/MarkdownView.vue';
import StatusBadge from '../components/StatusBadge.vue';
import { useConversation } from '../composables/useConversation';
import { goBack } from '../utils/navigation';
import { formatCost, formatDate, formatDuration, formatRelativeDate, formatTokens, shortClass } from '../utils/format';

const props = defineProps({
    conversationId: {
        type: String,
        required: true,
    },
});

const router = useRouter();

const conversationIdRef = computed(() => props.conversationId);
const { conversation, loading, error, refresh } = useConversation(conversationIdRef);

function back() {
    goBack(router, '/conversations');
}

function userLabel(turn) {
    return turn.prompt ?? null;
}
</script>

<template>
    <div class="p-2">
        <div class="d-flex align-items-center justify-content-between gap-2">
            <button
                type="button"
                class="btn btn-sm btn-muted d-inline-flex align-items-center gap-1"
                @click.prevent="back()"
            >
                <Icon name="chevronLeft" />
                Conversations
            </button>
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

        <p
            v-if="error"
            class="alert alert-danger d-flex align-items-center justify-content-between gap-3 mt-3"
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

        <div v-else-if="loading && !conversation">
            <div
                v-for="n in 3"
                :key="n"
                class="placeholder-glow mb-2 mt-3"
            >
                <span class="placeholder col-12" />
            </div>
        </div>

        <template v-else-if="conversation">
            <div class="mt-3">
                <h1 class="fs-4 mb-1">
                    {{ shortClass(conversation.agent_class) !== '—' ? shortClass(conversation.agent_class) : 'Conversation' }}
                    <span class="text-muted">({{ conversation.turn_count }} {{ conversation.turn_count === 1 ? 'turn' : 'turns' }})</span>
                </h1>
                <p class="text-muted small font-monospace mb-2">
                    {{ conversation.conversation_id }}
                </p>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <StatusBadge :status="conversation.status" />
                    <span
                        v-if="conversation.has_error"
                        class="badge badge-chip"
                    >Has errors</span>
                    <span class="small text-muted">{{ formatTokens(conversation.total_tokens) }} tokens</span>
                    <span class="small text-muted">{{ formatCost(conversation.estimated_cost, conversation.currency) }}</span>
                    <span
                        v-if="conversation.user?.id"
                        class="small text-muted"
                    >{{ conversation.user.id }}</span>
                    <span
                        v-if="conversation.last_started_at"
                        class="small text-muted"
                        :title="formatDate(conversation.last_started_at)"
                    >{{ formatRelativeDate(conversation.last_started_at) }}</span>
                </div>
            </div>

            <div
                v-if="conversation.turns.length === 0"
                class="mt-3"
                data-testid="conversation-empty"
            >
                <EmptyState title="No turns yet">
                    <p>This conversation has no recorded turns.</p>
                </EmptyState>
            </div>

            <ol
                v-else
                class="list-unstyled mb-0 mt-3 d-grid gap-3"
                data-testid="conversation-turns"
            >
                <li
                    v-for="(turn, index) in conversation.turns"
                    :key="turn.trace_id"
                    class="card"
                    :data-testid="`conversation-turn-${index}`"
                >
                    <div class="card-header d-flex flex-wrap align-items-center gap-2">
                        <span class="fw-medium">Turn {{ index + 1 }}</span>
                        <StatusBadge
                            :status="turn.status"
                            compact
                        />
                        <span
                            v-if="turn.model"
                            class="small text-muted"
                        >{{ turn.provider ?? '' }} {{ turn.model }}</span>
                        <span class="small text-muted">{{ formatTokens(turn.total_tokens) }}</span>
                        <span class="small text-muted">{{ formatDuration(turn.duration_ms) }}</span>
                        <span
                            class="small text-muted"
                            :title="formatDate(turn.started_at)"
                        >{{ formatRelativeDate(turn.started_at) }}</span>
                        <span class="ms-auto">
                            <entry-link
                                :to="`/traces/${turn.trace_id}`"
                                text="Open trace"
                            />
                        </span>
                    </div>
                    <div class="card-body d-grid gap-3">
                        <div v-if="userLabel(turn) !== null">
                            <p class="small text-muted mb-1">
                                User
                            </p>
                            <div class="chat-user-message">
                                {{ userLabel(turn) }}
                            </div>
                        </div>
                        <div v-else>
                            <p class="small text-muted mb-1">
                                User
                            </p>
                            <p class="small text-muted fst-italic mb-0">
                                No prompt recorded.
                            </p>
                        </div>
                        <div>
                            <p class="small text-muted mb-1">
                                Assistant
                            </p>
                            <MarkdownView
                                v-if="turn.response_text"
                                :source="turn.response_text"
                            />
                            <p
                                v-else
                                class="small text-muted fst-italic mb-0"
                            >
                                No response recorded.
                            </p>
                        </div>
                    </div>
                </li>
            </ol>
        </template>
    </div>
</template>

<style scoped>
.chat-user-message {
    white-space: pre-wrap;
    overflow-wrap: break-word;
    word-break: break-word;
    border-radius: 0.5rem;
    padding: 0.75rem;
    background: var(--bs-tertiary-bg);
}
</style>
