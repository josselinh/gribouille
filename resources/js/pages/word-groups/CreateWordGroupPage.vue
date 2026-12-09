<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { createWordGroup } from '@/api/wordGroups';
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
usePageTitle(() => t('wordGroups.create.title'));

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
        const wordGroup = await createWordGroup(data);
        // A new group has no word yet: its edit page lets the user add some right away.
        await router.push({ name: 'word-groups.edit', params: { id: wordGroup.id } });
    });
}

/** A panel like the sections of the edit pages, spanning the width of phones. */
const formClass = `mt-6 space-y-6 ${listPanelClass}`;
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('wordGroups.create.title') }}</h1>
            <SiteVersionNote class="mt-1" message="createdIn.wordGroup" />

            <form
                :class="formClass"
                novalidate
                @submit.prevent="submit"
            >
                <FormField id="name" v-model="form.data.name" :label="$t('wordGroups.fields.name')" :error="form.errors.value.name" required />
                <VisibilityField v-model="form.data.visibility" :error="form.errors.value.visibility" />
                <ContributionsField
                    is-creation
                    v-model="form.data.accepts_contributions"
                    v-model:members-only="form.data.contributions_members_only"
                    :visibility="form.data.visibility"
                    kind="word-groups"
                    :error="form.errors.value.accepts_contributions"
                    :members-only-error="form.errors.value.contributions_members_only"
                />
                <div class="flex justify-end">
                    <button type="submit" :disabled="form.isProcessing.value" :class="primaryButtonClass">{{ $t('wordGroups.create.submit') }}</button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
