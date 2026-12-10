<script setup lang="ts">
import { ref } from 'vue'
import { session, startSession, updateUser } from '@/features/auth/session'
import { fieldError, toApiError, type ApiError } from '@/shared/api/errors'
import { mfaApi, type MfaSetup } from '../api'
import MfaChallengeDialog from './MfaChallengeDialog.vue'
import RecoveryCodesDialog from './RecoveryCodesDialog.vue'

const pending = ref<MfaSetup | null>(null)
const code = ref('')
const loading = ref(false)
const error = ref<ApiError | null>(null)
const notice = ref<string | null>(null)

const recoveryCodes = ref<string[]>([])
const showCodes = ref(false)
const disableOpen = ref(false)
const regenerateOpen = ref(false)

async function run(action: () => Promise<void>): Promise<void> {
  loading.value = true
  error.value = null
  notice.value = null
  try {
    await action()
  } catch (e) {
    error.value = toApiError(e)
  } finally {
    loading.value = false
  }
}

function startSetup(): void {
  void run(async () => {
    pending.value = await mfaApi.setup()
    code.value = ''
  })
}

function confirm(): void {
  void run(async () => {
    showRecoveryCodes(await mfaApi.confirm(code.value))
    pending.value = null
    if (session.user) updateUser({ ...session.user, mfa_enabled: true })
    notice.value = 'Two-factor authentication is on.'
  })
}

function showRecoveryCodes(codes: string[]): void {
  recoveryCodes.value = codes
  showCodes.value = true
}

async function disable(currentPassword: string, challengeCode: string): Promise<void> {
  // The backend ends every other session and returns fresh tokens for this one.
  startSession(await mfaApi.disable(currentPassword, challengeCode))
  notice.value = 'Two-factor authentication is off. Other sessions have been signed out.'
}

async function regenerate(currentPassword: string, challengeCode: string): Promise<void> {
  showRecoveryCodes(await mfaApi.regenerateRecoveryCodes(currentPassword, challengeCode))
  notice.value = 'New recovery codes created. The old ones no longer work.'
}
</script>

<template>
  <v-card title="Two-factor authentication" variant="outlined">
    <template #append>
      <v-chip
        :color="session.user?.mfa_enabled ? 'success' : undefined"
        size="small"
        data-test="mfa-status"
      >
        {{ session.user?.mfa_enabled ? 'On' : 'Off' }}
      </v-chip>
    </template>

    <v-card-text>
      <v-alert v-if="notice" type="success" variant="tonal" class="mb-4">{{ notice }}</v-alert>
      <v-alert v-if="error && !error.errors" type="error" variant="tonal" class="mb-4">
        {{ error.message }}
      </v-alert>

      <template v-if="session.user?.mfa_enabled">
        <p class="mb-4">Signing in needs a code from your authenticator app.</p>
        <div class="d-flex flex-wrap ga-2">
          <v-btn variant="tonal" @click="regenerateOpen = true">New recovery codes</v-btn>
          <v-btn variant="tonal" color="error" @click="disableOpen = true">Turn off</v-btn>
        </div>
      </template>

      <v-form v-else-if="pending" data-test="mfa-setup" @submit.prevent="confirm">
        <p class="mb-2">
          Scan the QR code with Google Authenticator or a similar app, then enter the 6-digit code
          it shows.
        </p>
        <img :src="pending.qr_code" alt="QR code for the authenticator app" class="qr mb-2" />
        <p class="text-caption mb-4">
          Cannot scan? Enter this key: <code class="secret">{{ pending.secret }}</code>
        </p>
        <v-text-field
          v-model="code"
          label="6-digit code"
          inputmode="numeric"
          autocomplete="one-time-code"
          maxlength="7"
          :error-messages="fieldError(error, 'code')"
          required
        />
        <div class="d-flex ga-2">
          <v-btn type="submit" color="primary" :loading="loading">Turn on</v-btn>
          <v-btn variant="text" @click="pending = null">Cancel</v-btn>
        </div>
      </v-form>

      <template v-else>
        <p class="mb-4">Protect your account with a code from an authenticator app.</p>
        <v-btn color="primary" :loading="loading" @click="startSetup">Set up</v-btn>
      </template>
    </v-card-text>

    <RecoveryCodesDialog v-model="showCodes" :codes="recoveryCodes" />
    <MfaChallengeDialog
      v-model="disableOpen"
      title="Turn off two-factor authentication"
      confirm-label="Turn off"
      :action="disable"
    />
    <MfaChallengeDialog
      v-model="regenerateOpen"
      title="Create new recovery codes"
      confirm-label="Create"
      :action="regenerate"
    />
  </v-card>
</template>

<style scoped>
.qr {
  width: 200px;
  height: 200px;
  background: white;
}

.secret {
  word-break: break-all;
}
</style>
