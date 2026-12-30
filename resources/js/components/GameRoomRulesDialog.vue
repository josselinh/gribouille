<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameModeIcon from '@/components/GameModeIcon.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { focusRingClass } from '@/lib/buttons';
import { formatRoomRules } from '@/lib/games';
import type { GameMode, GameRoomSettings } from '@/types/models';

/**
 * Dialog displaying how to play the current game mode along with the room's configured rules.
 */
const isOpen = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    settings: GameRoomSettings;
}>();

const { t } = useI18n();

const MODE_STEPS: Record<GameMode, readonly ('step1' | 'step2' | 'step3' | 'step4')[]> = {
    guessing: ['step1', 'step2', 'step3'],
    telephone: ['step1', 'step2', 'step3'],
    impostor: ['step1', 'step2', 'step3', 'step4'],
    intercept: ['step1', 'step2', 'step3', 'step4'],
    mimic: ['step1', 'step2', 'step3', 'step4'],
    spygrid: ['step1', 'step2', 'step3', 'step4'],
};

const modeSummary = computed(() => t(`room.rules.modes.${props.settings.mode}.summary`));
const steps = computed(() => MODE_STEPS[props.settings.mode].map((step) => t(`room.rules.modes.${props.settings.mode}.${step}`)));
const roomRules = computed(() => formatRoomRules(props.settings, t));
</script>

<template>
    <ModalDialog v-model:open="isOpen" :title="$t('games.rules.title')" is-wide>
        <template #title-end>
            <button
                type="button"
                class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                :class="focusRingClass"
                :aria-label="$t('common.close')"
                :title="$t('common.close')"
                @click="isOpen = false"
            >
                <AppIcon name="close" />
            </button>
        </template>

        <div class="space-y-4">
            <div class="flex items-start gap-3 rounded-xl border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-800 dark:bg-zinc-800/50">
                <GameModeIcon :mode="settings.mode" class="size-10 shrink-0" />
                <div class="min-w-0">
                    <p class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $t(`games.modes.${settings.mode}`) }}</p>
                    <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-300">{{ modeSummary }}</p>
                </div>
            </div>

            <section>
                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                    {{ $t('room.rules.howToPlay') }}
                </h3>
                <ol class="space-y-2">
                    <li v-for="(step, index) in steps" :key="index" class="flex items-start gap-2.5 text-sm text-zinc-700 dark:text-zinc-300">
                        <span
                            class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-brand-100 text-xs font-semibold text-brand-700 dark:bg-brand-950/70 dark:text-brand-300"
                        >
                            {{ index + 1 }}
                        </span>
                        <span>{{ step }}</span>
                    </li>
                </ol>
            </section>

            <section class="border-t border-zinc-200 pt-4 dark:border-zinc-800">
                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                    {{ $t('room.rules.settingsTitle') }}
                </h3>
                <ul v-if="roomRules.length > 0" class="list-disc space-y-1.5 pl-5 text-sm text-zinc-700 dark:text-zinc-300">
                    <li v-for="rule in roomRules" :key="rule">{{ rule }}</li>
                </ul>
                <p v-else class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.rules.none') }}</p>
            </section>
        </div>
    </ModalDialog>
</template>
