<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { createGroupCollection } from '@/api/groupCollections';
import AppLayout from '@/components/AppLayout.vue';
import ContributionsField from '@/components/ContributionsField.vue';
import FormField from '@/components/FormField.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import VisibilityField from '@/components/VisibilityField.vue';
import { useForm } from '@/composables/useForm';
import { usePageTitle } from '@/composables/usePageTitle';
import { primaryButtonClass } from '@/lib/buttons';
import { listPanelClass } from '@/lib/sections';
import { currentSiteVersion } from '@/lib/siteVersion';
import type { Visibility } from '@/types/models';

const { t } = useI18n();
usePageTitle(() => t('groupCollections.create.title'));

/** Creates an empty collection; its groups are added afterwards, on its page. */
const router = useRouter();

const form = useForm({
    name: '',
    /** The language of the version of the site, the only one its page will exist in. */
    language: currentSiteVersion(),
    visibility: 'private' as Visibility,
    accepts_contributions: false,
    contributions_members_only: false,
});

async function submit(): Promise<void> {
    await form.submit(async (data) => {
        const groupCollection = await createGroupCollection(data);
        // A new collection is empty: its edit page lets the user add groups right away.
        await router.push({ name: 'group-collections.edit', params: { id: groupCollection.id } });
    });
}

/** A panel like the sections of the edit pages, spanning the width of phones. */
const formClass = `mt-6 space-y-6 ${listPanelClass}`;
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('groupCollections.create.title') }}</h1>
            <SiteVersionNote class="mt-1" message="createdIn.groupCollection" />

            <form
                :class="formClass"
                novalidate
                @submit.prevent="submit"
            >
                <FormField
                    id="name"
                    v-model="form.data.name"
                    :label="$t('groupCollections.fields.name')"
                    :error="form.errors.value.name"
                    required
                />
                <VisibilityField v-model="form.data.visibility" :error="form.errors.value.visibility" />
                <ContributionsField
                    is-creation
                    v-model="form.data.accepts_contributions"
                    v-model:members-only="form.data.contributions_members_only"
                    :visibility="form.data.visibility"
                    kind="group-collections"
                    :error="form.errors.value.accepts_contributions"
                    :members-only-error="form.errors.value.contributions_members_only"
                />
                <div class="flex justify-end">
                    <button type="submit" :disabled="form.isProcessing.value" :class="primaryButtonClass">{{ $t('groupCollections.create.submit') }}</button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
