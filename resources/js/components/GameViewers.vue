<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { fetchGameViewers, revokeGameViewer } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import LoadError from '@/components/LoadError.vue';
import RelativeTime from '@/components/RelativeTime.vue';
import UserLink from '@/components/UserLink.vue';
import { useToasts } from '@/composables/useToasts';
import type { GameViewer } from '@/types/models';

/**
 * The share list of a private game, for its organizer, before or after it is played: the users who see it, players or
 * not, each one taken away from it once confirmed in `ConfirmDialog` (a player of a game not over yet is also
 * unregistered). Its players join it when the game becomes private.
 */
const props = defineProps<{
    gameId: string;
    /** Whether the game is over: revoking a player then keeps their registration. */
    isOver: boolean;
}>();

const { showToast } = useToasts();
const { t } = useI18n();

const viewers = ref<GameViewer[] | null>(null);
const hasFailed = ref(false);

async function load(): Promise<void> {
    hasFailed.value = false;
    try {
        viewers.value = await fetchGameViewers(props.gameId);
    } catch {
        hasFailed.value = true;
    }
}

watch(() => props.gameId, load, { immediate: true });

/** The viewer whose access is being confirmed for removal. */
const viewerBeingRevoked = ref<GameViewer | null>(null);
const isRevoking = ref(false);
const revokeError = ref<string | null>(null);

const isConfirmingRevocation = computed({
    get: () => viewerBeingRevoked.value !== null,
    set: (isOpen: boolean) => {
        if (!isOpen) {
            viewerBeingRevoked.value = null;
        }
    },
});

function confirmRevocation(viewer: GameViewer): void {
    revokeError.value = null;
    viewerBeingRevoked.value = viewer;
}

async function revoke(): Promise<void> {
    const viewer = viewerBeingRevoked.value;
    if (!viewer) {
        return;
    }
    isRevoking.value = true;
    revokeError.value = null;
    try {
        await revokeGameViewer(props.gameId, viewer.id);
        viewerBeingRevoked.value = null;
        showToast(t('games.share.viewers.revoked', { name: viewer.name }));
        await load();
    } catch {
        revokeError.value = t('common.unexpectedError');
    } finally {
        isRevoking.value = false;
    }
}
</script>

<template>
    <section class="mt-6" aria-labelledby="game-viewers-heading">
        <LoadError v-if="hasFailed" :message="$t('games.share.viewers.loadFailed')" @retry="load" />

        <template v-else-if="viewers">
            <h3 id="game-viewers-heading" class="font-semibold">
                {{ $t('games.share.viewers.title') }}
                <span class="font-normal text-zinc-500 dark:text-zinc-400">({{ viewers.length }})</span>
            </h3>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ viewers.length === 0 ? $t('games.share.viewers.none') : $t('games.share.viewers.help') }}
            </p>
            <ul v-if="viewers.length > 0" class="mt-3 divide-y divide-zinc-100 dark:divide-zinc-800 rounded-xl border border-zinc-200 dark:border-zinc-800">
                <li v-for="viewer in viewers" :key="viewer.id" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                    <div>
                        <p class="font-medium"><UserLink :user="viewer" /></p>
                        <p v-if="viewer.granted_at" class="text-zinc-500 dark:text-zinc-400">
                            <i18n-t keypath="sharing.management.since" scope="global">
                                <template #date><RelativeTime :date="viewer.granted_at" /></template>
                            </i18n-t>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="-m-1.5 rounded-lg p-1.5 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 hover:text-red-800 dark:hover:text-red-300"
                        aria-haspopup="dialog"
                        :aria-label="$t('sharing.revoke.memberLabel', { name: viewer.name })"
                        :title="$t('sharing.revoke.memberLabel', { name: viewer.name })"
                        @click="confirmRevocation(viewer)"
                    >
                        <AppIcon name="delete" />
                    </button>
                </li>
            </ul>
        </template>

        <ConfirmDialog
            v-model:open="isConfirmingRevocation"
            :title="$t('games.share.viewers.confirmTitle')"
            :message="$t(isOver ? 'games.share.viewers.confirmMessage' : 'games.share.viewers.confirmMessageToCome', { name: viewerBeingRevoked?.name ?? '' })"
            :confirm-label="$t('sharing.revoke.button')"
            :processing-label="$t('sharing.revoke.processing')"
            :is-processing="isRevoking"
            :error="revokeError"
            @confirm="revoke"
        />

    </section>
</template>
