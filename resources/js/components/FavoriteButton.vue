<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { setFavorite } from '@/api/favorites';
import { useToasts } from '@/composables/useToasts';
import { itemKey } from '@/lib/i18n';
import type { FavoriteKind } from '@/types/models';

/**
 * Star toggling a group, a collection or a game in the user's favorites. The change is shown at once, confirmed in a
 * notification once saved, and reverted (with an error notification) if the request fails.
 */
const props = defineProps<{
    kind: FavoriteKind | 'games';
    id: string;
    /** The item's name; for a game, its group or collection's. */
    name: string;
    /** For a game: when it starts, which tells it from its group or collection, and from the other games, for screen readers. */
    date?: string;
}>();

const isFavorite = defineModel<boolean>({ required: true });

const emit = defineEmits<{
    /** Emitted once the server confirmed the change. */
    saved: [isFavorite: boolean];
}>();

const { showToast } = useToasts();
const { t } = useI18n();

const isSaving = ref(false);

function savedMessage(isNowFavorite: boolean): string {
    const item = props.kind === 'games' ? 'game' : itemKey(props.kind);

    return t(`favorites.${isNowFavorite ? 'added' : 'removed'}.${item}`, { name: props.name });
}

async function toggle(): Promise<void> {
    if (isSaving.value) {
        return;
    }
    const newValue = !isFavorite.value;
    isFavorite.value = newValue;
    isSaving.value = true;
    try {
        await setFavorite(props.kind, props.id, newValue);
        emit('saved', newValue);
        showToast(savedMessage(newValue));
    } catch {
        isFavorite.value = !newValue;
        showToast(t('favorites.failed'), 'error');
    } finally {
        isSaving.value = false;
    }
}
</script>

<template>
    <button
        type="button"
        class="touch-target rounded-md p-1 text-lg leading-none transition hover:bg-zinc-200/70 dark:hover:bg-zinc-700/60 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
        :class="isFavorite ? 'text-amber-500' : 'text-zinc-400 dark:text-zinc-500 hover:text-zinc-700 dark:hover:text-zinc-300'"
        :aria-pressed="isFavorite"
        :aria-label="
            kind === 'games'
                ? $t(isFavorite ? 'favorites.removeNamedGame' : 'favorites.addNamedGame', { name, date })
                : $t(isFavorite ? 'favorites.removeNamed' : 'favorites.addNamed', { name })
        "
        :title="isFavorite ? $t('favorites.remove') : $t('favorites.add')"
        @click="toggle"
    >
        <span aria-hidden="true">{{ isFavorite ? '★' : '☆' }}</span>
    </button>
</template>
