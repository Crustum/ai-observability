<script setup>
import DOMPurify from 'dompurify';
import hljs from 'highlight.js/lib/core';
import json from 'highlight.js/lib/languages/json';
import php from 'highlight.js/lib/languages/php';
import sql from 'highlight.js/lib/languages/sql';
import { marked } from 'marked';
import { computed, ref } from 'vue';
import CopyButton from './CopyButton.vue';

if (!hljs.getLanguage('json')) {
    hljs.registerLanguage('json', json);
}

if (!hljs.getLanguage('php')) {
    hljs.registerLanguage('php', php);
}

if (!hljs.getLanguage('sql')) {
    hljs.registerLanguage('sql', sql);
}

marked.use({
    renderer: {
        code(code, infostring) {
            const language = (infostring || '').trim().split(/\s+/)[0] || '';

            if (language && hljs.getLanguage(language)) {
                try {
                    return `<pre><code>${hljs.highlight(code, { language }).value}</code></pre>`;
                } catch {
                    // Fall through to escaped output below.
                }
            }

            return `<pre><code>${escapeHtml(code)}</code></pre>`;
        },
        link(href, title, text) {
            const safeTitle = title ? ` title="${escapeHtml(title)}"` : '';

            return `<a href="${escapeHtml(href)}" target="_blank" rel="noopener noreferrer"${safeTitle}>${text}</a>`;
        },
    },
});

function escapeHtml(source) {
    return String(source)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

const props = defineProps({
    source: {
        type: String,
        required: true,
    },
});

const mode = ref('rendered');

const html = computed(() => DOMPurify.sanitize(marked.parse(props.source)));

function show(modeName) {
    mode.value = modeName;
}
</script>

<template>
    <div class="md-view position-relative">
        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
            <div
                class="info-tabs nav"
                role="tablist"
                aria-label="Payload display mode"
            >
                <div class="nav-item">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="mode === 'rendered'"
                        class="nav-link"
                        :class="{ active: mode === 'rendered' }"
                        @click.prevent="show('rendered')"
                    >
                        Rendered
                    </button>
                </div>
                <div class="nav-item">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="mode === 'source'"
                        class="nav-link"
                        :class="{ active: mode === 'source' }"
                        @click.prevent="show('source')"
                    >
                        Source
                    </button>
                </div>
            </div>
            <CopyButton :value="props.source" />
        </div>
        <div
            v-if="mode === 'rendered'"
            class="md-body"
            v-html="html"
        />
        <pre
            v-else
            class="md-source small mb-0 overflow-auto"
        >{{ props.source }}</pre>
    </div>
</template>

<style scoped>
.md-body {
    font-size: 0.875rem;
    overflow-wrap: break-word;
    word-break: break-word;
    border-radius: 0.5rem;
    padding: 0.75rem;
}

.md-source {
    max-height: 18rem;
    overflow: auto;
    max-width: 100%;
    border-radius: 0.5rem;
    padding: 0.75rem;
    font-size: 0.85em;
    white-space: pre-wrap;
    overflow-wrap: break-word;
    word-break: break-all;
    margin-bottom: 0;
}

.md-body :deep(h1),
.md-body :deep(h2),
.md-body :deep(h3),
.md-body :deep(h4) {
    font-size: 1rem;
    font-weight: 600;
    margin: 0 0 0.5rem;
}

.md-body :deep(p),
.md-body :deep(ul),
.md-body :deep(ol),
.md-body :deep(pre),
.md-body :deep(blockquote),
.md-body :deep(table) {
    margin-bottom: 0.75rem;
}

.md-body :deep(ul),
.md-body :deep(ol) {
    padding-left: 1.25rem;
}

.md-body :deep(blockquote) {
    padding-left: 0.75rem;
}

.md-body :deep(pre) {
    max-height: 18rem;
    overflow: auto;
    max-width: 100%;
    background: #292d3e;
    color: #bfc7d5;
    border: 1px solid #292d3e;
    border-radius: 0.5rem;
    padding: 0.75rem;
    font-size: 0.85em;
    white-space: pre-wrap;
    overflow-wrap: break-word;
    word-break: break-all;
}

.md-body :deep(table) {
    max-width: 100%;
    border-collapse: collapse;
}

.md-body :deep(th),
.md-body :deep(td) {
    padding: 0.375rem 0.75rem;
}

.md-body :deep(code:not(pre code)) {
    border-radius: 0.25rem;
    padding: 0.1rem 0.3rem;
    font-size: 0.85em;
    overflow-wrap: break-word;
}
</style>
