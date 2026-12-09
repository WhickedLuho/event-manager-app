<script setup lang="ts">
defineProps<{ title: string; step: string }>()
</script>

<template>
  <v-card :title="title" :subtitle="`Implemented in ${step}`" variant="outlined">
    <v-card-text>
      <slot>This page is a placeholder of the base stack.</slot>
    </v-card-text>
  </v-card>
</template>
