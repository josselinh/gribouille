<script setup lang="ts">
import { computed } from 'vue';
import { formatDateTime } from '@/lib/format';
import { formatDuration, formatGameDay, formatGameTime, formatLocalGameRange, timeZoneCity } from '@/lib/games';

/**
 * When a game takes place, in its organizer's time zone, which it names ("Saturday 12 December from 20:00 to 21:00
 * (1 h) · Paris"), followed by the time range for the device when its time zone shows another ("14:00 – 15:00 for you").
 */
const props = defineProps<{
    scheduledAt: string;
    endsAt: string;
    durationMinutes: number;
    timezone: string;
}>();

const day = computed(() => formatGameDay(props.scheduledAt, props.timezone));
const startTime = computed(() => formatGameTime(props.scheduledAt, props.timezone));
const endTime = computed(() => formatGameTime(props.endsAt, props.timezone));
const localRange = computed(() => formatLocalGameRange(props.scheduledAt, props.endsAt, props.timezone));
</script>

<template>
    <span class="inline-block first-letter:uppercase">
        <i18n-t keypath="games.date.range" scope="global">
            <template #day>{{ day }}</template>
            <template #start><time :datetime="scheduledAt" :title="formatDateTime(scheduledAt)">{{ startTime }}</time></template>
            <template #end><time :datetime="endsAt" :title="formatDateTime(endsAt)">{{ endTime }}</time></template>
            <template #duration>{{ formatDuration(durationMinutes) }}</template>
        </i18n-t>
        <!-- On its own line below the tablet width. -->
        <span class="block font-normal text-zinc-500 md:inline dark:text-zinc-400">
            <span class="hidden md:inline"> · </span>{{ timeZoneCity(timezone) }}
            <span v-if="localRange"> · {{ $t('games.date.local', { time: localRange }) }}</span>
        </span>
    </span>
</template>
