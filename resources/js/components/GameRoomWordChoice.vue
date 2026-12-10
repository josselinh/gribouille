<script setup lang="ts">
import { secondaryButtonClass } from '@/lib/buttons';

/**
 * The words offered to the drawer of a turn, to pick theirs, one per line, with the name of their group when the room
 * shows it, and the time left before one is picked for them.
 */
defineProps<{
    choices: { id: string; name: string; word_group_name: string | null }[];
    secondsLeft: number | null;
    disabled: boolean;
}>();

defineEmits<{
    choose: [wordId: string];
}>();
</script>

<template>
    <div class="flex w-full max-w-md flex-col gap-2">
        <p class="text-center font-semibold">{{ $t('room.choice.title') }}</p>
        <div class="flex flex-col gap-2">
            <button
                v-for="choice in choices"
                :key="choice.id"
                type="button"
                :class="secondaryButtonClass"
                class="min-w-0 flex-wrap gap-x-1 gap-y-0 px-2 text-center"
                :disabled="disabled"
                @click="$emit('choose', choice.id)"
            >
                <span class="break-words">{{ choice.name }}</span>
                <span v-if="choice.word_group_name" class="text-xs text-zinc-500 dark:text-zinc-400">· {{ choice.word_group_name }}</span>
            </button>
        </div>
        <p class="text-center text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.choice.automatic', { seconds: secondsLeft ?? 0 }) }}</p>
    </div>
</template>
