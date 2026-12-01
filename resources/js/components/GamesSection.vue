<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { fetchGames } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import CardListSection from '@/components/CardListSection.vue';
import GameCard from '@/components/GameCard.vue';
import GameFormDialog from '@/components/GameFormDialog.vue';
import { useToasts } from '@/composables/useToasts';
import { usePaginatedList } from '@/composables/usePaginatedList';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import type { FavoriteKind, Game } from '@/types/models';

/**
 * The games of a group or collection, on its page: those to come (ongoing, suspended and cancelled ones included),
 * with "Plan a game" for whoever may plan one, then the past ones, when there are some. Each list has its page in the
 * URL (`games_page`, `past_games_page`). Planning a game opens its page.
 */
const props = defineProps<{
    kind: FavoriteKind;
    id: string;
    canSchedule: boolean;
}>();

const router = useRouter();
const { showToast } = useToasts();
const { t } = useI18n();

const resource = computed(() => ({ kind: props.kind, id: props.id }));
const upcoming = usePaginatedList((page) => fetchGames({ resource: resource.value, when: 'upcoming', page }), 'games_page', [resource]);
const past = usePaginatedList((page) => fetchGames({ resource: resource.value, when: 'past', page }), 'past_games_page', [resource]);

const isScheduling = ref(false);

async function onScheduled(game: Game): Promise<void> {
    await router.push({ name: 'games.show', params: { id: game.id } });
    showToast(t('games.form.scheduled'));
}
</script>

<template>
    <div class="space-y-8">
        <CardListSection
            section-id="games"
            :title="$t('games.section.title')"
            :result="upcoming.result.value"
            :is-loading="upcoming.isLoading.value"
            :has-failed="upcoming.hasFailed.value"
            :empty-message="$t('games.section.empty')"
            :paginated="true"
            page-param="games_page"
            @retry="upcoming.reload"
        >
            <template v-if="canSchedule" #actions>
                <button
                    type="button"
                    :class="upcoming.result.value?.meta.total ? secondaryButtonClass : primaryButtonClass"
                    aria-haspopup="dialog"
                    @click="isScheduling = true"
                >
                    <AppIcon name="calendar" />
                    {{ $t('games.section.schedule') }}
                </button>
            </template>
            <template #item="{ item }">
                <GameCard :game="item" />
            </template>
        </CardListSection>

        <CardListSection
            v-if="past.result.value?.meta.total"
            section-id="past-games"
            :title="$t('games.section.past')"
            :result="past.result.value"
            :is-loading="past.isLoading.value"
            :has-failed="past.hasFailed.value"
            :paginated="true"
            page-param="past_games_page"
            @retry="past.reload"
        >
            <template #item="{ item }">
                <GameCard :game="item" />
            </template>
        </CardListSection>

        <GameFormDialog v-if="canSchedule" v-model:open="isScheduling" :resource="resource" @saved="onScheduled" />
    </div>
</template>
