import { createRouter, createWebHistory } from 'vue-router'
import { createPinia } from 'pinia'
import { useAuthStore } from './stores/auth'
import { useModulesStore } from './stores/modules'
import LoginView from './views/LoginView.vue'
import DashboardView from './views/DashboardView.vue'
import EngineView from './views/EngineView.vue'
import LinesView from './views/LinesView.vue'
import StreamsView from './views/StreamsView.vue'
import MoviesView from './views/MoviesView.vue'
import SeriesView from './views/SeriesView.vue'
import SeriesDetailView from './views/SeriesDetailView.vue'
import EpgView from './views/EpgView.vue'
import BouquetsView from './views/BouquetsView.vue'
import ResellersView from './views/ResellersView.vue'
import BillingView from './views/BillingView.vue'
import SettingsView from './views/SettingsView.vue'
import LibraryView from './views/LibraryView.vue'
import UsersView from './views/UsersView.vue'
import TranscodeProfilesView from './views/TranscodeProfilesView.vue'
import FfmpegSettingsView from './views/FfmpegSettingsView.vue'
import ModulesView from './views/ModulesView.vue'
import ServersView from './views/ServersView.vue'
import TicketsView from './views/TicketsView.vue'
import AuditView from './views/AuditView.vue'
import BlocklistView from './views/BlocklistView.vue'
import SecurityView from './views/SecurityView.vue'
import SystemView from './views/SystemView.vue'
import RecordingsView from './views/RecordingsView.vue'
import ProvidersView from './views/ProvidersView.vue'
import CategoriesView from './views/CategoriesView.vue'
import GroupsView from './views/GroupsView.vue'
import PlayerView from './views/PlayerView.vue'
import AstraView from './views/AstraView.vue'
import FlussonicView from './views/FlussonicView.vue'
import XuiMigrationView from './views/XuiMigrationView.vue'
import DrmView from './views/DrmView.vue'

export const pinia = createPinia()

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', name: 'login', component: LoginView, meta: { public: true } },
    { path: '/', name: 'dashboard', component: DashboardView },
    { path: '/engine', name: 'engine', component: EngineView },
    { path: '/servers', name: 'servers', component: ServersView },
    { path: '/tickets', name: 'tickets', component: TicketsView },
    { path: '/audit', name: 'audit', component: AuditView },
    { path: '/blocklist', name: 'blocklist', component: BlocklistView },
    { path: '/security', name: 'security', component: SecurityView },
    { path: '/system', name: 'system', component: SystemView },
    { path: '/recordings', name: 'recordings', component: RecordingsView },
    { path: '/providers', name: 'providers', component: ProvidersView },
    { path: '/categories', name: 'categories', component: CategoriesView },
    { path: '/groups', name: 'groups', component: GroupsView },
    { path: '/lines', name: 'lines', component: LinesView },
    { path: '/streams', name: 'streams', component: StreamsView },
    { path: '/movies', name: 'movies', component: MoviesView },
    { path: '/series', name: 'series', component: SeriesView },
    { path: '/series/:id', name: 'series-detail', component: SeriesDetailView, props: true },
    { path: '/epg', name: 'epg', component: EpgView },
    { path: '/bouquets', name: 'bouquets', component: BouquetsView },
    { path: '/resellers', name: 'resellers', component: ResellersView },
    { path: '/billing', name: 'billing', component: BillingView },
    { path: '/library', name: 'library', component: LibraryView },
    { path: '/users', name: 'users', component: UsersView },
    { path: '/transcode-profiles', name: 'transcode-profiles', component: TranscodeProfilesView },
    { path: '/settings', name: 'settings', component: SettingsView },
    { path: '/settings/ffmpeg', name: 'ffmpeg-settings', component: FfmpegSettingsView },
    { path: '/modules', name: 'modules', component: ModulesView },
    { path: '/modules/astra', name: 'module-astra', component: AstraView, meta: { module: 'astra' } },
    { path: '/modules/flussonic', name: 'module-flussonic', component: FlussonicView, meta: { module: 'flussonic' } },
    {
      path: '/modules/xui-migration',
      name: 'module-xui',
      component: XuiMigrationView,
      meta: { module: 'xui-migration' },
    },
    { path: '/modules/drm', name: 'module-drm', component: DrmView, meta: { module: 'drm' } },
    { path: '/streams/:id/player', name: 'player', component: PlayerView, props: true },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore(pinia)

  if (to.meta.public) {
    return true
  }
  if (!auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  if (!auth.user) {
    try {
      await auth.loadUser()
    } catch {
      auth.logout()
      return { name: 'login' }
    }
  }

  const modules = useModulesStore(pinia)
  if (!modules.loaded) {
    await modules.load()
  }

  const moduleKey = to.meta.module
  if (typeof moduleKey === 'string' && moduleKey !== '' && !modules.has(moduleKey)) {
    return { name: 'modules' }
  }

  return true
})
