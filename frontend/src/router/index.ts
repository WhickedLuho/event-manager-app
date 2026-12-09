import { createRouter, createWebHistory } from 'vue-router'
import AuthLayout from '@/layouts/AuthLayout.vue'
import DefaultLayout from '@/layouts/DefaultLayout.vue'
import { restoreSession, session } from '@/features/auth/session'
import { resolveAccess } from './guard'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    // Top-level redirect first: both layout records below are mounted at '/'.
    { path: '/', redirect: '/events' },
    {
      path: '/',
      component: AuthLayout,
      children: [
        {
          path: 'login',
          component: () => import('@/features/auth/pages/LoginPage.vue'),
          meta: { public: true, guestOnly: true },
        },
        {
          path: 'forgot-password',
          component: () => import('@/features/auth/pages/ForgotPasswordPage.vue'),
          meta: { public: true, guestOnly: true },
        },
        {
          path: 'reset-password',
          component: () => import('@/features/auth/pages/ResetPasswordPage.vue'),
          meta: { public: true, guestOnly: true },
        },
        {
          path: 'change-password',
          component: () => import('@/features/auth/pages/ChangePasswordPage.vue'),
          meta: { passwordChange: true },
        },
      ],
    },
    {
      path: '/',
      component: DefaultLayout,
      children: [
        { path: 'events', component: () => import('@/features/events/pages/EventsPage.vue') },
        { path: 'profile', component: () => import('@/features/profile/pages/ProfilePage.vue') },
        {
          path: 'agent',
          component: () => import('@/features/agent/pages/AgentPage.vue'),
          meta: { requiresAgent: true },
        },
        {
          path: ':pathMatch(.*)*',
          component: () => import('@/shared/pages/NotFoundPage.vue'),
        },
      ],
    },
  ],
})

router.beforeEach(async (to) => {
  await restoreSession()
  return resolveAccess(to, session.user)
})

export default router
