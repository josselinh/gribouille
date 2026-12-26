<script setup lang="ts">
import { currentStyle } from '@/lib/theme';
import type { GameMode } from '@/types/models';

/**
 * Square rounded icon representing one of Gribouille's three game modes.
 * All three draw inline SVGs that follow the active `brand-*` palette.
 */
defineProps<{
    mode: GameMode;
}>();
</script>

<template>
    <span class="relative inline-flex shrink-0 aspect-square overflow-hidden rounded-[22%] select-none" aria-hidden="true">
        <span
            class="flex size-full items-center justify-center bg-gradient-to-br from-brand-500 to-brand-700"
            :class="{ grayscale: mode === 'guessing' && currentStyle() === 'sober' }"
        >
            <!-- Draw & guess: easel with a white canvas, sun and scribbled stroke. -->
            <svg v-if="mode === 'guessing'" viewBox="0 0 512 512" class="size-full">
                <path d="M196 352l-40 92M316 352l40 92M256 352v72" fill="none" stroke="#fde68a" stroke-width="28" stroke-linecap="round" />
                <rect x="96" y="92" width="320" height="260" rx="28" fill="#ffffff" />
                <circle cx="336" cy="166" r="34" fill="#facc15" />
                <path
                    d="M134 302c34-62 72-70 102-32s62 26 92-16 46-18 54 2"
                    fill="none"
                    stroke="var(--color-brand-600)"
                    stroke-width="28"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </svg>

            <!-- Telephone: drawing bubble flowing into a description bubble. -->
            <svg v-else-if="mode === 'telephone'" viewBox="0 0 512 512" class="size-full">
                <!-- Drawing card (top-left) -->
                <rect x="72" y="84" width="218" height="176" rx="30" fill="#ffffff" />
                <circle cx="222" cy="140" r="22" fill="#facc15" />
                <path
                    d="M104 218c26-44 54-46 74-20s44 18 68-14"
                    fill="none"
                    stroke="var(--color-brand-600)"
                    stroke-width="22"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />

                <!-- Connecting curved arrow -->
                <path
                    d="M318 148c50 0 74 28 74 72v18"
                    fill="none"
                    stroke="#fde68a"
                    stroke-width="24"
                    stroke-linecap="round"
                />
                <path
                    d="M358 214l34 38 34-38"
                    fill="none"
                    stroke="#fde68a"
                    stroke-width="24"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />

                <!-- Speech / description bubble (bottom-right) -->
                <rect x="202" y="276" width="238" height="148" rx="30" fill="#ffffff" />
                <path d="M250 416l-28 40 64-32Z" fill="#ffffff" />
                <path
                    d="M250 330h140M250 374h96"
                    fill="none"
                    stroke="var(--color-brand-600)"
                    stroke-width="22"
                    stroke-linecap="round"
                />
            </svg>

            <!-- Impostor: shared canvas stroke with one suspicious color inspected by a magnifying glass. -->
            <svg v-else-if="mode === 'impostor'" viewBox="0 0 512 512" class="size-full">
                <!-- Shared canvas -->
                <rect x="76" y="102" width="330" height="270" rx="32" fill="#ffffff" />
                <!-- Normal continuous stroke -->
                <path
                    d="M122 276c26-64 62-78 96-30"
                    fill="none"
                    stroke="var(--color-brand-600)"
                    stroke-width="26"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <!-- Suspicious impostor segment -->
                <path
                    d="M218 246c28 38 56 36 86-18s34-46 56-22"
                    fill="none"
                    stroke="#ef4444"
                    stroke-width="26"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />

                <!-- Magnifying glass inspecting the suspicious segment -->
                <circle cx="300" cy="252" r="76" fill="#fef3c7" fill-opacity="0.32" stroke="#fde68a" stroke-width="26" />
                <circle cx="300" cy="252" r="56" fill="none" stroke="#ffffff" stroke-opacity="0.65" stroke-width="8" />
                <path d="M356 312l72 72" fill="none" stroke="#fde68a" stroke-width="32" stroke-linecap="round" />
            </svg>

            <!-- Intercept: two opposing clue cards connected by an intercept target ring. -->
            <svg v-else-if="mode === 'intercept'" viewBox="0 0 512 512" class="size-full">
                <!-- Left clue card -->
                <rect x="64" y="106" width="176" height="260" rx="28" fill="#ffffff" />
                <path
                    d="M100 176h104M100 228h88M100 280h96"
                    fill="none"
                    stroke="var(--color-brand-600)"
                    stroke-width="22"
                    stroke-linecap="round"
                />

                <!-- Right clue card -->
                <rect x="272" y="146" width="176" height="260" rx="28" fill="#ffffff" />
                <path
                    d="M308 216h104M308 268h78M308 320h92"
                    fill="none"
                    stroke="var(--color-brand-600)"
                    stroke-width="22"
                    stroke-linecap="round"
                />

                <!-- Intercept radar/target emblem in center -->
                <circle cx="256" cy="256" r="68" fill="#fef3c7" fill-opacity="0.45" stroke="#fde68a" stroke-width="22" />
                <path d="M226 256l20 20 40-44" fill="none" stroke="#b45309" stroke-width="22" stroke-linecap="round" stroke-linejoin="round" />
            </svg>

            <!-- Chameleon: 3x3 word grid with one camouflaged eye cell. -->
            <svg v-else-if="mode === 'chameleon'" viewBox="0 0 512 512" class="size-full">
                <rect x="84" y="84" width="100" height="100" rx="20" fill="#ffffff" />
                <rect x="206" y="84" width="100" height="100" rx="20" fill="#ffffff" />
                <rect x="328" y="84" width="100" height="100" rx="20" fill="#ffffff" />
                <rect x="84" y="206" width="100" height="100" rx="20" fill="#ffffff" />
                <rect x="206" y="206" width="100" height="100" rx="20" fill="#fde68a" />
                <circle cx="256" cy="256" r="26" fill="var(--color-brand-700)" />
                <circle cx="264" cy="248" r="8" fill="#ffffff" />
                <rect x="328" y="206" width="100" height="100" rx="20" fill="#ffffff" />
                <rect x="84" y="328" width="100" height="100" rx="20" fill="#ffffff" />
                <rect x="206" y="328" width="100" height="100" rx="20" fill="#ffffff" />
                <rect x="328" y="328" width="100" height="100" rx="20" fill="#ffffff" />
            </svg>

            <!-- Codenames: spy key card with blue, red, neutral and assassin tiles. -->
            <svg v-else viewBox="0 0 512 512" class="size-full">
                <rect x="76" y="76" width="360" height="360" rx="36" fill="#ffffff" />
                <rect x="108" y="108" width="90" height="90" rx="14" fill="#2563eb" />
                <rect x="211" y="108" width="90" height="90" rx="14" fill="#e5e7eb" />
                <rect x="314" y="108" width="90" height="90" rx="14" fill="#e11d48" />
                <rect x="108" y="211" width="90" height="90" rx="14" fill="#e11d48" />
                <rect x="211" y="211" width="90" height="90" rx="14" fill="#18181b" />
                <path d="M238 238l36 36M274 238l-36 36" stroke="#fde68a" stroke-width="14" stroke-linecap="round" />
                <rect x="314" y="211" width="90" height="90" rx="14" fill="#2563eb" />
                <rect x="108" y="314" width="90" height="90" rx="14" fill="#e5e7eb" />
                <rect x="211" y="314" width="90" height="90" rx="14" fill="#2563eb" />
                <rect x="314" y="314" width="90" height="90" rx="14" fill="#e11d48" />
            </svg>
        </span>
    </span>
</template>
