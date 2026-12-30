<script setup lang="ts">
import { isAxiosError } from 'axios';
import { nextTick, onMounted, onUnmounted, ref, useId, watch } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass } from '@/lib/buttons';
import type { GamePlayParticipant } from '@/types/models';

/**
 * Mobile-first room chat: scrollable message history taking the available height,
 * plus a compact message input pinned at the bottom (hidden in read-only TV mode).
 */
const props = defineProps<{
    lines: RoomLine[];
    participants: GamePlayParticipant[];
    myId: string;
    fieldLabel: string;
    send: (text: string) => Promise<unknown>;
    readOnly?: boolean;
    /** Hide the message history so only the input bar stays visible while typing. */
    hideLines?: boolean;
    /** Focus the message input automatically when mounted (e.g. inside a modal opened from the input). */
    autofocus?: boolean;
    /** Omit the outer rounded border (e.g. when already framed inside a modal). */
    isBorderless?: boolean;
    /** Show a subtle expand button in the top-right corner on wide-landscape to open the chat modal. */
    expandable?: boolean;
    /** Override the default 100-character message limit (e.g. Telephone description step). */
    maxLength?: number;
    /** Highlight the input subtly (e.g. when submitting an official clue or writing to a team channel). */
    accent?: boolean | 'brand' | 'blue' | 'rose';
    /** Optional header title shown inside the chat card (e.g. Intercept private team chat scope). */
    title?: string;
}>();

const emit = defineEmits<{
    typingChange: [isTyping: boolean];
    focusInput: [];
    expand: [];
}>();

const fieldId = useId();
const MAX_LENGTH = 100;

const text = defineModel<string>('draft', { default: '' });
const error = ref<string | null>(null);
const isSending = ref(false);
const listEl = ref<HTMLOListElement | null>(null);
const inputEl = ref<HTMLInputElement | null>(null);
let isAtBottom = true;

function nameOf(userId: string, fallback?: string): string {
    return fallback ?? props.participants.find((p) => p.id === userId)?.name ?? '';
}

function updateIsAtBottom(): void {
    if (!listEl.value || listEl.value.clientHeight === 0) {
        return;
    }
    isAtBottom = listEl.value.scrollHeight - listEl.value.scrollTop - listEl.value.clientHeight < 48;
}

function scrollToBottomNow(): void {
    if (listEl.value) {
        listEl.value.scrollTop = listEl.value.scrollHeight;
        isAtBottom = true;
    }
}

async function scrollToBottom(): Promise<void> {
    await nextTick();
    scrollToBottomNow();
}

function onInputFocus(): void {
    emit('focusInput');
    emit('typingChange', true);
    void scrollToBottom();
    window.setTimeout(scrollToBottomNow, 150);
}

const resizeObserver = new ResizeObserver(() => {
    if (isAtBottom && listEl.value) {
        listEl.value.scrollTop = listEl.value.scrollHeight;
    }
});

onMounted(() => {
    void scrollToBottom();
    if (listEl.value) {
        resizeObserver.observe(listEl.value);
    }
    if (props.autofocus) {
        inputEl.value?.focus();
    }
});
onUnmounted(() => {
    resizeObserver.disconnect();
    if (document.activeElement === inputEl.value) {
        emit('typingChange', false);
    }
});

watch(
    () => [props.lines, props.lines.at(-1)?.id] as const,
    () => {
        if (isAtBottom) {
            scrollToBottomNow();
        }
    },
    { flush: 'post' },
);

async function submit(): Promise<void> {
    const trimmed = text.value.trim();
    if (!trimmed || isSending.value) {
        return;
    }
    isSending.value = true;
    error.value = null;
    text.value = '';
    try {
        await props.send(trimmed);
        await scrollToBottom();
    } catch (err) {
        if (text.value === '') {
            text.value = trimmed;
        }
        error.value = isAxiosError(err) ? (err.response?.data?.message ?? null) : null;
    } finally {
        isSending.value = false;
    }
}

defineExpose({
    focusInput: () => inputEl.value?.focus(),
    isInputFocused: () => inputEl.value !== null && document.activeElement === inputEl.value,
});
</script>

<template>
    <div
        class="relative flex flex-col overflow-hidden"
        :class="[
            hideLines ? 'shrink-0' : 'min-h-0 flex-1',
            isBorderless ? 'bg-transparent' : 'rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900',
        ]"
    >
        <header
            v-if="($slots.header || (title && !isBorderless)) && !hideLines"
            class="flex shrink-0 items-center justify-between gap-2"
            :class="isBorderless ? 'pb-2' : 'border-b border-zinc-100 px-3 py-2 dark:border-zinc-800'"
        >
            <slot name="header">
                <h2 class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ title }}</h2>
            </slot>
            <button
                v-if="expandable && !isBorderless"
                type="button"
                class="flex size-7 shrink-0 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-500 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                :class="focusRingClass"
                :aria-label="$t('room.chat.title')"
                :title="$t('room.chat.title')"
                @click="emit('expand')"
            >
                <AppIcon name="fullscreen" class="size-3.5!" />
            </button>
        </header>
        <button
            v-else-if="expandable && !hideLines"
            type="button"
            class="absolute top-2 right-2 z-10 flex size-7 items-center justify-center rounded-lg border border-zinc-200/80 bg-white/85 text-zinc-500 backdrop-blur-xs transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:border-zinc-700/80 dark:bg-zinc-900/85 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
            :class="focusRingClass"
            :aria-label="$t('room.chat.title')"
            :title="$t('room.chat.title')"
            @click="emit('expand')"
        >
            <AppIcon name="fullscreen" class="size-3.5!" />
        </button>
        <ol
            ref="listEl"
            class="min-h-0 flex-1 space-y-2 overflow-y-auto px-3 py-3 text-sm sm:px-4"
            :class="hideLines && 'hidden'"
            aria-live="polite"
            @scroll.passive="updateIsAtBottom"
        >
            <li v-for="line in lines" :key="line.id">
                <!-- Regular player / spectator message -->
                <div
                    v-if="line.kind === 'message'"
                    class="flex flex-col"
                    :class="line.userId === myId && !line.isSpectator ? 'items-end' : 'items-start'"
                >
                    <span class="mb-0.5 flex items-center gap-1.5 text-[11px] font-medium text-zinc-500 dark:text-zinc-400">
                        <span>{{ nameOf(line.userId, line.userName) }}</span>
                        <span
                            v-if="line.teamLabel"
                            class="rounded px-1.5 py-px text-[10px] font-medium"
                            :class="
                                line.team === 'a'
                                    ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-200'
                                    : line.team === 'b'
                                      ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200'
                                      : 'bg-brand-100 text-brand-800 dark:bg-brand-950/70 dark:text-brand-200'
                            "
                        >
                            {{ line.teamLabel }}
                        </span>
                        <span
                            v-if="line.isSpectator"
                            class="rounded bg-zinc-100 px-1 py-px text-[10px] font-normal text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400"
                        >
                            {{ $t('room.chat.spectator') }}
                        </span>
                    </span>
                    <p
                        class="max-w-[85%] rounded-2xl px-3 py-1.5 break-words"
                        :class="[
                            line.userId === myId && !line.isSpectator ? 'rounded-br-sm' : 'rounded-bl-sm',
                            line.team === 'a'
                                ? line.userId === myId && !line.isSpectator
                                    ? 'bg-blue-600 text-white dark:bg-blue-500'
                                    : 'bg-blue-50 text-blue-950 dark:bg-blue-950/50 dark:text-blue-100'
                                : line.team === 'b'
                                  ? line.userId === myId && !line.isSpectator
                                      ? 'bg-rose-600 text-white dark:bg-rose-500'
                                      : 'bg-rose-50 text-rose-950 dark:bg-rose-950/50 dark:text-rose-100'
                                  : line.userId === myId && !line.isSpectator
                                    ? 'bg-brand-600 text-white dark:bg-brand-500'
                                    : 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100',
                        ]"
                    >
                        {{ line.text }}
                    </p>
                </div>

                <!-- System events -->
                <p
                    v-else-if="line.kind === 'found'"
                    class="text-center text-xs font-medium text-emerald-700 dark:text-emerald-400"
                >
                    {{ $t('room.chat.found', { name: nameOf(line.userId), points: line.points }) }}
                </p>
                <p
                    v-else-if="line.kind === 'close'"
                    class="text-center text-xs font-medium text-amber-700 dark:text-amber-400"
                >
                    {{ $t('room.chat.close', { text: line.text }) }}
                </p>
                <p
                    v-else-if="line.kind === 'withheld'"
                    class="text-center text-xs text-zinc-500 italic dark:text-zinc-400"
                >
                    {{ $t('room.chat.withheld') }}
                </p>
                <p
                    v-else-if="line.kind === 'word'"
                    class="text-center text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{ $t('room.chat.word', { word: line.word }) }}
                </p>
                <p
                    v-else-if="line.kind === 'choosing'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('room.turn.choosing', { name: nameOf(line.drawerId) }) }}
                </p>
                <p
                    v-else-if="line.kind === 'drawing'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('room.chat.drawing', { name: nameOf(line.drawerId) }) }}
                </p>
                <p
                    v-else-if="line.kind === 'reported'"
                    class="text-center text-xs font-medium text-red-700 dark:text-red-400"
                >
                    {{ $t('room.chat.reported', { name: line.drawerId ? nameOf(line.drawerId) : '' }) }}
                </p>
                <p
                    v-else-if="line.kind === 'vote'"
                    class="text-center text-xs text-amber-700 dark:text-amber-400"
                >
                    {{ $t('room.chat.vote', { name: nameOf(line.userId), votes: line.votes, needed: line.needed }) }}
                </p>
                <p
                    v-else-if="line.kind === 'excluded'"
                    class="text-center text-xs font-medium text-red-700 dark:text-red-400"
                >
                    {{ $t('room.chat.excluded', { name: nameOf(line.userId) }) }}
                </p>
                <p
                    v-else-if="line.kind === 'paused'"
                    class="text-center text-xs text-amber-700 dark:text-amber-400"
                >
                    {{ $t('room.chat.paused') }}
                </p>
                <p
                    v-else-if="line.kind === 'resumed'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('room.chat.resumed') }}
                </p>
                <p
                    v-else-if="line.kind === 'impostorGuess'"
                    class="text-center text-xs font-medium text-amber-700 dark:text-amber-400"
                >
                    {{ $t('room.chat.impostorGuess', { name: nameOf(line.userId), word: line.word }) }}
                </p>
                <p
                    v-else-if="line.kind === 'impostorVoting'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('room.chat.impostorVoting') }}
                </p>
                <p
                    v-else-if="line.kind === 'impostorVoted'"
                    class="text-center text-xs font-medium text-emerald-700 dark:text-emerald-400"
                >
                    {{ $t('room.chat.impostorVoted', { name: nameOf(line.userId) }) }}
                </p>
                <p
                    v-else-if="line.kind === 'impostorUnmasked'"
                    class="text-center text-xs font-medium text-amber-700 dark:text-amber-400"
                >
                    {{ $t('room.impostor.waitingForGuess', { name: nameOf(line.userId) }) }}
                </p>
                <p
                    v-else-if="line.kind === 'impostorReveal'"
                    class="text-center text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{ line.outcome ? $t(`room.impostor.outcomes.${line.outcome}`) : $t('room.impostor.revealTitle') }}
                    <template v-if="line.word && line.impostorId">
                        · {{ $t('room.impostor.revealDetails', { word: line.word, name: nameOf(line.impostorId) }) }}
                    </template>
                </p>
                <p
                    v-else-if="line.kind === 'telephoneDrawing'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('room.telephone.waitingDraw') }}
                </p>
                <p
                    v-else-if="line.kind === 'telephoneDescribing'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('room.telephone.waitingDescribe') }}
                </p>
                <p
                    v-else-if="line.kind === 'telephoneReady'"
                    class="text-center text-xs font-medium text-emerald-700 dark:text-emerald-400"
                >
                    {{ $t('room.chat.telephoneReady', { name: nameOf(line.userId) }) }}
                </p>
                <p
                    v-else-if="line.kind === 'telephoneRevealing'"
                    class="text-center text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{ $t('room.telephone.revealTitle') }}
                </p>
                <p
                    v-else-if="line.kind === 'telephoneVoting'"
                    class="text-center text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{ $t('room.chat.telephoneVoting') }}
                </p>
                <p
                    v-else-if="line.kind === 'telephoneVoted'"
                    class="text-center text-xs font-medium text-emerald-700 dark:text-emerald-400"
                >
                    {{ $t('room.chat.telephoneVoted', { name: nameOf(line.userId) }) }}
                </p>
                <p
                    v-else-if="line.kind === 'telephoneRoundEnded'"
                    class="text-center text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{ $t('room.chat.telephoneRoundEnded', { n: line.round }) }}
                </p>
                <p
                    v-else-if="line.kind === 'mimicClue'"
                    class="text-center text-xs font-medium text-zinc-700 dark:text-zinc-200"
                >
                    {{ $t('room.chat.mimicClue', { name: line.userId ? nameOf(line.userId) : '', text: line.text }) }}
                </p>
                <p
                    v-else-if="line.kind === 'mimicUnmasked'"
                    class="text-center text-xs font-medium text-amber-700 dark:text-amber-400"
                >
                    {{ $t('room.mimic.waitingMimicGuess', { name: line.userId ? nameOf(line.userId) : '' }) }}
                </p>
                <p
                    v-else-if="line.kind === 'mimicReveal'"
                    class="text-center text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{ line.outcome ? $t(`room.mimic.outcomes.${line.outcome}`) : '' }}
                    <template v-if="line.word && line.mimicId">
                        · {{ $t('room.mimic.mimicWas', { name: nameOf(line.mimicId) }) }} · {{ line.word }}
                    </template>
                </p>
                <p
                    v-else-if="line.kind === 'spygridClue'"
                    class="text-center text-xs font-medium"
                    :class="line.team === 'a' ? 'text-blue-700 dark:text-blue-300' : 'text-rose-700 dark:text-rose-300'"
                >
                    {{
                        $t('room.chat.spygridClue', {
                            team: $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB'),
                            word: line.word,
                            count: line.count,
                        })
                    }}
                </p>
                <p
                    v-else-if="line.kind === 'spygridCard'"
                    class="text-center text-xs font-medium text-zinc-700 dark:text-zinc-200"
                >
                    {{ $t('room.chat.spygridCard', { word: line.word }) }}
                </p>
                <p
                    v-else-if="line.kind === 'spygridReveal' && line.outcome"
                    class="text-center text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{ $t(`room.spygrid.outcomes.${line.outcome}`) }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptChoosingWord'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{
                        $t('room.chat.interceptChoosingWord', {
                            team: $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB'),
                        })
                    }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptWordVote'"
                    class="flex flex-wrap items-center justify-center gap-1.5 text-center text-xs font-medium"
                    :class="line.team === 'a' ? 'text-blue-700 dark:text-blue-300' : 'text-rose-700 dark:text-rose-300'"
                >
                    <span
                        class="rounded px-1.5 py-px text-[10px] font-medium"
                        :class="
                            line.team === 'a'
                                ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-200'
                                : 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200'
                        "
                    >
                        {{ $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') }}
                    </span>
                    <span>{{ $t('room.chat.interceptWordVote', { name: nameOf(line.userId), word: line.word }) }}</span>
                </p>
                <p
                    v-else-if="line.kind === 'interceptWritingClues'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('room.chat.interceptWritingClues') }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptClueAdded'"
                    class="flex flex-wrap items-center justify-center gap-1.5 text-center text-xs font-medium"
                    :class="line.team === 'a' ? 'text-blue-700 dark:text-blue-300' : 'text-rose-700 dark:text-rose-300'"
                >
                    <span
                        class="rounded px-1.5 py-px text-[10px] font-medium"
                        :class="
                            line.team === 'a'
                                ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-200'
                                : 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200'
                        "
                    >
                        {{ $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') }}
                    </span>
                    <span>{{ $t('room.chat.interceptClueAdded', { name: line.userId ? nameOf(line.userId) : '', text: line.text }) }}</span>
                </p>
                <p
                    v-else-if="line.kind === 'interceptClueRemoved'"
                    class="flex flex-wrap items-center justify-center gap-1.5 text-center text-xs font-medium"
                    :class="line.team === 'a' ? 'text-blue-700 dark:text-blue-300' : 'text-rose-700 dark:text-rose-300'"
                >
                    <span
                        class="rounded px-1.5 py-px text-[10px] font-medium"
                        :class="
                            line.team === 'a'
                                ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-200'
                                : 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200'
                        "
                    >
                        {{ $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') }}
                    </span>
                    <span>{{ $t('room.chat.interceptClueRemoved', { text: line.text }) }}</span>
                </p>
                <p
                    v-else-if="line.kind === 'interceptClueVoted'"
                    class="flex flex-wrap items-center justify-center gap-1.5 text-center text-xs font-medium"
                    :class="line.team === 'a' ? 'text-blue-700 dark:text-blue-300' : 'text-rose-700 dark:text-rose-300'"
                >
                    <span
                        class="rounded px-1.5 py-px text-[10px] font-medium"
                        :class="
                            line.team === 'a'
                                ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-200'
                                : 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200'
                        "
                    >
                        {{ $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') }}
                    </span>
                    <span>
                        {{
                            line.weight !== null
                                ? $t('room.chat.interceptClueVotedWeight', { name: nameOf(line.userId), text: line.text, weight: line.weight })
                                : $t('room.chat.interceptClueVoted', { name: nameOf(line.userId), text: line.text })
                        }}
                    </span>
                </p>
                <p
                    v-else-if="line.kind === 'interceptClueUnvoted'"
                    class="flex flex-wrap items-center justify-center gap-1.5 text-center text-xs font-medium"
                    :class="line.team === 'a' ? 'text-blue-700 dark:text-blue-300' : 'text-rose-700 dark:text-rose-300'"
                >
                    <span
                        class="rounded px-1.5 py-px text-[10px] font-medium"
                        :class="
                            line.team === 'a'
                                ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-200'
                                : 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200'
                        "
                    >
                        {{ $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') }}
                    </span>
                    <span>{{ $t('room.chat.interceptClueUnvoted', { name: nameOf(line.userId), text: line.text }) }}</span>
                </p>
                <p
                    v-else-if="line.kind === 'interceptReady'"
                    class="flex flex-wrap items-center justify-center gap-1.5 text-center text-xs font-medium"
                    :class="
                        line.team === 'a'
                            ? 'text-blue-700 dark:text-blue-300'
                            : line.team === 'b'
                              ? 'text-rose-700 dark:text-rose-300'
                              : 'text-emerald-700 dark:text-emerald-400'
                    "
                >
                    <span
                        v-if="line.team"
                        class="rounded px-1.5 py-px text-[10px] font-medium"
                        :class="
                            line.team === 'a'
                                ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-200'
                                : 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200'
                        "
                    >
                        {{ $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') }}
                    </span>
                    <span>{{ $t('room.chat.interceptReady', { name: nameOf(line.userId) }) }}</span>
                </p>
                <p
                    v-else-if="line.kind === 'interceptTeamLocked'"
                    class="text-center text-xs font-medium"
                    :class="line.team === 'a' ? 'text-blue-700 dark:text-blue-300' : 'text-rose-700 dark:text-rose-300'"
                >
                    {{
                        $t('room.chat.interceptTeamLocked', {
                            team: $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB'),
                        })
                    }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptComparingClues'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{ $t('room.chat.interceptComparingClues') }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptMatchProposed'"
                    class="text-center text-xs font-medium text-amber-700 dark:text-amber-400"
                >
                    {{ $t('room.chat.interceptMatchProposed', { name: nameOf(line.userId), attacking: line.attacking, defending: line.defending }) }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptMatchResolved'"
                    class="text-center text-xs font-medium"
                    :class="line.accepted ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'"
                >
                    {{
                        $t(line.accepted ? 'room.chat.interceptMatchAccepted' : 'room.chat.interceptMatchRejected', {
                            attacking: line.attacking,
                            defending: line.defending,
                        })
                    }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptGuessing'"
                    class="text-center text-xs text-zinc-500 dark:text-zinc-400"
                >
                    {{
                        $t('room.chat.interceptGuessing', {
                            team: $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB'),
                        })
                    }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptClueRevealed'"
                    class="text-center text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{ $t('room.chat.interceptClueRevealed', { text: line.text }) }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptGuessProposed'"
                    class="flex flex-wrap items-center justify-center gap-1.5 text-center text-xs font-medium"
                    :class="line.team === 'a' ? 'text-blue-700 dark:text-blue-300' : 'text-rose-700 dark:text-rose-300'"
                >
                    <span
                        class="rounded px-1.5 py-px text-[10px] font-medium"
                        :class="
                            line.team === 'a'
                                ? 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-200'
                                : 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200'
                        "
                    >
                        {{ $t(line.team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') }}
                    </span>
                    <span>{{ $t('room.chat.interceptGuessProposed', { name: line.userId ? nameOf(line.userId) : '', text: line.text }) }}</span>
                </p>
                <p
                    v-else-if="line.kind === 'interceptGuessSubmitted'"
                    class="text-center text-xs font-medium text-amber-700 dark:text-amber-400"
                >
                    {{ $t('room.chat.interceptGuessSubmitted', { name: line.userId ? nameOf(line.userId) : '', text: line.text }) }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptGuessValidated'"
                    class="text-center text-xs font-medium"
                    :class="line.accepted ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'"
                >
                    {{ $t(line.accepted ? 'room.chat.interceptGuessAccepted' : 'room.chat.interceptGuessRejected', { text: line.text }) }}
                </p>
                <p
                    v-else-if="line.kind === 'interceptRoundSummary'"
                    class="text-center text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{
                        $t(line.wordFound ? 'room.chat.interceptRoundFound' : 'room.chat.interceptRoundMissed', {
                            word: line.word ?? '',
                            attacking: line.attackingPoints,
                            defending: line.defendingPoints,
                        })
                    }}
                    <template v-if="line.cleanSweep"> · {{ $t('room.intercept.cleanSweep') }}</template>
                </p>
            </li>
        </ol>

        <form
            v-if="!readOnly"
            class="shrink-0 p-2"
            :class="isBorderless ? 'bg-transparent pt-2.5' : 'border-t border-zinc-100 bg-zinc-50/70 dark:border-zinc-800 dark:bg-zinc-900/80'"
            @submit.prevent="submit"
        >
            <label :for="fieldId" class="sr-only">{{ fieldLabel }}</label>
            <div class="flex items-center gap-2">
                <slot name="input-prefix" />
                <input
                    :id="fieldId"
                    ref="inputEl"
                    v-model="text"
                    type="text"
                    :maxlength="maxLength ?? MAX_LENGTH"
                    :placeholder="fieldLabel"
                    autocomplete="off"
                    inputmode="text"
                    enterkeyhint="send"
                    class="min-w-0 flex-1 rounded-full border px-4 py-2.5 text-sm text-zinc-900 placeholder:text-zinc-500 focus:ring-1 focus:outline-none dark:text-zinc-100 dark:placeholder:text-zinc-400"
                    :class="[
                        accent === true || accent === 'brand'
                            ? 'border-brand-500 bg-brand-50/40 focus:border-brand-500 focus:ring-brand-500 dark:border-brand-400 dark:bg-brand-950/30'
                            : accent === 'blue'
                              ? 'border-blue-500 bg-blue-50/40 focus:border-blue-500 focus:ring-blue-500 dark:border-blue-400 dark:bg-blue-950/30'
                              : accent === 'rose'
                                ? 'border-rose-500 bg-rose-50/40 focus:border-rose-500 focus:ring-rose-500 dark:border-rose-400 dark:bg-rose-950/30'
                                : isBorderless
                                  ? 'border-white/70 bg-white/80 shadow-sm backdrop-blur-xs focus:border-brand-500 focus:ring-brand-500 dark:border-zinc-700/70 dark:bg-zinc-950/70'
                                  : 'border-zinc-300 bg-white focus:border-brand-500 focus:ring-brand-500 dark:border-zinc-700 dark:bg-zinc-950',
                    ]"
                    @focus="onInputFocus"
                    @click="scrollToBottom"
                    @blur="emit('typingChange', false)"
                />
                <button
                    type="submit"
                    class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-600 text-white transition-colors hover:bg-brand-700 disabled:opacity-40 dark:bg-brand-500 dark:hover:bg-brand-400"
                    :class="focusRingClass"
                    :disabled="isSending || text.trim() === ''"
                    :aria-label="$t('room.chat.send')"
                    :title="$t('room.chat.send')"
                    @pointerdown.prevent
                >
                    <AppIcon name="send" class="size-4!" />
                </button>
            </div>
            <p v-if="error" class="mt-1 px-2 text-xs text-red-600 dark:text-red-400" role="alert">{{ error }}</p>
        </form>
    </div>
</template>
