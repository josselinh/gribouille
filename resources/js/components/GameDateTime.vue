<script setup lang="ts">
import { computed } from 'vue';
import { formatDateTime } from '@/lib/format';
import { formatGameStart, formatLocalGameStart, timeZoneCity } from '@/lib/games';

/**
 * When a game starts, in its organizer's time zone, which it names ("Saturday 12 December, 20:00 (Paris)"), followed by
 * the time for the device when its time zone shows another ("14:00 for you").
 */
const props = defineProps<{
    scheduledAt: string;
    timezone: string;
}>();

const start = computed(() => formatGameStart(props.scheduledAt, props.timezone));
const localStart = computed(() => formatLocalGameStart(props.scheduledAt, props.timezone));
</script>

<template>
    <span>
        <time :datetime="scheduledAt" :title="formatDateTime(scheduledAt)">{{ start }}</time>
        <span class="text-zinc-500 dark:text-zinc-400"> ({{ timeZoneCity(timezone) }})</span>
        <span v-if="localStart" class="text-zinc-500 dark:text-zinc-400"> · {{ $t('games.date.local', { time: localStart }) }}</span>
    </span>
</template>
