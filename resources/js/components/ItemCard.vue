<script setup lang="ts">
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import CardMeta from '@/components/CardMeta.vue';
import CountBadge from '@/components/CountBadge.vue';
import ContributionsBadge from '@/components/ContributionsBadge.vue';
import VisibilityBadge from '@/components/VisibilityBadge.vue';
import type { FavoriteKind, User, Visibility } from '@/types/models';

/**
 * Card of a group or a collection, in the order of an item's page title: the title in a tinted header (next to the
 * favorite star), the badges with the count (`CountBadge`, after the icon of the card's type) first, then "Created by X" and "Updated
 * 3 days ago" (`CardMeta`), and an optional `footer` slot describing the item's place in its context (who
 * added a group to a collection), separated from what describes the item itself. In a card grid, these four parts
 * are the rows of a subgrid (`cardGridItemClass` from `@/lib/cards` on the `<li>`), so that they line up across the
 * cards of a grid row even when badges or footers take two lines. The footer keeps the right column free, under the
 * favorite star, for a selection checkbox laid over the card. The title's link is stretched over the whole card, so
 * that the card is clickable while other links (the creator's name, the footer's) and the favorite star stay
 * usable on top of it. Without `to`, the card is picked instead of opened (in a dialog choosing items): the title is a
 * button stretched the same way, emitting `pick`; with `isPicked`, it is a toggle, and the picked card is outlined.
 */
withDefaults(defineProps<{
    kind: FavoriteKind;
    to?: RouteLocationRaw;
    /** Picked or not, for a card picked as a toggle (without `to`); left out for a card whose picking opens it. */
    isPicked?: boolean;
    name: string;
    visibility: Visibility;
    acceptsContributions: boolean;
    /** Public and open to its members only. */
    contributionsMembersOnly: boolean;
    creator?: Pick<User, 'id' | 'name'>;
    /** Counted items, e.g. "42 words". */
    countLabel?: string;
    updatedAt: string | null;
}>(), {
    to: undefined,
    /* Absent rather than false, so that a card whose picking opens it is not announced as an unpressed toggle. */
    isPicked: undefined,
    creator: undefined,
    countLabel: undefined,
});

defineEmits<{
    /** The card without `to` was clicked. */
    pick: [];
}>();
</script>

<template>
    <div class="relative row-span-4 grid grid-rows-subgrid">
        <article
            class="relative row-span-4 grid grid-rows-subgrid overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs transition-[border-color,box-shadow] hover:border-brand-300 dark:hover:border-brand-700 hover:shadow-sm has-[h3_a:focus-visible]:outline-2 has-[h3_a:focus-visible]:outline-brand-600 dark:has-[h3_a:focus-visible]:outline-brand-400 has-[h3_button:focus-visible]:outline-2 has-[h3_button:focus-visible]:outline-brand-600 dark:has-[h3_button:focus-visible]:outline-brand-400"
            :class="isPicked && 'border-brand-500! dark:border-brand-400! ring-2 ring-brand-500 dark:ring-brand-400'"
        >
            <!-- `card-strip`: tinted in turn by the "Colourful" style (app.css). -->
            <header class="card-strip flex min-w-0 items-center gap-2 border-b border-zinc-200 dark:border-zinc-800 bg-zinc-100 dark:bg-zinc-800/70 py-3 pr-12 pl-4">
                <h3 class="min-w-0 truncate font-medium" :title="name">
                    <RouterLink v-if="to" :to="to" class="after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none">
                        {{ name }}
                    </RouterLink>
                    <button
                        v-else
                        type="button"
                        class="cursor-pointer text-left after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none"
                        :aria-pressed="isPicked"
                        @click="$emit('pick')"
                    >
                        {{ name }}
                    </button>
                </h3>
            </header>
            <div class="flex flex-wrap content-start items-center gap-1.5 px-4 pt-3">
                <CountBadge v-if="countLabel" :label="countLabel" :icon="kind" />
                <VisibilityBadge :visibility="visibility" />
                <ContributionsBadge v-if="acceptsContributions" :members-only="contributionsMembersOnly" />
            </div>
            <div class="px-4 pt-2" :class="$slots.footer ? 'pb-3' : 'pb-4'">
                <CardMeta :kind="kind" :creator="creator" :updated-at="updatedAt" />
            </div>
            <div
                v-if="$slots.footer"
                class="border-t border-zinc-100 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800/40 py-2.5 pr-12 pl-4 text-sm text-zinc-500 dark:text-zinc-400"
            >
                <slot name="footer" />
            </div>
        </article>
        <div class="absolute top-3 right-3 z-10">
            <slot name="favorite" />
        </div>
    </div>
</template>
