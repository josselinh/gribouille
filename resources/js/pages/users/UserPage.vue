<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { fetchUser, fetchUserGroupCollections, fetchUserWordGroups } from '@/api/users';
import AppLayout from '@/components/AppLayout.vue';
import CardListSection from '@/components/CardListSection.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import LoadError from '@/components/LoadError.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useLoadMoreList } from '@/composables/useLoadMoreList';
import { useBreadcrumb } from '@/lib/breadcrumb';
import { currentSiteVersion } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';
import type { User } from '@/types/models';

/**
 * A user's page: their collections and groups visible to the current user (public and shared), each list growing a
 * page at a time ("Show more"). On their own page, users see what the others see: their public items only.
 */
const route = useRoute();
const auth = useAuthStore();
const { t } = useI18n();

const userId = computed(() => String(route.params.id));
const isOwnPage = computed(() => userId.value === auth.user?.id);

const user = ref<Pick<User, 'id' | 'name'> | null>(null);
const status = ref<'loading' | 'loaded' | 'not-found' | 'failed'>('loading');
useBreadcrumb(() => user.value?.name);
usePageTitle(() => (status.value === 'not-found' ? t('users.notFound') : user.value?.name));

async function loadUser(): Promise<void> {
    status.value = 'loading';
    try {
        user.value = await fetchUser(userId.value);
        status.value = 'loaded';
    } catch (error) {
        status.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

/** The items in the language of the version of the site. */
const language = computed(() => currentSiteVersion());
const wordGroups = useLoadMoreList((page) => fetchUserWordGroups(userId.value, language.value, page), [userId, language]);
const groupCollections = useLoadMoreList((page) => fetchUserGroupCollections(userId.value, language.value, page), [userId, language]);

watch(userId, loadUser, { immediate: true });
</script>

<template>
    <AppLayout>
        <p v-if="status === 'loading'" class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>

        <div v-else-if="status === 'not-found'" class="mt-4">
            <h1 class="text-2xl font-semibold">{{ $t('users.notFound') }}</h1>
        </div>

        <LoadError v-else-if="status === 'failed'" class="mt-4" :message="$t('users.loadFailed')" @retry="loadUser" />

        <template v-else-if="user">
            <h1 class="mt-2 text-2xl font-semibold">{{ user.name }}</h1>
            <SiteVersionNote class="mt-1" :message="isOwnPage ? 'contentIn.ownPage' : 'contentIn.user'" />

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
