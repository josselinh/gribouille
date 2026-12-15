<script setup lang="ts">
import { computed, ref, watch } from 'vue';

/**
 * Displays a user's profile picture (`avatar_url`, e.g. from Google) when available and loadable, or falls back to a
 * deterministic coloured initials badge based on the user's id and name.
 */
export interface AvatarUser {
    id: string;
    name: string;
    avatar_url?: string | null;
}

export type AvatarSize = 'xs' | 'sm' | 'md' | 'lg';

const AVATAR_TONES = [
    'bg-brand-100 text-brand-800 dark:bg-brand-900/70 dark:text-brand-200',
    'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/70 dark:text-emerald-200',
    'bg-amber-100 text-amber-800 dark:bg-amber-900/70 dark:text-amber-200',
    'bg-rose-100 text-rose-800 dark:bg-rose-900/70 dark:text-rose-200',
    'bg-violet-100 text-violet-800 dark:bg-violet-900/70 dark:text-violet-200',
    'bg-sky-100 text-sky-800 dark:bg-sky-900/70 dark:text-sky-200',
] as const;

const SIZE_CLASSES: Record<AvatarSize, string> = {
    xs: 'size-5 text-[10px]',
    sm: 'size-7 text-xs',
    md: 'size-9 text-sm',
    lg: 'size-14 text-lg',
};

const props = withDefaults(
    defineProps<{
        user: AvatarUser;
        size?: AvatarSize;
        shape?: 'circle' | 'rounded';
    }>(),
    {
        size: 'sm',
        shape: 'circle',
    },
);

const isLoadable = ref(true);
watch(
    () => props.user.avatar_url,
    () => {
        isLoadable.value = true;
    },
);

const avatarUrl = computed(() => (isLoadable.value ? props.user.avatar_url : null) ?? null);

const initials = computed(() => {
    const parts = props.user.name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) {
        return '?';
    }
    if (parts.length === 1) {
        return parts[0]!.slice(0, 2).toUpperCase();
    }

    return `${parts[0]![0]}${parts[parts.length - 1]![0]}`.toUpperCase();
});

const toneClass = computed(() => {
    const seed = props.user.id;
    let hash = 0;
    for (let index = 0; index < seed.length; index++) {
        hash = (hash * 31 + seed.charCodeAt(index)) | 0;
    }

    return AVATAR_TONES[Math.abs(hash) % AVATAR_TONES.length]!;
});

const shapeClass = computed(() => (props.shape === 'rounded' ? 'rounded-2xl' : 'rounded-full'));
</script>

<template>
    <img
        v-if="avatarUrl"
        :src="avatarUrl"
        alt=""
        referrerpolicy="no-referrer"
        class="shrink-0 object-cover select-none"
        :class="[SIZE_CLASSES[size], shapeClass]"
        @error="isLoadable = false"
    />
    <span
        v-else
        aria-hidden="true"
        class="flex shrink-0 items-center justify-center font-semibold tracking-tight select-none"
        :class="[SIZE_CLASSES[size], shapeClass, toneClass]"
    >
        {{ initials }}
    </span>
</template>
