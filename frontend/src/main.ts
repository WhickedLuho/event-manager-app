import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import vuetify from './plugins/vuetify'
import { configureAuth } from './shared/api/http'
import { endSession, refreshSession, session } from './features/auth/session'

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

createApp(App).use(router).use(vuetify).mount('#app')
