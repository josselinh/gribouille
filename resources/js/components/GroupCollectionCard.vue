<script setup lang="ts">
import FavoriteButton from '@/components/FavoriteButton.vue';
import ItemCard from '@/components/ItemCard.vue';
import { restrictsContributionsToMembers } from '@/lib/contributions';
import type { GroupCollection } from '@/types/models';

/**
 * Card of a collection, opening its page; `pickable` (a dialog choosing groups or a collection) emits `pick` instead,
 * as a toggle picked or not when `isPicked` is given.
 */
const props = withDefaults(
    defineProps<{
        groupCollection: GroupCollection;
        pickable?: boolean;
        isPicked?: boolean;
    }>(),
    { pickable: false, isPicked: undefined },
);

const emit = defineEmits<{
    /** The favorite star was toggled and the server confirmed it. */
    favoriteSaved: [isFavorite: boolean];
    pick: [];
}>();

function updateFavorite(isFavorite: boolean): void {
    // The card's parent owns the data; it is kept in sync here so that the star reflects the change at once.
    props.groupCollection.is_favorite = isFavorite;
}
</script>

<template>
    <ItemCard
        kind="group-collections"
        :to="pickable ? undefined : { name: 'group-collections.show', params: { id: groupCollection.id } }"
        :is-picked="pickable ? isPicked : undefined"
        :name="groupCollection.name"
        :visibility="groupCollection.visibility"
        :accepts-contributions="groupCollection.accepts_contributions"
        :contributions-members-only="restrictsContributionsToMembers(groupCollection)"
        :creator="groupCollection.creator"
        :count-label="groupCollection.word_groups_count === undefined ? undefined : $t('wordGroups.count', groupCollection.word_groups_count)"
        :updated-at="groupCollection.updated_at"
        @pick="emit('pick')"
    >
        <template v-if="$slots.footer" #footer>
            <slot name="footer" />
        </template>
        <template v-if="groupCollection.is_favorite !== undefined" #favorite>
            <FavoriteButton
                kind="group-collections"
                :id="groupCollection.id"
                :name="groupCollection.name"
                :model-value="groupCollection.is_favorite"
                @update:model-value="updateFavorite"
                @saved="emit('favoriteSaved', $event)"
            />
        </template>
    </ItemCard>
</template>
