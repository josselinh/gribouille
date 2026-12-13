<script setup lang="ts">
import { computed } from 'vue';
import { formatDateTime } from '@/lib/format';
import { formatDuration, formatGameDay, formatGameTime } from '@/lib/games';

/** When a game takes place, on the device's clock: "Saturday 12 December from 20:00 to 21:00 (1 h)". */
const props = defineProps<{
    scheduledAt: string;
    endsAt: string;
    durationMinutes: number;
}>();

const day = computed(() => formatGameDay(props.scheduledAt));
const startTime = computed(() => formatGameTime(props.scheduledAt));
const endTime = computed(() => formatGameTime(props.endsAt));
</script>

<template>
    <span class="inline-block first-letter:uppercase">
        <i18n-t keypath="games.date.range" scope="global">
            <template #day>{{ day }}</template>
            <template #start><time :datetime="scheduledAt" :title="formatDateTime(scheduledAt)">{{ startTime }}</time></template>
            <template #end><time :datetime="endsAt" :title="formatDateTime(endsAt)">{{ endTime }}</time></template>
            <template #duration>{{ formatDuration(durationMinutes) }}</template>
        </i18n-t>
    </span>
</template>
