<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import LandingPage from './components/LandingPage.vue'
import CitizenLayer from './components/layers/CitizenLayer.vue'
import CpdoLayer from './components/layers/CpdoLayer.vue'
import LegislativeLayer from './components/layers/LegislativeLayer.vue'
import TechnicalReviewLayer from './components/layers/TechnicalReviewLayer.vue'
import { useAuthSession } from './lib/authSession'

const session = useAuthSession()
const viewingPublicPortal = ref(false)
const viewingCitizenPortal = ref(false)
const initialAuthMode = ref('')
const isCpdoPath = ref(window.location.pathname.replace(/\/+$/, '') === '/cpdo')
const isTechnicalReviewPath = ref(window.location.pathname.replace(/\/+$/, '') === '/technical-review')
const isLegislativePath = ref(window.location.pathname.replace(/\/+$/, '') === '/legislative')

const currentLayer = computed(() => {
  if (isCpdoPath.value) return CpdoLayer
  if (isTechnicalReviewPath.value) return TechnicalReviewLayer
  if (isLegislativePath.value) return LegislativeLayer

  if (session.user?.role === 'citizen') {
    return viewingCitizenPortal.value ? CitizenLayer : LandingPage
  }

  if (session.user && !viewingPublicPortal.value) {
    if (session.user.role === 'cpdo' || session.user.role === 'admin') return CpdoLayer
    if (session.user.role === 'reviewer') return TechnicalReviewLayer
    if (session.user.role === 'legislative') return LegislativeLayer
  }

  return viewingCitizenPortal.value ? CitizenLayer : LandingPage
})

watch(
  () => session.user?.role,
  () => {
    viewingPublicPortal.value = false
    viewingCitizenPortal.value = false
    initialAuthMode.value = ''
  },
)

function syncRoute() {
  isCpdoPath.value = window.location.pathname.replace(/\/+$/, '') === '/cpdo'
  isTechnicalReviewPath.value = window.location.pathname.replace(/\/+$/, '') === '/technical-review'
  isLegislativePath.value = window.location.pathname.replace(/\/+$/, '') === '/legislative'
  viewingPublicPortal.value = false
  viewingCitizenPortal.value = false
  initialAuthMode.value = ''
}

function navigateToPublicPortal() {
  if (isCpdoPath.value || isTechnicalReviewPath.value || isLegislativePath.value) {
    window.history.pushState({}, '', '/')
    isCpdoPath.value = false
    isTechnicalReviewPath.value = false
    isLegislativePath.value = false
  }
  viewingPublicPortal.value = true
}

function openCitizenPortal(authMode = '') {
  initialAuthMode.value = authMode
  viewingCitizenPortal.value = true
}

onMounted(() => window.addEventListener('popstate', syncRoute))

onBeforeUnmount(() => window.removeEventListener('popstate', syncRoute))

function navigateHome() {
  viewingCitizenPortal.value = false
  initialAuthMode.value = ''
}

</script>

<template>
  <LandingPage
    v-if="currentLayer === LandingPage"
    @explore-proposals="openCitizenPortal()"
    @auth="openCitizenPortal($event)"
  />
  <CitizenLayer
    v-else-if="currentLayer === CitizenLayer"
    :initial-auth-mode="initialAuthMode"
    @navigate-home="navigateHome"
  />
  <component v-else :is="currentLayer" @public-portal="navigateToPublicPortal" />
</template>
