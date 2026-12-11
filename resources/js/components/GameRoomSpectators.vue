<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import { focusRingClass } from '@/lib/buttons';
import type { GamePlaySpectator } from '@/types/models';

/**
 * The spectators watching a room, shown to everyone under its players (never counted among them): the organizer has a
 * button to exclude each of them.
 */
defineProps<{
    spectators: GamePlaySpectator[];
    /** Whether the current user organizes the game, who excludes a spectator. */
    canExclude?: boolean;
}>();

defineEmits<{
    exclude: [spectator: GamePlaySpectator];
}>();
</script>

<template>
    <section v-if="spectators.length > 0">
        <h3 class="text-sm font-semibold">{{ $t('room.spectators.title', { count: spectators.length }) }}</h3>
        <ul class="mt-1 space-y-1 text-sm">
            <li v-for="spectator in spectators" :key="spectator.id" class="flex min-h-8 items-center gap-2">
                <AppIcon name="eye" class="text-zinc-400 dark:text-zinc-500" />
                <span class="min-w-0 flex-1 truncate">{{ spectator.name }}</span>
                <span v-if="spectator.is_read_only" class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.spectators.readOnly') }}</span>
                <button
                    v-if="canExclude"
                    type="button"
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 hover:text-red-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-red-400"
                    :class="focusRingClass"
                    @click="$emit('exclude', spectator)"
                >
                    <AppIcon name="exclude" />
                    <span class="sr-only">{{ $t('room.spectators.exclude', { name: spectator.name }) }}</span>
                </button>
            </li>
        </ul>
    </section>
</template>
