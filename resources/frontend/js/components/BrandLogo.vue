<script setup>
const props = defineProps({
    size: {
        type: Number,
        default: 40,
    },
});
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 32 32"
        :width="props.size"
        :height="props.size"
        aria-hidden="true"
    >
        <ellipse
            cx="16"
            cy="8"
            rx="9"
            ry="4"
            fill="none"
            class="stroke-primary"
            stroke-width="3"
        />
        <path
            d="M7 8v16c0 2.2 4 4 9 4s9-1.8 9-4V8"
            fill="none"
            class="stroke-primary"
            stroke-width="3"
            stroke-linecap="round"
        />
        <path
            d="M7 16c0 2.2 4 4 9 4s9-1.8 9-4"
            fill="none"
            class="stroke-primary"
            stroke-width="2"
        />
        <g class="fill-primary">
            <circle
                cx="11"
                cy="13.5"
                r="1.8"
            />
            <circle
                cx="16"
                cy="14.5"
                r="1.8"
            />
            <circle
                cx="21"
                cy="13.5"
                r="1.8"
            />
        </g>
    </svg>
</template>
