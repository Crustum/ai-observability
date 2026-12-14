<script setup>
import JsonView from './JsonView.vue';
import MarkdownView from './MarkdownView.vue';

defineProps({
    sections: {
        type: Array,
        default: () => [],
    },
});
</script>

<template>
    <div class="d-grid gap-4">
        <template
            v-for="(section, index) in sections"
            :key="`${section.kind}-${index}`"
        >
            <div v-if="section.kind === 'chips'">
                <ul class="d-flex flex-wrap gap-2 list-unstyled mb-0">
                    <li
                        v-for="chip in section.items"
                        :key="chip.label"
                        class="badge badge-chip font-monospace"
                    >
                        <span class="fw-medium">{{ chip.label }}:</span> {{ chip.value }}
                    </li>
                </ul>
            </div>
            <div v-else-if="section.kind === 'prompt' || section.kind === 'text'">
                <p class="small text-muted mb-1">
                    {{ section.title }}
                </p>
                <MarkdownView :source="section.text" />
            </div>
            <div v-else-if="section.kind === 'toolcalls'">
                <p class="small text-muted mb-1">
                    {{ section.title }}
                </p>
                <ol class="list-unstyled mb-0 d-grid gap-3">
                    <li
                        v-for="(call, callIndex) in section.calls"
                        :key="call.id ?? callIndex"
                        class="min-w-0"
                    >
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="fw-medium">{{ call.name ?? 'Tool call' }}</span>
                            <span
                                v-if="call.id"
                                class="small text-muted text-truncate font-monospace"
                            >{{ call.id }}</span>
                        </div>
                        <JsonView
                            v-if="call.arguments !== undefined && call.arguments !== null"
                            :value="call.arguments"
                        />
                    </li>
                </ol>
            </div>
            <div v-else-if="section.kind === 'payload'">
                <JsonView
                    :label="section.title"
                    :value="section.value"
                />
            </div>
        </template>
    </div>
</template>
