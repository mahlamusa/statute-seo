<template>
  <a-layout style="min-height: 100vh">
    <a-layout-sider v-model:collapsed="collapsed" theme="dark">
      <div class="logo">
        <span>SEO Maestro</span>
      </div>
      <a-menu v-model:selectedKeys="selectedKeys" theme="dark" mode="inline">
        <a-menu-item key="/" @click="navigate('/')">
          <BarChartOutlined />
          <span>Dashboard</span>
        </a-menu-item>
        <a-menu-item key="/optimizer" @click="navigate('/optimizer')">
          <FormOutlined />
          <span>Content Optimizer</span>
        </a-menu-item>
        <a-menu-item key="/migrations" @click="navigate('/migrations')">
          <SwapOutlined />
          <span>Migrations</span>
        </a-menu-item>
        <a-menu-item key="/logs" @click="navigate('/logs')">
          <FileTextOutlined />
          <span>Logs</span>
        </a-menu-item>
        <a-menu-item key="/settings" @click="navigate('/settings')">
          <SettingOutlined />
          <span>Settings</span>
        </a-menu-item>
      </a-menu>
    </a-layout-sider>
    <a-layout>
      <a-layout-header style="background: #fff; padding: 0 24px; box-shadow: 0 1px 4px rgba(0,0,0,0.08)">
        <h2 style="margin: 0; font-size: 18px">SEO Maestro</h2>
      </a-layout-header>
      <a-layout-content style="padding: 24px">
        <router-view />
      </a-layout-content>
    </a-layout>
  </a-layout>
</template>

<script setup>
import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { BarChartOutlined, FormOutlined, SwapOutlined, SettingOutlined, FileTextOutlined } from '@ant-design/icons-vue'

const route = useRoute()
const router = useRouter()
const collapsed = ref(false)
const selectedKeys = ref([route.path])

function navigate(path) {
  router.push(path)
}

watch(() => route.path, (path) => {
  selectedKeys.value = [path]
}, { immediate: true })
</script>

<style scoped>
.logo {
  height: 64px;
  display: flex;
  align-items: center;
  color: #fff;
  padding: 0 16px;
  font-weight: 600;
}
</style>
