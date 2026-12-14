<script setup lang="ts">
/** The blue bar of both apps: the title, the navigation (default slot) and what goes on the right. */
defineProps<{ title: string }>()
</script>

<template>
  <header class="bar">
    <strong>{{ title }}</strong>
    <slot />
    <span class="spacer" />
    <slot name="right" />
  </header>
</template>
