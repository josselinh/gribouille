<script setup lang="ts">
/**
 * Small line icon shown before the label of a button or a menu item (`size-4` by default, in the text colour).
 * Decorative only: the label stays the accessible name, so the icon is hidden from screen readers.
 */
export type IconName =
    | 'add-to-collection'
    | 'arrow-down'
    | 'arrow-up'
    | 'bell'
    | 'brush'
    | 'calendar'
    | 'check'
    | 'chevron-down'
    | 'clock'
    | 'close'
    | 'contribute'
    | 'copy'
    | 'delete'
    | 'duplicate'
    | 'export'
    | 'favorites'
    | 'filters'
    | 'flower'
    | 'games'
    | 'globe'
    | 'group-collections'
    | 'info'
    | 'leaf'
    | 'invite'
    | 'leave'
    | 'link'
    | 'manage'
    | 'menu'
    | 'monitor'
    | 'palette'
    | 'minus'
    | 'moon'
    | 'plus'
    | 'profile'
    | 'regenerate'
    | 'search'
    | 'security'
    | 'shared'
    | 'shuffle'
    | 'tree'
    | 'square'
    | 'sun'
    | 'thumbs-down'
    | 'thumbs-up'
    | 'umbrella'
    | 'word-groups';

defineProps<{
    name: IconName;
}>();
</script>

<template>
    <svg
        aria-hidden="true"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        class="size-4 shrink-0"
    >
        <template v-if="name === 'plus'">
            <path d="M12 5v14M5 12h14" />
        </template>
        <template v-else-if="name === 'chevron-down'">
            <path d="m6 9 6 6 6-6" />
        </template>
        <template v-else-if="name === 'minus'">
            <path d="M5 12h14" />
        </template>
        <template v-else-if="name === 'search'">
            <circle cx="11" cy="11" r="7" />
            <path d="m20 20-4-4" />
        </template>
        <template v-else-if="name === 'copy'">
            <rect x="9" y="9" width="11" height="11" rx="2" />
            <path d="M5 15H4.5A1.5 1.5 0 0 1 3 13.5v-9A1.5 1.5 0 0 1 4.5 3h9A1.5 1.5 0 0 1 15 4.5V5" />
        </template>
        <template v-else-if="name === 'check'">
            <path d="m5 12.5 4.5 4.5L19 7" />
        </template>
        <template v-else-if="name === 'export'">
            <path d="M12 4v11M7 10l5 5 5-5M5 20h14" />
        </template>
        <template v-else-if="name === 'duplicate'">
            <rect x="8" y="8" width="13" height="13" rx="2" />
            <path d="M4 16a1 1 0 0 1-1-1V5a2 2 0 0 1 2-2h10a1 1 0 0 1 1 1M14.5 11.5v6M11.5 14.5h6" />
        </template>
        <template v-else-if="name === 'add-to-collection'">
            <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z" />
            <path d="M12 10v6M9 13h6" />
        </template>
        <template v-else-if="name === 'menu'">
            <path d="M4 7h16M4 12h16M4 17h16" />
        </template>
        <template v-else-if="name === 'close'">
            <path d="M6 6l12 12M18 6 6 18" />
        </template>
        <template v-else-if="name === 'clock'">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 2" />
        </template>
        <template v-else-if="name === 'info'">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 11v5M12 8h.01" />
        </template>
        <template v-else-if="name === 'invite'">
            <circle cx="9" cy="8" r="4" />
            <path d="M2 20a7 7 0 0 1 14 0M19 8v6M16 11h6" />
        </template>
        <template v-else-if="name === 'delete'">
            <path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3" />
        </template>
        <template v-else-if="name === 'manage'">
            <path d="M4 20h4L19 9a2.83 2.83 0 0 0-4-4L4 16Z" />
            <path d="m13.5 6.5 4 4" />
        </template>
        <template v-else-if="name === 'contribute'">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 8v8M8 12h8" />
        </template>
        <template v-else-if="name === 'leave'">
            <path d="M9 20H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h3M16 16l4-4-4-4M20 12H10" />
        </template>
        <template v-else-if="name === 'shuffle'">
            <path d="M3 7h4l10 10h4M3 17h4l3-3M14 10l3-3h4M18 4l3 3-3 3M18 14l3 3-3 3" />
        </template>
        <template v-else-if="name === 'regenerate'">
            <path d="M20 11a8 8 0 0 0-14.9-3.5M4 4v4h4M4 13a8 8 0 0 0 14.9 3.5M20 20v-4h-4" />
        </template>
        <template v-else-if="name === 'profile'">
            <circle cx="12" cy="8" r="4" />
            <path d="M4 20a8 8 0 0 1 16 0" />
        </template>
        <template v-else-if="name === 'security'">
            <rect x="5" y="11" width="14" height="10" rx="2" />
            <path d="M8 11V7a4 4 0 0 1 8 0v4" />
        </template>
        <template v-else-if="name === 'arrow-up'">
            <path d="M12 19V5M6 11l6-6 6 6" />
        </template>
        <template v-else-if="name === 'arrow-down'">
            <path d="M12 5v14M6 13l6 6 6-6" />
        </template>
        <template v-else-if="name === 'bell'">
            <path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9M10.3 20a1.94 1.94 0 0 0 3.4 0" />
        </template>
        <template v-else-if="name === 'word-groups'">
            <path d="M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01" />
        </template>
        <template v-else-if="name === 'group-collections'">
            <rect x="3" y="10" width="18" height="11" rx="2" />
            <path d="M5 6.5h14M7.5 3h9" />
        </template>
        <template v-else-if="name === 'favorites'">
            <path d="m12 3.5 2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9Z" />
        </template>
        <template v-else-if="name === 'filters'">
            <path d="M4 7h9M17 7h3M4 17h3M11 17h9" />
            <circle cx="15" cy="7" r="2" />
            <circle cx="9" cy="17" r="2" />
        </template>
        <template v-else-if="name === 'calendar'">
            <rect x="3" y="5" width="18" height="16" rx="2" />
            <path d="M3 10h18M8 3v4M16 3v4" />
        </template>
        <template v-else-if="name === 'games'">
            <rect x="3" y="3" width="18" height="18" rx="3" />
            <path d="M8 8h.01M16 8h.01M12 12h.01M8 16h.01M16 16h.01" />
        </template>
        <template v-else-if="name === 'link'">
            <path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1" />
        </template>
        <template v-else-if="name === 'shared'">
            <circle cx="9" cy="8" r="3.5" />
            <path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18.5 14.5a6.5 6.5 0 0 1 3 5.5" />
        </template>
        <template v-else-if="name === 'sun'">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
        </template>
        <template v-else-if="name === 'moon'">
            <path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5Z" />
        </template>
        <template v-else-if="name === 'brush'">
            <path d="m11 10 3 3M6.5 21A3.5 3.5 0 1 0 3 17.5a2.62 2.62 0 0 1-.708 1.792A1 1 0 0 0 3 21zM9.969 17.031 21.378 5.624a1 1 0 0 0-3.002-3.002L6.967 14.031" />
        </template>
        <template v-else-if="name === 'globe'">
            <circle cx="12" cy="12" r="10" />
            <path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20M2 12h20" />
        </template>
        <template v-else-if="name === 'palette'">
            <path d="M12 3a9 9 0 0 0 0 18c1.1 0 1.8-.9 1.8-1.9 0-.5-.2-.9-.5-1.3-.3-.3-.5-.8-.5-1.3 0-1 .8-1.8 1.8-1.8H17a4 4 0 0 0 4-4c0-4.3-4-7.7-9-7.7Z" />
            <path d="M7.5 11.5h.01M10 7.5h.01M14.5 7.5h.01M17 11h.01" />
        </template>
        <template v-else-if="name === 'square'">
            <rect x="4" y="4" width="16" height="16" rx="1" />
        </template>
        <template v-else-if="name === 'tree'">
            <path d="M12 3 7 9.5h2.5L5.5 15h4L6 20h12l-3.5-5h4l-4-5.5H17Z" />
            <path d="M12 20v2" />
        </template>
        <template v-else-if="name === 'flower'">
            <circle cx="12" cy="9" r="2.5" />
            <path d="M12 6.5c0-2 1-3.5 2.5-3.5S17 4.5 16 6.5c2-.6 3.6.3 3.4 1.8-.2 1.4-1.7 2-3.4 1.7 1.3 1.5 1.1 3.2-.2 3.7-1.3.5-2.6-.5-3.8-2.2-1.2 1.7-2.5 2.7-3.8 2.2-1.3-.5-1.5-2.2-.2-3.7-1.7.3-3.2-.3-3.4-1.7C4.4 6.8 6 5.9 8 6.5 7 4.5 8 3 9.5 3S12 4.5 12 6.5Z" />
            <path d="M12 13.5V21M12 18c-1.5-1.8-3.5-2.2-5-1.5M12 17c1.3-1.4 3-1.8 4.5-1.2" />
        </template>
        <template v-else-if="name === 'umbrella'">
            <path d="M3 12a9 9 0 0 1 18 0Z" />
            <path d="M12 3v-1M12 12v7.5a1.5 1.5 0 0 0 3 0" />
        </template>
        <template v-else-if="name === 'leaf'">
            <path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z" />
            <path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12" />
        </template>
        <template v-else-if="name === 'thumbs-up'">
            <path d="M7 10v12" />
            <path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z" />
        </template>
        <template v-else-if="name === 'thumbs-down'">
            <path d="M17 14V2" />
            <path d="M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H20a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.88Z" />
        </template>
        <template v-else-if="name === 'monitor'">
            <rect x="3" y="4" width="18" height="12" rx="2" />
            <path d="M8 20h8M12 16v4" />
        </template>
    </svg>
</template>
