<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from './stores/auth'
import { useModulesStore } from './stores/modules'
import GlobalSearch from './components/GlobalSearch.vue'
import NotificationBell from './components/NotificationBell.vue'
import { applyTheme, storedTheme, type Theme } from './theme'

const auth = useAuthStore()
const modules = useModulesStore()
const route = useRoute()
const router = useRouter()

onMounted(() => {
  if (auth.isAuthenticated) void modules.load()
})
const theme = ref<Theme>(storedTheme())

const themeTitle = computed(() => {
  if (theme.value === 'light') return 'Activate XUI.one theme'
  if (theme.value === 'xuione') return 'Dark mode'
  return 'Light mode'
})
const themeIcon = computed(() => {
  if (theme.value === 'light') return 'fas fa-star'
  if (theme.value === 'xuione') return 'fas fa-moon'
  return 'fas fa-sun'
})

const publicRoute = computed(() => Boolean(route.meta.public))
const canManage = computed(() => ['owner', 'admin'].includes(auth.user?.role ?? ''))
const canSupport = computed(() => ['owner', 'admin', 'support'].includes(auth.user?.role ?? ''))
const pageTitle = computed(() => {
  const titles: Record<string, string> = {
    dashboard: 'Dashboard',
    engine: 'Engine',
    servers: 'Servers',
    tickets: 'Tickets',
    audit: 'Audit log',
    blocklist: 'Blocklist',
    security: 'Security',
    system: 'System',
    recordings: 'Recordings',
    providers: 'Providers',
    categories: 'Categories',
    groups: 'Groups',
    lines: 'Lines',
    streams: 'Streams',
    movies: 'Movies',
    series: 'Series',
    'series-detail': 'Series detail',
    epg: 'EPG',
    bouquets: 'Bouquets',
    resellers: 'Resellers',
    billing: 'Billing',
    library: 'Library',
    users: 'Users',
    settings: 'Settings',
    'ffmpeg-settings': 'FFmpeg Settings',
    'transcode-profiles': 'Transcode Profiles',
    modules: 'Modules',
    'module-astra': 'Astra (Cesbo)',
    'module-flussonic': 'Flussonic',
    'module-xui': 'XUI One migration',
    'module-drm': 'DRM',
    player: 'Test player',
  }
  return titles[String(route.name)] ?? 'Panel'
})

function isActive(path: string): boolean {
  if (path === '/') return route.path === '/'
  return route.path === path || route.path.startsWith(path + '/')
}

function toggleSidebar(): void {
  document.body.classList.toggle('sidebar-collapse')
}

function toggleTheme(): void {
  const order: Theme[] = ['light', 'xuione', 'dark']
  const next = order[(order.indexOf(theme.value) + 1) % order.length]
  theme.value = next
  applyTheme(next)
}

function logout(): void {
  auth.logout()
  modules.reset()
  router.push({ name: 'login' })
}
</script>

<template>
  <router-view v-if="publicRoute" />

  <div v-else class="wrapper">
    <nav class="main-header navbar navbar-expand navbar-white navbar-light">
      <ul class="navbar-nav">
        <li class="nav-item">
          <a class="nav-link" href="#" role="button" @click.prevent="toggleSidebar"><i class="fas fa-bars"></i></a>
        </li>
        <li class="nav-item d-none d-sm-inline-block">
          <router-link to="/" class="nav-link">Home</router-link>
        </li>
        <li v-if="canManage" class="nav-item d-flex align-items-center">
          <GlobalSearch />
        </li>
      </ul>
      <ul class="navbar-nav ml-auto align-items-center">
        <li class="nav-item d-flex align-items-center">
          <NotificationBell />
        </li>
        <li class="nav-item d-none d-md-inline-block">
          <span class="nav-link text-muted">tenant {{ auth.user?.tenant?.slice(0, 8) }}</span>
        </li>
        <li class="nav-item">
          <button class="nav-link btn btn-link" :title="themeTitle" @click="toggleTheme">
            <i :class="themeIcon"></i>
          </button>
        </li>
        <li class="nav-item">
          <button class="nav-link btn btn-link" @click="logout"><i class="fas fa-sign-out-alt mr-1"></i> Sign out</button>
        </li>
      </ul>
    </nav>

    <aside class="main-sidebar sidebar-dark-primary elevation-4">
      <router-link to="/" class="brand-link">
        <span class="brand-mark">S</span>
        <span class="brand-text font-weight-light">Su Stream <b>PANEL</b></span>
      </router-link>

      <div class="sidebar">
        <div class="user-panel mt-3 pb-3 mb-3 d-flex">
          <div class="image">
            <span class="avatar">{{ auth.user?.email?.[0]?.toUpperCase() ?? '?' }}</span>
          </div>
          <div class="info">
            <span class="d-block">{{ auth.user?.email }}</span>
            <small class="text-muted text-uppercase">{{ auth.user?.role }}</small>
          </div>
        </div>

        <nav class="mt-2">
          <ul class="nav nav-pills nav-sidebar flex-column" role="menu">
            <li class="nav-item">
              <router-link to="/" class="nav-link" :class="{ active: isActive('/') }">
                <i class="nav-icon fas fa-tachometer-alt"></i><p>Dashboard</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/engine" class="nav-link" :class="{ active: isActive('/engine') }">
                <i class="nav-icon fas fa-play-circle"></i><p>Engine</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/servers" class="nav-link" :class="{ active: isActive('/servers') }">
                <i class="nav-icon fas fa-server"></i><p>Servers</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/lines" class="nav-link" :class="{ active: isActive('/lines') }">
                <i class="nav-icon fas fa-user-tag"></i><p>Lines</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/streams" class="nav-link" :class="{ active: isActive('/streams') }">
                <i class="nav-icon fas fa-broadcast-tower"></i><p>Streams</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/recordings" class="nav-link" :class="{ active: isActive('/recordings') }">
                <i class="nav-icon fas fa-video"></i><p>Recordings</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/providers" class="nav-link" :class="{ active: isActive('/providers') }">
                <i class="nav-icon fas fa-plug"></i><p>Providers</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/categories" class="nav-link" :class="{ active: isActive('/categories') }">
                <i class="nav-icon fas fa-layer-group"></i><p>Categories</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/movies" class="nav-link" :class="{ active: isActive('/movies') }">
                <i class="nav-icon fas fa-film"></i><p>Movies</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/series" class="nav-link" :class="{ active: isActive('/series') }">
                <i class="nav-icon fas fa-tv"></i><p>Series</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/epg" class="nav-link" :class="{ active: isActive('/epg') }">
                <i class="nav-icon fas fa-calendar-alt"></i><p>EPG</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/bouquets" class="nav-link" :class="{ active: isActive('/bouquets') }">
                <i class="nav-icon fas fa-layer-group"></i><p>Bouquets</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/resellers" class="nav-link" :class="{ active: isActive('/resellers') }">
                <i class="nav-icon fas fa-users"></i><p>Resellers</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/billing" class="nav-link" :class="{ active: isActive('/billing') }">
                <i class="nav-icon fas fa-file-invoice-dollar"></i><p>Billing</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/library" class="nav-link" :class="{ active: isActive('/library') }">
                <i class="nav-icon fas fa-folder-open"></i><p>Library</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/users" class="nav-link" :class="{ active: isActive('/users') }">
                <i class="nav-icon fas fa-user-cog"></i><p>Users</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/groups" class="nav-link" :class="{ active: isActive('/groups') }">
                <i class="nav-icon fas fa-users-cog"></i><p>Groups</p>
              </router-link>
            </li>
            <li v-if="canSupport" class="nav-item">
              <router-link to="/tickets" class="nav-link" :class="{ active: isActive('/tickets') }">
                <i class="nav-icon fas fa-life-ring"></i><p>Tickets</p>
              </router-link>
            </li>
            <li v-if="canSupport" class="nav-item">
              <router-link to="/audit" class="nav-link" :class="{ active: isActive('/audit') }">
                <i class="nav-icon fas fa-clipboard-list"></i><p>Audit log</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/blocklist" class="nav-link" :class="{ active: isActive('/blocklist') }">
                <i class="nav-icon fas fa-ban"></i><p>Blocklist</p>
              </router-link>
            </li>
            <li class="nav-item">
              <router-link to="/security" class="nav-link" :class="{ active: isActive('/security') }">
                <i class="nav-icon fas fa-shield-alt"></i><p>Security</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/system" class="nav-link" :class="{ active: isActive('/system') }">
                <i class="nav-icon fas fa-database"></i><p>System</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/settings" class="nav-link" :class="{ active: isActive('/settings') }">
                <i class="nav-icon fas fa-cogs"></i><p>Settings</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/transcode-profiles" class="nav-link" :class="{ active: isActive('/transcode-profiles') }">
                <i class="nav-icon fas fa-cogs"></i><p>Transcode Profiles</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/modules" class="nav-link" :class="{ active: isActive('/modules') }">
                <i class="nav-icon fas fa-puzzle-piece"></i><p>Modules</p>
              </router-link>
            </li>
            <li v-if="modules.has('astra')" class="nav-item">
              <router-link to="/modules/astra" class="nav-link" :class="{ active: isActive('/modules/astra') }">
                <i class="nav-icon fas fa-broadcast-tower"></i><p>Astra (Cesbo)</p>
              </router-link>
            </li>
            <li v-if="modules.has('flussonic')" class="nav-item">
              <router-link to="/modules/flussonic" class="nav-link" :class="{ active: isActive('/modules/flussonic') }">
                <i class="nav-icon fas fa-video"></i><p>Flussonic</p>
              </router-link>
            </li>
            <li v-if="modules.has('xui-migration')" class="nav-item">
              <router-link to="/modules/xui-migration" class="nav-link" :class="{ active: isActive('/modules/xui-migration') }">
                <i class="nav-icon fas fa-database"></i><p>XUI Migration</p>
              </router-link>
            </li>
            <li v-if="modules.has('drm')" class="nav-item">
              <router-link to="/modules/drm" class="nav-link" :class="{ active: isActive('/modules/drm') }">
                <i class="nav-icon fas fa-lock"></i><p>DRM</p>
              </router-link>
            </li>
            <li v-if="canManage" class="nav-item">
              <router-link to="/settings/ffmpeg" class="nav-link" :class="{ active: isActive('/settings/ffmpeg') }">
                <i class="nav-icon fas fa-microchip"></i><p>FFmpeg Settings</p>
              </router-link>
            </li>
          </ul>
        </nav>
      </div>
    </aside>

    <div class="content-wrapper">
      <section class="content-header">
        <div class="container-fluid">
          <div class="row mb-2">
            <div class="col-sm-6"><h1>{{ pageTitle }}</h1></div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-right">
                <li class="breadcrumb-item"><router-link to="/">Home</router-link></li>
                <li class="breadcrumb-item active">{{ pageTitle }}</li>
              </ol>
            </div>
          </div>
        </div>
      </section>

      <section class="content">
        <div class="container-fluid">
          <router-view />
        </div>
      </section>
    </div>

    <footer class="main-footer">
      <div class="float-right d-none d-sm-inline">Original clean-room panel</div>
      <strong>Su Stream Panel</strong>
    </footer>
  </div>
</template>
