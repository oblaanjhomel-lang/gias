import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'
import { onSchoolYear, onUnauthorized } from './lib/http'
import { useAuthStore } from './stores/auth'
import { useViewedYearStore } from './stores/viewedYear'

const app = createApp(App)

app.use(createPinia())
app.use(router)

// Session expired mid-use: clear auth state and send the user to /login.
onUnauthorized(() => {
  useAuthStore().clear()
  const current = router.currentRoute.value
  if (current.name !== 'login') {
    void router.push({ name: 'login', query: { redirect: current.fullPath } })
  }
})

onSchoolYear(() => useViewedYearStore().past)

app.mount('#app')
