<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import { focusRingClass } from '@/lib/buttons';
import { INTERCEPT_MESSAGE_MAX_LENGTH } from '@/lib/games';
import type { GameInterceptChatScope, GameInterceptMessage } from '@/types/models';

const props = defineProps<{
    scope: GameInterceptChatScope;
    messages: GameInterceptMessage[];
    myId: string;
    send: (text: string) => Promise<unknown>;
    disabled?: boolean;
    placeholder?: string;
    maxLength?: number;
    accent?: boolean;
}>();

const draft = defineModel<string>('draft', { default: '' });
const isSending = ref(false);
const listRef = ref<HTMLElement | null>(null);
const inputEl = ref<HTMLInputElement | null>(null);

defineExpose({
    focusInput: () => inputEl.value?.focus(),
    isInputFocused: () => inputEl.value !== null && document.activeElement === inputEl.value,
});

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

        <form class="flex shrink-0 items-center gap-2 border-t border-zinc-100 bg-zinc-50/70 p-2 dark:border-zinc-800 dark:bg-zinc-900/80" @submit.prevent="submit">
            <slot name="input-prefix" />
            <input
                ref="inputEl"
                v-model="draft"
                type="text"
                :maxlength="maxLength ?? INTERCEPT_MESSAGE_MAX_LENGTH"
                :disabled="disabled || isSending"
                :placeholder="placeholder ?? $t('room.intercept.chatPlaceholder')"
                autocomplete="off"
                inputmode="text"
                enterkeyhint="send"
                class="min-w-0 flex-1 rounded-full border px-4 py-2.5 text-sm text-zinc-900 placeholder:text-zinc-500 focus:border-brand-500 focus:ring-1 focus:ring-brand-500 focus:outline-none dark:text-zinc-100 dark:placeholder:text-zinc-400"
                :class="
                    accent
                        ? 'border-brand-500 bg-brand-50/40 dark:border-brand-400 dark:bg-brand-950/30'
                        : 'border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-950'
                "
            />
            <button
                type="submit"
                :disabled="disabled || isSending || !draft.trim()"
                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-600 text-white transition-colors hover:bg-brand-700 disabled:opacity-40 dark:bg-brand-500 dark:hover:bg-brand-400"
                :class="focusRingClass"
                :aria-label="$t('room.chat.send')"
                @pointerdown.prevent
            >
                <AppIcon name="send" class="size-4!" />
            </button>
        </form>
    </section>
</template>
