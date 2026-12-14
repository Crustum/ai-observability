<script setup>
import { formatRelativeDate } from '../utils/format';

defineProps({
    value: { type: [String, Number], required: true },
});
</script>

<template>
    <td
        class="table-fit text-muted"
        :data-timeago="value"
        :title="value"
    >
        {{ formatRelativeDate(value) }}
    </td>
</template>
