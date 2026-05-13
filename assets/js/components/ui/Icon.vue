<script setup>
defineProps({
  name: { type: String, required: true },
  size: { type: Number, default: 16 },
})
</script>

<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 0 16 16"
    fill="none"
    stroke="currentColor"
    stroke-width="1.5"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    focusable="false"
  >
    <path v-if="name === 'home'" d="M2.5 7L8 2.5 13.5 7v6a1 1 0 0 1-1 1H10v-4H6v4H3.5a1 1 0 0 1-1-1V7Z" />

    <template v-else-if="name === 'audit'">
      <circle cx="7" cy="7" r="4.5" />
      <path d="M10.5 10.5l3 3" />
    </template>

    <template v-else-if="name === 'compass'">
      <circle cx="8" cy="8" r="6" />
      <path d="M10.5 5.5L9 9l-3.5 1.5L7 7l3.5-1.5Z" />
    </template>

    <path v-else-if="name === 'spark'" d="M8 1.5v3M8 11.5v3M1.5 8h3M11.5 8h3M3.4 3.4l2.1 2.1M10.5 10.5l2.1 2.1M3.4 12.6l2.1-2.1M10.5 5.5l2.1-2.1" />

    <path v-else-if="name === 'tools'" d="M10.5 2.5a3 3 0 0 0-2.6 4.5l-5.4 5.4a1 1 0 1 0 1.4 1.4l5.4-5.4a3 3 0 1 0 1.2-5.9Z" />

    <template v-else-if="name === 'grid'">
      <rect x="2" y="2" width="5" height="5" rx="1" />
      <rect x="9" y="2" width="5" height="5" rx="1" />
      <rect x="2" y="9" width="5" height="5" rx="1" />
      <rect x="9" y="9" width="5" height="5" rx="1" />
    </template>

    <path v-else-if="name === 'plug'" d="M5 2v3M11 2v3M3.5 5h9v3a4.5 4.5 0 0 1-9 0V5ZM8 12.5V14" />

    <template v-else-if="name === 'settings'">
      <circle cx="8" cy="8" r="2" />
      <path d="M8 1.5v1.5M8 13v1.5M14.5 8H13M3 8H1.5M12.6 3.4l-1 1M4.4 11.6l-1 1M12.6 12.6l-1-1M4.4 4.4l-1-1" />
    </template>

    <template v-else-if="name === 'globe'">
      <circle cx="8" cy="8" r="6" />
      <path d="M2 8h12M8 2c2 2 2 10 0 12M8 2c-2 2-2 10 0 12" />
    </template>

    <template v-else-if="name === 'image'">
      <rect x="2" y="3" width="12" height="10" rx="1.5" />
      <circle cx="6" cy="7" r="1" />
      <path d="M2.5 12L6 8.5l3 3 2.5-2 2 2" />
    </template>

    <path v-else-if="name === 'shield'" d="M8 1.5L2.5 3.5v4.5c0 3.5 5.5 6 5.5 6s5.5-2.5 5.5-6V3.5L8 1.5Z" />

    <path v-else-if="name === 'link'" d="M6 10l4-4M7 4.5l1.5-1.5a2.5 2.5 0 0 1 3.5 3.5L10.5 8M5.5 8L4 9.5a2.5 2.5 0 0 0 3.5 3.5L9 11.5" />

    <path v-else-if="name === 'map'" d="M2 4l4-1.5v10L2 14V4ZM6 2.5l4 1.5v10l-4-1.5M10 4l4-1.5v10L10 14" />

    <template v-else-if="name === 'tag'">
      <path d="M2 2h5l7 7-5 5-7-7V2Z" />
      <circle cx="5" cy="5" r="1" />
    </template>

    <path v-else-if="name === 'bolt'" d="M9 1.5L3 9h4l-1 5.5L13 7H9l1-5.5Z" />

    <path v-else-if="name === 'warn'" d="M8 2L1.5 13.5h13L8 2ZM8 6.5v3M8 11.5v.01" />

    <path v-else-if="name === 'code'" d="M5 4L1.5 8 5 12M11 4l3.5 4-3.5 4M9.5 3L6.5 13" />

    <path v-else-if="name === 'refresh'" d="M13 8a5 5 0 1 1-1.5-3.5M13 2v3h-3" />

    <template v-else-if="name === 'log'">
      <rect x="2" y="2" width="12" height="12" rx="1.5" />
      <path d="M5 5.5h6M5 8h6M5 10.5h4" />
    </template>

    <template v-else-if="name === 'clock'">
      <circle cx="8" cy="8" r="6" />
      <path d="M8 5v3l2 1.5" />
    </template>

    <template v-else-if="name === 'search'">
      <circle cx="7" cy="7" r="4.5" />
      <path d="M10.5 10.5l3 3" />
    </template>

    <path v-else-if="name === 'arrow-right'" d="M3.5 8h9M8.5 4l4 4-4 4" />

    <path v-else-if="name === 'arrow-up'" d="M8 12.5v-9M4 7.5l4-4 4 4" />

    <path v-else-if="name === 'arrow-down'" d="M8 3.5v9M4 8.5l4 4 4-4" />

    <path v-else-if="name === 'check'" d="M3 8.5l3 3 7-7" />

    <path v-else-if="name === 'x'" d="M3.5 3.5l9 9M12.5 3.5l-9 9" />

    <path v-else-if="name === 'plus'" d="M8 3v10M3 8h10" />

    <path v-else-if="name === 'play'" d="M4 3l8 5-8 5V3Z" fill="currentColor" stroke="none" />

    <path v-else-if="name === 'chevron-down'" d="M4 6l4 4 4-4" />

    <path v-else-if="name === 'chevron-right'" d="M6 4l4 4-4 4" />

    <path v-else-if="name === 'wand'" d="M2 14L12 4M10 2l.7 2.3L13 5l-2.3.7L10 8l-.7-2.3L7 5l2.3-.7L10 2Z" />

    <template v-else-if="name === 'baton'">
      <circle cx="3.5" cy="12.5" r="1.5" />
      <path d="M5 11L13.5 2.5" />
    </template>

    <template v-else-if="name === 'music'">
      <path d="M5 12V3l8-1v9" />
      <circle cx="3.5" cy="12" r="1.5" />
      <circle cx="11.5" cy="11" r="1.5" />
    </template>

    <path v-else-if="name === 'trash'" d="M3 4h10M5.5 4V2.5h5V4M4 4l.5 9h7L12 4" />

    <template v-else-if="name === 'eye'">
      <path d="M1.5 8s2.5-4.5 6.5-4.5S14.5 8 14.5 8 12 12.5 8 12.5 1.5 8 1.5 8Z" />
      <circle cx="8" cy="8" r="2" />
    </template>

    <path v-else-if="name === 'external'" d="M9 2h5v5M14 2L7 9M11.5 8.5V13H2V3.5h4" />

    <path v-else-if="name === 'filter'" d="M2 3h12L9.5 9V14L6.5 12V9L2 3Z" />

    <circle v-else cx="8" cy="8" r="6" />
  </svg>
</template>
