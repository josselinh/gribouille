<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import { currentSiteVersion } from '@/lib/siteVersion';

/**
 * Line telling the language of the content of the version of the site shown, where it matters: what a list shows (the
 * Explorer, the home page, the user's games, a user's page, the preparation of a game) or what a form creates (a group,
 * a collection), as there is no language field and the interface's language may differ.
 */
defineProps<{
    message: 'contentIn.explore' | 'contentIn.games' | 'contentIn.items' | 'contentIn.user' | 'contentIn.ownPage' | 'createdIn.wordGroup' | 'createdIn.groupCollection' | 'createdIn.game';
}>();
</script>

<template>
    <p class="flex items-center gap-1.5 text-sm text-zinc-500 dark:text-zinc-400">
        <AppIcon name="globe" class="shrink-0" />
        <span>{{ $t(`layout.siteVersion.${message}`, { inLanguage: $t(`languages.inLanguage.${currentSiteVersion()}`) }) }}</span>
    </p>
</template>
