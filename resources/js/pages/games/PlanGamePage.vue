<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { fetchWordGroupsExport, type PreparedWordGroup } from '@/api/exports';
import AppLayout from '@/components/AppLayout.vue';
import GameForm from '@/components/GameForm.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { preparedWordGroupIds } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { formPanelClass, listPanelHeaderClass } from '@/lib/sections';
import type { Game } from '@/types/models';
import { currentSiteVersion } from '@/lib/siteVersion';

/**
 * Page planning a game prepared on `games.prepare`, in the language of the version of the site, whose address it takes (`?groups=id,id`): it recalls the
 * groups the words come from, with a link back to change them, then asks the date and the details of the game.
 */
const route = useRoute();
const router = useRouter();
const { showToast } = useToasts();
const { t } = useI18n();

usePageTitle(() => t('games.form.title.schedule'));

/** The language of the game: that of the version of the site. */
const language = computed(() => currentSiteVersion());
/** The groups of the address the user can still see, in the language of the game, in their order. */
const wordGroups = ref<PreparedWordGroup[]>([]);
const status = ref<'loading' | 'loaded' | 'failed'>('loading');
const isProcessing = ref(false);

const wordGroupIds = computed(() => wordGroups.value.map((wordGroup) => wordGroup.id));
const wordsCount = computed(() => wordGroups.value.reduce((count, wordGroup) => count + wordGroup.words.length, 0));
const preparationLink = computed(() => ({ name: 'games.prepare', query: route.query }));
const numberFormat = new Intl.NumberFormat(intlLocale());

async function load(): Promise<void> {
    const ids = preparedWordGroupIds(route.query.groups);
    status.value = 'loading';
    try {
        const loaded = ids.length > 0 ? await fetchWordGroupsExport(ids) : [];
        const byId = new Map(loaded.filter((wordGroup) => wordGroup.language === language.value).map((wordGroup) => [wordGroup.id, wordGroup]));
        wordGroups.value = ids.flatMap((id) => byId.get(id) ?? []);
        status.value = 'loaded';
    } catch {
        status.value = 'failed';
    }
}

onMounted(load);
/** Another version of the site (footer) keeps the groups of its language only. */
watch(language, load);

async function onPlanned(game: Game): Promise<void> {
    await router.push({ name: 'games.show', params: { id: game.id } });
    showToast(t('games.form.scheduled'));
}
</script>

<template>
    <AppLayout>
        <h1 class="mt-2 text-2xl font-semibold">{{ $t('games.form.title.schedule') }}</h1>
        <p class="mt-1 text-zinc-600 dark:text-zinc-400">{{ $t('games.plan.description') }}</p>

        <p v-if="status === 'loading'" class="mt-6 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
        <p v-else-if="status === 'failed'" role="alert" class="mt-6 text-sm text-red-600 dark:text-red-400">
            {{ $t('games.plan.loadFailed') }}
            <button type="button" class="underline" @click="load">{{ $t('common.retry') }}</button>
        </p>
        <div v-else-if="wordGroups.length === 0" class="mt-6">
            <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.plan.empty') }}</p>
            <RouterLink :to="preparationLink" :class="[primaryButtonClass, 'mt-4']">{{ $t('games.plan.prepare') }}</RouterLink>
        </div>
        <template v-else>
            <section class="mt-6" :class="formPanelClass" aria-labelledby="plan-content-title">
                <div :class="[listPanelHeaderClass, 'flex flex-wrap items-baseline justify-between gap-2']">
                    <h2 id="plan-content-title" class="text-lg font-semibold">{{ $t('games.plan.content') }}</h2>
                    <RouterLink :to="preparationLink" class="text-sm font-medium text-brand-700 dark:text-brand-300 hover:underline">
                        {{ $t('games.plan.change') }}
                    </RouterLink>
                </div>
                <p class="mt-4 text-sm">
                    <span class="font-medium">{{ $t(`languages.names.${language}`) }}</span>
                    <span class="text-zinc-500 dark:text-zinc-400">
                        · {{ $t('games.prepare.selected', { n: wordGroups.length }, wordGroups.length) }}
                        · {{ $t('games.prepare.wordsCount', { n: numberFormat.format(wordsCount) }, wordsCount) }}
                    </span>
                </p>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ wordGroups.map((wordGroup) => wordGroup.name).join(', ') }}</p>
            </section>

            <section class="mt-6" :class="formPanelClass" aria-labelledby="plan-form-title">
                <div :class="listPanelHeaderClass">
                    <h2 id="plan-form-title" class="text-lg font-semibold">{{ $t('games.plan.details') }}</h2>
                </div>
                <GameForm
                    v-model:processing="isProcessing"
                    class="mt-4 text-sm"
                    form-id="plan-game-form"
                    :preparation="{ language, wordGroupIds }"
                    @saved="onPlanned"
                />
            </section>

            <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <RouterLink :to="preparationLink" :class="secondaryButtonClass">{{ $t('common.cancel') }}</RouterLink>
                <button type="submit" form="plan-game-form" :disabled="isProcessing" :class="primaryButtonClass">
                    {{ isProcessing ? $t('games.form.processing') : $t('games.form.submit.schedule') }}
                </button>
            </div>
        </template>
    </AppLayout>
</template>
