<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { fetchGameShareLink } from '@/api/games';
import { fetchShareLink, regenerateShareLink } from '@/api/sharing';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import AppIcon from '@/components/AppIcon.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { useCopiedFeedback } from '@/composables/useCopiedFeedback';
import { useToasts } from '@/composables/useToasts';
import type { AccessPurpose, FavoriteKind } from '@/types/models';

/**
 * "Invite" button of a private group or collection, or of a public one open to its members only, opening a
 * modal with the access (or contribution) request link and its copy and regenerate actions; of a private game
 * (`kind` "games"), with the link that lets whoever opens it see the game (and register for it until it is over). The link is loaded on the first opening.
 * `prominent` styles it as the primary action (nobody was invited yet).
 */
const props = defineProps<{
    kind: FavoriteKind | 'games';
    id: string;
    /** Groups and collections only. */
    purpose?: AccessPurpose;
    /** Games only: the game is over, so the link only lets whoever opens it see the game. */
    isOver?: boolean;
    prominent?: boolean;
}>();

/** Where the texts of the modal are: `games.share` for a game, `sharing.invite` with the purpose otherwise. */
const texts = computed(() =>
    props.kind === 'games'
        ? { title: 'games.share.title', description: props.isOver ? 'games.share.descriptionOver' : 'games.share.description', link: 'games.share.link' }
        : {
              title: `sharing.invite.title.${props.purpose}`,
              description: `sharing.invite.description.${props.purpose}`,
              link: `sharing.invite.link.${props.purpose}`,
          },
);

function loadLink(regenerate: boolean): Promise<string> {
    if (props.kind === 'games') {
        return fetchGameShareLink(props.id, regenerate);
    }

    return regenerate ? regenerateShareLink(props.kind, props.id) : fetchShareLink(props.kind, props.id);
}

const { showToast } = useToasts();
const { t } = useI18n();

const isOpen = ref(false);
const url = ref<string | null>(null);
const hasFailed = ref(false);
const isConfirmingRegeneration = ref(false);
const isBusy = ref(false);

async function run(action: () => Promise<void>): Promise<void> {
    isBusy.value = true;
    hasFailed.value = false;
    try {
        await action();
    } catch {
        hasFailed.value = true;
    } finally {
        isBusy.value = false;
    }
}

async function open(): Promise<void> {
    isConfirmingRegeneration.value = false;
    isOpen.value = true;
    if (url.value === null) {
        await run(async () => {
            url.value = await loadLink(false);
        });
    }
}

const { isCopied, showCopied } = useCopiedFeedback();

async function copy(): Promise<void> {
    if (!url.value) {
        return;
    }
    try {
        await navigator.clipboard.writeText(url.value);
        showCopied();
        showToast(t('sharing.link.copied'));
    } catch {
        showToast(t('sharing.link.copyFailed'), 'error', 6000);
    }
}

async function regenerate(): Promise<void> {
    isConfirmingRegeneration.value = false;
    await run(async () => {
        url.value = await loadLink(true);
        showToast(t('sharing.link.regenerated'));
    });
}
</script>

<template>
    <button
        type="button"
        :class="prominent ? primaryButtonClass : secondaryButtonClass"
        aria-haspopup="dialog"
        @click="open"
    >
        <AppIcon name="invite" />
        {{ $t('sharing.invite.button') }}
    </button>

    <ModalDialog v-model:open="isOpen" :title="$t(texts.title)">
        <template #title-end>
            <button
                type="button"
                class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                :aria-label="$t('common.close')"
                :title="$t('common.close')"
                @click="isOpen = false"
            >
                <AppIcon name="close" />
            </button>
        </template>
        <p>{{ $t(texts.description) }}</p>
        <p v-if="hasFailed" role="alert" class="mt-3 text-red-600 dark:text-red-400">{{ $t('common.unexpectedError') }}</p>

        <label for="share-url" class="mt-4 block font-medium text-zinc-900 dark:text-zinc-100">
            {{ $t(texts.link) }}
        </label>
        <div class="mt-1 flex flex-col gap-2 sm:flex-row">
            <input
                id="share-url"
                type="text"
                readonly
                :value="url ?? $t('common.loading')"
                class="block w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100"
                @focus="($event.target as HTMLInputElement).select()"
            />
            <button
                type="button"
                autofocus
                :disabled="!url || isBusy"
                :class="[primaryButtonClass, 'shrink-0']"
                @click="copy"
            >
                <AppIcon :name="isCopied ? 'check' : 'copy'" />
                {{ $t('common.copy') }}
            </button>
        </div>

        <div
            v-if="isConfirmingRegeneration"
            class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 px-3 py-2"
        >
            <span class="text-red-800 dark:text-red-300">{{ $t('sharing.link.regenerateWarning') }}</span>
            <span class="flex gap-3">
                <button type="button" class="text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-zinc-100" @click="isConfirmingRegeneration = false">
                    {{ $t('common.cancel') }}
                </button>
                <button type="button" class="font-medium text-red-600 dark:text-red-400 hover:underline" @click="regenerate">{{ $t('sharing.link.regenerateConfirm') }}</button>
            </span>
        </div>
        <button
            v-else
            type="button"
            :disabled="!url || isBusy"
            class="mt-4 inline-flex items-center gap-1.5 text-zinc-600 dark:text-zinc-400 underline hover:text-zinc-900 dark:hover:text-zinc-100 disabled:opacity-60"
            @click="isConfirmingRegeneration = true"
        >
            <AppIcon name="regenerate" />
            {{ $t('sharing.link.regenerate') }}
        </button>
    </ModalDialog>
</template>
