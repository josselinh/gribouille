<script setup lang="ts">
/**
 * Grey rounded shape standing for content being loaded (a line of text, a badge, a button), pulsing gently unless the
 * user asked for reduced motion. Its size comes from the classes given to it. Hidden from screen readers: the skeleton
 * around it announces the loading once.
 */
</script>

<template>
    <span aria-hidden="true" class="block animate-pulse rounded-md bg-zinc-200 motion-reduce:animate-none dark:bg-zinc-800"></span>
</template>
