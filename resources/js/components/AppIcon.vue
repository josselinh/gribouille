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
    | 'chat'
    | 'check'
    | 'chevron-down'
    | 'chevron-left'
    | 'chevron-right'
    | 'clock'
    | 'close'
    | 'clue'
    | 'contribute'
    | 'copy'
    | 'delete'
    | 'download'
    | 'duplicate'
    | 'eraser'
    | 'exit-fullscreen'
    | 'export'
    | 'favorites'
    | 'fill'
    | 'filters'
    | 'fullscreen'
    | 'games'
    | 'globe'
    | 'group-collections'
    | 'info'
    | 'invite'
    | 'leave'
    | 'link'
    | 'manage'
    | 'menu'
    | 'minus'
    | 'more'
    | 'muted'
    | 'pause'
    | 'play'
    | 'phone'
    | 'players'
    | 'plus'
    | 'profile'
    | 'ranking'
    | 'redo'
    | 'regenerate'
    | 'search'
    | 'security'
    | 'send'
    | 'settings'
    | 'shade-dark'
    | 'shade-light'
    | 'shade-normal'
    | 'shared'
    | 'shuffle'
    | 'sound'
    | 'stop'
    | 'tools-left'
    | 'tools-right'
    | 'tools-split'
    | 'flag'
    | 'exclude'
    | 'eye'
    | 'thumbs-down'
    | 'thumbs-up'
    | 'undo'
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
        <template v-else-if="name === 'chevron-left'">
            <path d="m15 6-6 6 6 6" />
        </template>
        <template v-else-if="name === 'chevron-right'">
            <path d="m9 6 6 6-6 6" />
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
        <template v-else-if="name === 'shade-dark'">
            <circle cx="12" cy="12" r="8" fill="currentColor" />
        </template>
        <template v-else-if="name === 'shade-normal'">
            <circle cx="12" cy="12" r="8" />
            <path d="M12 4a8 8 0 0 0 0 16Z" fill="currentColor" stroke="none" />
        </template>
        <template v-else-if="name === 'shade-light'">
            <circle cx="12" cy="12" r="8" />
        </template>
        <template v-else-if="name === 'arrow-up'">
            <path d="M12 19V5M6 11l6-6 6 6" />
        </template>
        <template v-else-if="name === 'arrow-down'">
            <path d="M12 5v14M6 13l6 6 6-6" />
        </template>
        <template v-else-if="name === 'download'">
            <path d="M12 4v11M7 10l5 5 5-5M5 20h14" />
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
        <template v-else-if="name === 'brush'">
            <path d="m11 10 3 3M6.5 21A3.5 3.5 0 1 0 3 17.5a2.62 2.62 0 0 1-.708 1.792A1 1 0 0 0 3 21zM9.969 17.031 21.378 5.624a1 1 0 0 0-3.002-3.002L6.967 14.031" />
        </template>
        <template v-else-if="name === 'globe'">
            <circle cx="12" cy="12" r="10" />
            <path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20M2 12h20" />
        </template>
        <template v-else-if="name === 'thumbs-up'">
            <path d="M7 10v12" />
            <path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z" />
        </template>
        <template v-else-if="name === 'thumbs-down'">
            <path d="M17 14V2" />
            <path d="M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H20a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.88Z" />
        </template>
        <template v-else-if="name === 'eraser'">
            <path d="m7 21-4.3-4.3c-1-1-1-2.5 0-3.4l9.6-9.6c1-1 2.5-1 3.4 0l5.6 5.6c1 1 1 2.5 0 3.4L13 21M22 21H7M5 11l9 9" />
        </template>
        <template v-else-if="name === 'fill'">
            <path d="m19 11-8-8-8.6 8.6a2 2 0 0 0 0 2.8l5.2 5.2c.8.8 2 .8 2.8 0L19 11ZM5 2l5 5M2 13h15M22 20a2 2 0 1 1-4 0c0-1.6 1.7-2.4 2-4 .3 1.6 2 2.4 2 4Z" />
        </template>
        <template v-else-if="name === 'undo'">
            <path d="M9 14 4 9l5-5M4 9h10.5a5.5 5.5 0 0 1 0 11H11" />
        </template>
        <template v-else-if="name === 'redo'">
            <path d="m15 14 5-5-5-5M20 9H9.5a5.5 5.5 0 0 0 0 11H13" />
        </template>
        <template v-else-if="name === 'chat'">
            <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />
        </template>
        <template v-else-if="name === 'clue'">
            <path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5" />
            <path d="M9 18h6" />
            <path d="M10 22h4" />
        </template>
        <template v-else-if="name === 'send'">
            <path d="M14.536 21.686a.5.5 0 0 0 .937-.024l6.5-19a.496.496 0 0 0-.635-.635l-19 6.5a.5.5 0 0 0-.024.937l7.93 3.18a2 2 0 0 1 1.112 1.11zM21.854 2.147l-10.94 10.939" />
        </template>
        <template v-else-if="name === 'settings'">
            <path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
            <circle cx="12" cy="12" r="3" />
        </template>
        <template v-else-if="name === 'sound'">
            <path d="M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z" />
            <path d="M16 9a5 5 0 0 1 0 6M19.364 18.364a9 9 0 0 0 0-12.728" />
        </template>
        <template v-else-if="name === 'muted'">
            <path d="M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z" />
            <path d="m22 9-6 6M16 9l6 6" />
        </template>
        <template v-else-if="name === 'pause'">
            <path d="M8 5v14M16 5v14" />
        </template>
        <template v-else-if="name === 'players'">
            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
            <circle cx="9" cy="7" r="4" />
        </template>
        <template v-else-if="name === 'ranking'">
            <path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6M18 9h1.5a2.5 2.5 0 0 0 0-5H18M4 22h16M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22M18 2H6v7a6 6 0 0 0 12 0V2Z" />
        </template>
        <template v-else-if="name === 'play'">
            <path d="M6 3l14 9-14 9V3z" />
        </template>
        <template v-else-if="name === 'stop'">
            <rect x="5" y="5" width="14" height="14" rx="2" />
        </template>
        <template v-else-if="name === 'flag'">
            <path d="M5 21V4" />
            <path d="M5 4h11l-2 4 2 4H5" />
        </template>
        <template v-else-if="name === 'exclude'">
            <circle cx="12" cy="12" r="9" />
            <path d="M5.6 5.6l12.8 12.8" />
        </template>
        <template v-else-if="name === 'phone'">
            <rect x="7" y="2" width="10" height="20" rx="2" />
            <path d="M11 18h2" />
        </template>
        <template v-else-if="name === 'eye'">
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
            <circle cx="12" cy="12" r="3" />
        </template>
        <template v-else-if="name === 'fullscreen'">
            <path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" />
        </template>
        <template v-else-if="name === 'exit-fullscreen'">
            <path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5" />
        </template>
        <template v-else-if="name === 'tools-right'">
            <rect x="3" y="4" width="18" height="16" rx="2" />
            <path d="M15 4v16" />
        </template>
        <template v-else-if="name === 'tools-left'">
            <rect x="3" y="4" width="18" height="16" rx="2" />
            <path d="M9 4v16" />
        </template>
        <template v-else-if="name === 'tools-split'">
            <rect x="3" y="4" width="18" height="16" rx="2" />
            <path d="M8 4v16M16 4v16" />
        </template>
        <template v-else-if="name === 'more'">
            <circle cx="5" cy="12" r="1.5" fill="currentColor" stroke="none" />
            <circle cx="12" cy="12" r="1.5" fill="currentColor" stroke="none" />
            <circle cx="19" cy="12" r="1.5" fill="currentColor" stroke="none" />
        </template>
    </svg>
</template>
