<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import { focusRingClass } from '@/lib/buttons';

/**
 * Mobile-first word selection screen for the drawer at the start of their turn.
 */
defineProps<{
    choices: { id: string; name: string; word_group_name: string | null }[];
    secondsLeft: number | null;
    disabled?: boolean;
}>();

const emit = defineEmits<{
    choose: [wordId: string];
}>();
</script>

<template>
    <div class="flex w-full max-w-xl flex-col items-center gap-4 px-2 py-4">
        <div class="flex flex-col items-center gap-1 text-center">
            <h2 class="text-lg font-semibold sm:text-xl">{{ $t('room.choice.title') }}</h2>
            <p
                v-if="secondsLeft !== null"
                class="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-3 py-1 text-xs font-medium text-zinc-600 tabular-nums dark:bg-zinc-800 dark:text-zinc-300"
            >
                <AppIcon name="clock" class="size-3.5! shrink-0" />
                <span>{{ $t('room.choice.automatic', { seconds: secondsLeft }) }}</span>
            </p>
        </div>

        <div class="grid w-full grid-cols-1 gap-2.5 sm:grid-cols-3">
            <button
                v-for="choice in choices"
                :key="choice.id"
                type="button"
                class="flex flex-col items-center justify-center rounded-xl border border-zinc-200 bg-white px-4 py-4 text-center shadow-xs transition-colors hover:border-brand-500 hover:bg-brand-50/50 active:scale-[0.98] disabled:opacity-50 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-brand-400 dark:hover:bg-brand-950/40"
                :class="focusRingClass"
                :disabled="disabled"
                @click="emit('choose', choice.id)"
            >
                <span class="text-base font-semibold text-zinc-900 dark:text-zinc-100">{{ choice.name }}</span>
                <span v-if="choice.word_group_name" class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ choice.word_group_name }}
                </span>
            </button>
        </div>
    </div>
</template>
