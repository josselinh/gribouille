<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { INTERCEPT_MESSAGE_MAX_LENGTH } from '@/lib/games';
import { focusRingClass, primaryButtonClass } from '@/lib/buttons';
import type { GameInterceptChatScope, GameInterceptMessage } from '@/types/models';

const props = defineProps<{
    scope: GameInterceptChatScope;
    messages: GameInterceptMessage[];
    myId: string;
    send: (text: string) => Promise<void>;
    disabled?: boolean;
}>();

const draft = ref('');
const isSending = ref(false);
const listRef = ref<HTMLElement | null>(null);

watch(
    () => props.messages.length,
    async () => {
        await nextTick();
        if (listRef.value) {
            listRef.value.scrollTop = listRef.value.scrollHeight;
        }
    },
    { immediate: true },
);

async function submit(): Promise<void> {
    const text = draft.value.trim();
    if (!text || isSending.value || props.disabled) {
        return;
    }
    isSending.value = true;
    draft.value = '';
    try {
        await props.send(text);
    } catch {
        draft.value = text;
    } finally {
        isSending.value = false;
    }
}
</script>

<template>
    <section class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <header class="shrink-0 border-b border-zinc-100 px-3 py-2 dark:border-zinc-800">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                {{ $t(`room.intercept.chatScopes.${scope}`) }}
            </h2>
        </header>

        <div ref="listRef" class="min-h-0 flex-1 space-y-2 overflow-y-auto px-3 py-2 text-sm">
            <p v-if="messages.length === 0" class="py-4 text-center text-xs text-zinc-500 dark:text-zinc-400">
                {{ $t('room.intercept.chatEmpty') }}
            </p>
            <div v-for="msg in messages" :key="msg.id" class="flex flex-col">
                <span class="text-[11px] font-medium text-zinc-500 dark:text-zinc-400">
                    {{ msg.user_name }}
                </span>
                <p
                    class="mt-0.5 w-fit max-w-[90%] rounded-lg px-2.5 py-1.5 break-words"
                    :class="
                        msg.user_id === myId
                            ? 'bg-brand-600 text-white'
                            : 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100'
                    "
                >
                    {{ msg.text }}
                </p>
            </div>
        </div>

        <form class="flex shrink-0 items-center gap-2 border-t border-zinc-100 p-2 dark:border-zinc-800" @submit.prevent="submit">
            <input
                v-model="draft"
                type="text"
                :maxlength="INTERCEPT_MESSAGE_MAX_LENGTH"
                :disabled="disabled || isSending"
                :placeholder="$t('room.intercept.chatPlaceholder')"
                class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                :class="focusRingClass"
            />
            <button type="submit" :disabled="disabled || isSending || !draft.trim()" :class="[primaryButtonClass, 'shrink-0 px-3! py-2! text-xs!']">
                {{ $t('room.intercept.addClue') }}
            </button>
        </form>
    </section>
</template>
