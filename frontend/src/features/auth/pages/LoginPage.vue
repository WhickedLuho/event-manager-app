<script setup lang="ts">
import ApiStatus from '@/shared/components/ApiStatus.vue'
</script>

<template>
  <v-card class="w-100" title="Sign in" subtitle="Login is implemented in step 3">
    <v-card-text>
      <v-text-field label="Email" type="email" disabled />
      <v-text-field label="Password" type="password" disabled />
      <v-btn block color="primary" disabled>Sign in</v-btn>
      <div class="d-flex justify-space-between align-center mt-4">
        <router-link to="/forgot-password">Forgot password?</router-link>
        <ApiStatus />
      </div>
    </v-card-text>
  </v-card>
</template>
