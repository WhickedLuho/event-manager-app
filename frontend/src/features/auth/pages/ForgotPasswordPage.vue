<template>
  <v-card class="w-100" title="Forgot password" subtitle="Password reset is implemented in step 3">
    <v-card-text>
      <v-text-field label="Email" type="email" disabled />
      <v-btn block color="primary" disabled>Send reset link</v-btn>
      <router-link to="/login" class="d-block mt-4">Back to sign in</router-link>
    </v-card-text>
  </v-card>
</template>
