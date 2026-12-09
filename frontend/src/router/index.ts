import { createRouter, createWebHistory } from 'vue-router'
import AuthLayout from '@/layouts/AuthLayout.vue'
import DefaultLayout from '@/layouts/DefaultLayout.vue'

// Auth guards (login, forced password change, agent role) are added in step 3.
const router = createRouter({
  history: createWebHistory(),
  routes: [
    // Top-level redirect first: both layout records below are mounted at '/'.
    { path: '/', redirect: '/events' },
    {
      path: '/',
      component: AuthLayout,
      children: [
        { path: 'login', component: () => import('@/features/auth/pages/LoginPage.vue') },
        {
          path: 'forgot-password',
          component: () => import('@/features/auth/pages/ForgotPasswordPage.vue'),
        },
      ],
    },
    {
      path: '/',
      component: DefaultLayout,
      children: [
        { path: 'events', component: () => import('@/features/events/pages/EventsPage.vue') },
        { path: 'profile', component: () => import('@/features/profile/pages/ProfilePage.vue') },
        { path: 'agent', component: () => import('@/features/agent/pages/AgentPage.vue') },
        {
          path: ':pathMatch(.*)*',
          component: () => import('@/shared/pages/NotFoundPage.vue'),
        },
      ],
    },
  ],
})

export default router
