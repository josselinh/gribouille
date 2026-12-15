<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { fetchUser, fetchUserGroupCollections, fetchUserWordGroups, type UserProfile } from '@/api/users';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import CardListSection from '@/components/CardListSection.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import LoadError from '@/components/LoadError.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useLoadMoreList } from '@/composables/useLoadMoreList';
import { useBreadcrumb } from '@/lib/breadcrumb';
import { intlLocale } from '@/lib/i18n';
import { currentSiteVersion } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';

/**
 * A user's page: their avatar, public stats, and collections and groups visible to the current user (public and
 * shared), each list growing a page at a time ("Show more"). On their own page, users see what the others see: their
 * public items only.
 */
const route = useRoute();
const auth = useAuthStore();
const { t } = useI18n();

const userId = computed(() => String(route.params.id));
const isOwnPage = computed(() => userId.value === auth.user?.id);

const user = ref<UserProfile | null>(null);
const status = ref<'loading' | 'loaded' | 'not-found' | 'failed'>('loading');
useBreadcrumb(() => user.value?.name);
usePageTitle(() => (status.value === 'not-found' ? t('users.notFound') : user.value?.name));

/** The items in the language of the version of the site. */
const language = computed(() => currentSiteVersion());

async function loadUser(): Promise<void> {
    status.value = 'loading';
    try {
        user.value = await fetchUser(userId.value, language.value);
        status.value = 'loaded';
    } catch (error) {
        status.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

const wordGroups = useLoadMoreList((page) => fetchUserWordGroups(userId.value, language.value, page), [userId, language]);
const groupCollections = useLoadMoreList((page) => fetchUserGroupCollections(userId.value, language.value, page), [userId, language]);

watch([userId, language], loadUser, { immediate: true });

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));

const statCards = computed<{ key: string; icon: IconName; label: string; value: number }[]>(() => {
    if (!user.value) {
        return [];
    }
    const { stats } = user.value;

    return [
        { key: 'groupCollections', icon: 'group-collections', label: t('users.stats.groupCollections'), value: stats.group_collections_count },
        { key: 'wordGroups', icon: 'word-groups', label: t('users.stats.wordGroups'), value: stats.word_groups_count },
        { key: 'playedGames', icon: 'play', label: t('users.stats.playedGames'), value: stats.played_games_count },
        { key: 'organizedGames', icon: 'games', label: t('users.stats.organizedGames'), value: stats.organized_games_count },
    ];
});
</script>

<template>
    <AppLayout>
        <p v-if="status === 'loading'" class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>

        <div v-else-if="status === 'not-found'" class="mt-4">
            <h1 class="text-2xl font-semibold">{{ $t('users.notFound') }}</h1>
        </div>

        <LoadError v-else-if="status === 'failed'" class="mt-4" :message="$t('users.loadFailed')" @retry="loadUser" />

        <template v-else-if="user">
            <div class="mt-2 flex items-center gap-4">
                <UserAvatar :user="user" size="lg" shape="rounded" />
                <div class="min-w-0">
                    <h1 class="truncate text-2xl font-semibold">{{ user.name }}</h1>
                    <SiteVersionNote class="mt-1" :message="isOwnPage ? 'contentIn.ownPage' : 'contentIn.user'" />
                </div>
            </div>

            <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div
                    v-for="stat in statCards"
                    :key="stat.key"
                    class="rounded-xl border border-zinc-200 bg-white px-4 py-3 shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <dt class="flex items-center gap-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                        <AppIcon :name="stat.icon" class="size-3.5!" />
                        {{ stat.label }}
                    </dt>
                    <dd class="mt-1 text-xl font-semibold tabular-nums">
                        {{ numberFormat.format(stat.value) }}
                    </dd>
                </div>
            </dl>

            <div class="mt-8 space-y-12">
                <CardListSection
                    section-id="user-group-collections"
                    plain
                    :title="$t('common.groupCollections')"
                    :result="groupCollections.result.value"
                    :is-loading="groupCollections.isLoading.value"
                    :has-failed="groupCollections.hasFailed.value"
                    :empty-message="$t('users.groupCollections.empty')"
                    empty-icon="collections"
                    :paginated="false"
                    :load-more="{ hasMore: groupCollections.hasMore.value, isLoading: groupCollections.isLoadingMore.value, hasFailed: groupCollections.hasMoreFailed.value }"
                    @retry="groupCollections.reload"
                    @more="groupCollections.loadMore"
                >
                    <template #item="{ item }">
                        <GroupCollectionCard :group-collection="item" />
                    </template>
                </CardListSection>

                <CardListSection
                    section-id="user-word-groups"
                    plain
                    :title="$t('common.wordGroups')"
                    :result="wordGroups.result.value"
                    :is-loading="wordGroups.isLoading.value"
                    :has-failed="wordGroups.hasFailed.value"
                    :empty-message="$t('users.wordGroups.empty')"
                    empty-icon="words"
                    :paginated="false"
                    :load-more="{ hasMore: wordGroups.hasMore.value, isLoading: wordGroups.isLoadingMore.value, hasFailed: wordGroups.hasMoreFailed.value }"
                    @retry="wordGroups.reload"
                    @more="wordGroups.loadMore"
                >
                    <template #item="{ item }">
                        <WordGroupCard :word-group="item" />
                    </template>
                </CardListSection>
            </div>
        </template>
    </AppLayout>
</template>
