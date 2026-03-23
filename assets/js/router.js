import { createRouter, createWebHashHistory } from 'vue-router'

const routes = [
  { path: '/', name: 'Dashboard', component: () => import('@/js/pages/Dashboard.vue') },
  { path: '/settings', name: 'Settings', component: () => import('@/js/pages/Settings.vue') },
  { path: '/optimizer', name: 'ContentOptimizer', component: () => import('@/js/pages/ContentOptimizer.vue') },
  { path: '/migrations', name: 'Migrations', component: () => import('@/js/pages/Migrations.vue') },
  { path: '/logs', name: 'Logs', component: () => import('@/js/pages/Logs.vue') },
]

const router = createRouter({
  history: createWebHashHistory(),
  routes,
})

export default router
