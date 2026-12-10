import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import vuetify from './plugins/vuetify'
import { configureAuth } from './shared/api/http'
import { endSession, onSignedOutElsewhere, refreshSession, session } from './features/auth/session'

configureAuth({
  getAccessToken: () => session.accessToken,
  refresh: refreshSession,
  onAuthFailure: () => {
    endSession()
    if (!router.currentRoute.value.meta.public) {
      void router.push('/login')
    }
  },
})

// Signed out in another tab: leave this one too (the layout also closes the WebSocket).
onSignedOutElsewhere(() => {
  endSession()
  if (!router.currentRoute.value.meta.public) {
    void router.replace('/login')
  }
})

createApp(App).use(router).use(vuetify).mount('#app')
