<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { apiRequest, queryString } from '../../lib/api'
import {
  clearAuthSession,
  saveAuthSession,
  useAuthSession,
} from '../../lib/authSession'
import ProjectDetailsModal from '../citizen/ProjectDetailsModal.vue'
import PublicFeedbackThreadModal from '../citizen/PublicFeedbackThreadModal.vue'
import SubmitRecommendationModal from '../citizen/SubmitRecommendationModal.vue'

const props = defineProps({
  initialAuthMode: { type: String, default: '' },
})

const emit = defineEmits(['navigate-home'])
const authSession = useAuthSession()
const proposals = ref([])
const proposalPage = ref(1)
const proposalLastPage = ref(1)
const proposalTotal = ref(0)
const listLoading = ref(false)
const listError = ref('')
const filters = reactive({
  search: '',
  status: '',
  datePreset: 'all',
  dateFrom: '',
  dateTo: '',
})
const viewMode = ref('grid')
const activeProposal = ref(null)
const modalMode = ref('')
const detailLoading = ref(false)
const detailError = ref('')
const budgetBenchmark = ref(null)
const budgetBenchmarkLoading = ref(false)
const budgetBenchmarkError = ref('')
const comments = ref([])
const commentPage = ref(1)
const commentLastPage = ref(1)
const commentsTotal = ref(0)
const commentsLoading = ref(false)
const commentsError = ref('')
const commentSort = ref('top')
const commentDescription = ref('')
const commentSubmitting = ref(false)
const commentSubmitError = ref('')
const recommendationAfterAuth = ref(false)
const recommendationReturnMode = ref('discuss')
const actionErrors = reactive({})
const toastMessage = ref('')

const authOpen = ref(false)
const authMode = ref('login')
const authLoading = ref(false)
const authError = ref('')
const authMessage = ref('')
const authForm = reactive({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  code: '',
})
const resendAvailableAt = ref(0)
const cooldownNow = ref(Date.now())
const canParticipate = computed(() => authSession.user?.role === 'citizen')
const resendSeconds = computed(() =>
  Math.max(0, Math.ceil((resendAvailableAt.value - cooldownNow.value) / 1000)),
)

const statusFilters = [
  { label: 'All proposals', value: '' },
  { label: 'Public review', value: 'public_review' },
  { label: 'Upcoming', value: 'upcoming' },
  { label: 'For revision', value: 'for_revision' },
  { label: 'Expired', value: 'expired' },
  { label: 'Enacted', value: 'enacted' },
  { label: 'Rejected', value: 'rejected' },
]

let toastTimer
let cooldownTimer

function localDateString(date) {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

function getDateFilters() {
  const today = new Date()
  const startOfWeek = new Date(today)
  startOfWeek.setDate(today.getDate() - ((today.getDay() + 6) % 7))

  if (filters.datePreset === 'thisWeek') {
    return { date_from: localDateString(startOfWeek), date_to: localDateString(today) }
  }
  if (filters.datePreset === 'lastWeek') {
    const start = new Date(startOfWeek)
    start.setDate(start.getDate() - 7)
    const end = new Date(startOfWeek)
    end.setDate(end.getDate() - 1)
    return { date_from: localDateString(start), date_to: localDateString(end) }
  }
  if (filters.datePreset === 'lastMonth') {
    const start = new Date(today.getFullYear(), today.getMonth() - 1, 1)
    const end = new Date(today.getFullYear(), today.getMonth(), 0)
    return { date_from: localDateString(start), date_to: localDateString(end) }
  }
  if (filters.datePreset === 'lastYear') {
    const year = today.getFullYear() - 1
    return { date_from: `${year}-01-01`, date_to: `${year}-12-31` }
  }
  if (filters.datePreset === 'specificDate' && filters.dateFrom) {
    return { date_from: filters.dateFrom, date_to: filters.dateFrom }
  }
  if (filters.datePreset === 'custom') {
    return { date_from: filters.dateFrom, date_to: filters.dateTo }
  }
  return {}
}

async function loadProposals(page = 1) {
  listLoading.value = true
  listError.value = ''
  try {
    const query = queryString({
      search: filters.search.trim(),
      status: filters.status,
      ...getDateFilters(),
      page,
    })
    const result = await apiRequest(`/proposals${query}`)
    proposals.value = result.data
    proposalPage.value = result.current_page
    proposalLastPage.value = result.last_page
    proposalTotal.value = result.total
  } catch (error) {
    listError.value = error.message
  } finally {
    listLoading.value = false
  }
}

async function loadComments(page = 1) {
  if (!activeProposal.value) return
  commentsLoading.value = true
  commentsError.value = ''
  try {
    const query = queryString({ category: 'recommendation', sort: commentSort.value, page })
    const result = await apiRequest(
      `/proposals/${activeProposal.value.id}/comments${query}`,
      { token: authSession.token || undefined },
    )
    comments.value = result.data
    commentPage.value = result.current_page
    commentLastPage.value = result.last_page
    commentsTotal.value = result.total
  } catch (error) {
    commentsError.value = error.message
    clearExpiredSession(error)
  } finally {
    commentsLoading.value = false
  }
}

async function loadProposalDetails() {
  if (!activeProposal.value) return
  detailLoading.value = true
  detailError.value = ''
  try {
    const result = await apiRequest(`/proposals/${activeProposal.value.id}`)
    activeProposal.value = result.data
  } catch (error) {
    detailError.value = error.message
  } finally {
    detailLoading.value = false
  }
}

async function loadBudgetBenchmark() {
  if (!activeProposal.value) return
  budgetBenchmarkLoading.value = true
  budgetBenchmarkError.value = ''
  try {
    const result = await apiRequest(`/proposals/${activeProposal.value.id}/budget-benchmark`)
    budgetBenchmark.value = result.data
  } catch (error) {
    budgetBenchmarkError.value = error.message
  } finally {
    budgetBenchmarkLoading.value = false
  }
}

async function retryProposalDetails() {
  await Promise.all([loadProposalDetails(), loadBudgetBenchmark()])
}

async function openProposal(proposal, mode = 'details') {
  activeProposal.value = { ...proposal }
  modalMode.value = mode
  commentSort.value = 'top'
  comments.value = []
  commentsTotal.value = 0
  commentsError.value = ''
  commentSubmitError.value = ''
  commentDescription.value = ''
  detailLoading.value = true
  detailError.value = ''
  budgetBenchmark.value = null
  budgetBenchmarkError.value = ''
  await Promise.all([loadProposalDetails(), loadBudgetBenchmark()])
  if (mode === 'discuss' && !detailError.value) {
    await loadComments()
  }
}

async function openDiscussion() {
  modalMode.value = 'discuss'
  commentSort.value = 'top'
  await loadComments(1)
}

function closeProposal() {
  activeProposal.value = null
  modalMode.value = ''
  comments.value = []
  budgetBenchmark.value = null
}

function closeRecommendation() {
  modalMode.value = recommendationReturnMode.value
  commentSubmitError.value = ''
}

function openRecommendation() {
  if (!canParticipate.value) {
    if (authSession.user) {
      showToast('Staff accounts cannot submit citizen recommendations.')
      return
    }
    recommendationAfterAuth.value = true
    openAuth('login')
    return
  }
  if (!isConsultationOpen(activeProposal.value)) return
  recommendationReturnMode.value = modalMode.value === 'details' ? 'details' : 'discuss'
  commentDescription.value = ''
  commentSubmitError.value = ''
  modalMode.value = 'write'
}

function applyFilters() {
  loadProposals(1)
}

function resetFilters() {
  filters.search = ''
  filters.status = ''
  filters.datePreset = 'all'
  filters.dateFrom = ''
  filters.dateTo = ''
  loadProposals(1)
}

function statusLabel(proposal) {
  if (proposal?.portal_status === 'enacted') return 'Enacted'
  if (proposal?.portal_status === 'rejected') return 'Rejected'
  if (proposal?.is_for_revision) return 'For Revision'
  if (proposal?.consultation_status === 'upcoming') return 'Upcoming'
  if (proposal?.consultation_status === 'closed') return 'Expired'
  return 'Public Review'
}

function statusClass(proposal) {
  if (proposal?.portal_status === 'enacted') return 'portal-status--enacted'
  if (proposal?.portal_status === 'rejected') return 'portal-status--rejected'
  if (proposal?.is_for_revision) return 'portal-status--revision'
  if (proposal?.consultation_status === 'closed') return 'portal-status--expired'
  if (proposal?.consultation_status === 'upcoming') return 'portal-status--upcoming'
  return 'portal-status--review'
}

function formatCurrency(value) {
  if (value === null || value === undefined || value === '') return 'Not provided'
  return new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
    maximumFractionDigits: 0,
  }).format(Number(value))
}

function formatNumber(value) {
  if (value === null || value === undefined) return 'Not provided'
  return new Intl.NumberFormat('en-PH').format(Number(value))
}

function formatDate(value, options = { year: 'numeric', month: 'short', day: 'numeric' }) {
  if (!value) return 'Not provided'
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? 'Not provided' : new Intl.DateTimeFormat('en-PH', options).format(date)
}

function daysRemaining(proposal) {
  if (!proposal?.feedback_deadline) return null
  const diff = new Date(proposal.feedback_deadline).getTime() - Date.now()
  return Math.max(0, Math.ceil(diff / 86400000))
}

function isConsultationOpen(proposal) {
  return proposal?.consultation_status === 'open'
}

function showToast(message) {
  toastMessage.value = message
  window.clearTimeout(toastTimer)
  toastTimer = window.setTimeout(() => {
    toastMessage.value = ''
  }, 4200)
}

function clearExpiredSession(error) {
  if (error.status === 401) {
    clearAuthSession()
    showToast('Your session expired. Sign in again to participate.')
  }
}

function openAuth(mode = 'login') {
  authMode.value = mode
  authOpen.value = true
  authError.value = ''
  authMessage.value = ''
  window.setTimeout(() => document.querySelector('.auth-dialog__close')?.focus(), 0)
}

function closeAuth() {
  authOpen.value = false
  authError.value = ''
  recommendationAfterAuth.value = false
}

function handleAuthKeydown(event) {
  if (event.key === 'Escape') {
    event.preventDefault()
    closeAuth()
    return
  }
  if (event.key !== 'Tab') return
  const dialog = event.currentTarget
  const focusable = [...dialog.querySelectorAll(
    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
  )].filter((element) => element.offsetParent !== null)
  if (!focusable.length) return
  const first = focusable[0]
  const last = focusable[focusable.length - 1]
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}

async function finishAuthentication() {
  if (recommendationAfterAuth.value) {
    recommendationAfterAuth.value = false
    openRecommendation()
    return
  }
  if (modalMode.value === 'discuss') await loadComments()
}

async function submitAuth() {
  authLoading.value = true
  authError.value = ''
  authMessage.value = ''
  try {
    if (authMode.value === 'register') {
      await apiRequest('/auth/register', {
        method: 'POST',
        body: {
          name: authForm.name,
          email: authForm.email,
          password: authForm.password,
          password_confirmation: authForm.password_confirmation,
        },
      })
      resendAvailableAt.value = Date.now() + 60000
      authMode.value = 'verify'
      authMessage.value = 'Check your inbox for a six-digit verification code.'
      authForm.code = ''
    } else if (authMode.value === 'verify') {
      const result = await apiRequest('/auth/register/verify', {
        method: 'POST',
        body: { email: authForm.email, code: authForm.code },
      })
      saveAuthSession(result)
      authOpen.value = false
      showToast(`Welcome, ${result.data.name}. Your account is verified.`)
      await finishAuthentication()
    } else {
      const result = await apiRequest('/auth/login', {
        method: 'POST',
        body: { email: authForm.email, password: authForm.password },
      })
      saveAuthSession(result)
      authOpen.value = false
      showToast(`Signed in as ${result.data.name}.`)
      await finishAuthentication()
    }
  } catch (error) {
    authError.value = error.message
  } finally {
    authLoading.value = false
  }
}

async function resendCode() {
  if (resendSeconds.value > 0) return
  authLoading.value = true
  authError.value = ''
  authMessage.value = ''
  try {
    await apiRequest('/auth/register/resend', {
      method: 'POST',
      body: { email: authForm.email },
    })
    resendAvailableAt.value = Date.now() + 60000
    authMessage.value = 'If the account is awaiting verification, a new code has been sent.'
  } catch (error) {
    authError.value = error.message
    if (error.status === 429) resendAvailableAt.value = Date.now() + 60000
  } finally {
    authLoading.value = false
  }
}

async function logout() {
  try {
    await apiRequest('/auth/logout', { method: 'POST', token: authSession.token })
  } catch (error) {
    if (error.status !== 401) showToast('Signed out here; the server could not revoke the token.')
  } finally {
    clearAuthSession()
    if (modalMode.value === 'discuss') await loadComments()
  }
}

async function submitRecommendation() {
  if (!canParticipate.value) {
    if (authSession.user) {
      commentSubmitError.value = 'Staff accounts cannot submit citizen recommendations. Sign out and use a citizen account.'
      return
    }
    recommendationAfterAuth.value = true
    openAuth('login')
    return
  }
  if (!activeProposal.value || !isConsultationOpen(activeProposal.value)) return

  commentSubmitting.value = true
  commentSubmitError.value = ''
  try {
    const result = await apiRequest(`/proposals/${activeProposal.value.id}/comments`, {
      method: 'POST',
      body: { category: 'recommendation', description: commentDescription.value.trim() },
      token: authSession.token,
    })
    modalMode.value = 'discuss'
    commentDescription.value = ''
    await loadComments()
    await loadProposals(proposalPage.value)
    if (result.data.moderation_status === 'pending') {
      showToast('Your recommendation is waiting for moderation before it appears publicly.')
    } else {
      showToast(result.data.message || 'Your recommendation was submitted.')
    }
  } catch (error) {
    commentSubmitError.value = error.message
    clearExpiredSession(error)
  } finally {
    commentSubmitting.value = false
  }
}

async function supportRecommendation(comment) {
  if (!canParticipate.value) {
    if (authSession.user) {
      actionErrors[comment.id] = 'Staff accounts cannot support citizen recommendations.'
      return
    }
    openAuth('login')
    return
  }
  actionErrors[comment.id] = ''
  try {
    await apiRequest(`/comments/${comment.id}/votes`, {
      method: 'POST',
      token: authSession.token,
    })
    await loadComments(commentPage.value)
    await loadProposals(proposalPage.value)
  } catch (error) {
    actionErrors[comment.id] = error.message
    clearExpiredSession(error)
  }
}

async function deleteRecommendation(comment) {
  if (!window.confirm('Delete your recommendation? Its audit record will be retained.')) return
  actionErrors[comment.id] = ''
  try {
    await apiRequest(`/comments/${comment.id}`, {
      method: 'DELETE',
      token: authSession.token,
    })
    await loadComments(commentPage.value)
    await loadProposals(proposalPage.value)
    showToast('Your recommendation was removed from public view.')
  } catch (error) {
    actionErrors[comment.id] = error.message
    clearExpiredSession(error)
  }
}

onMounted(() => {
  loadProposals()
  if (props.initialAuthMode === 'login' || props.initialAuthMode === 'register') {
    openAuth(props.initialAuthMode)
  }
  cooldownTimer = window.setInterval(() => {
    cooldownNow.value = Date.now()
  }, 1000)
})

onBeforeUnmount(() => {
  window.clearTimeout(toastTimer)
  window.clearInterval(cooldownTimer)
})
</script>

<template>
  <div class="citizen-portal">
    <header class="portal-topbar">
      <a class="portal-brand" href="#" aria-label="FORUM home" @click.prevent="emit('navigate-home')">
        <span class="portal-brand__mark" aria-hidden="true">
          <svg viewBox="0 0 36 36" fill="none">
            <path d="M5 26.5 18 5l13 21.5H5Z" fill="currentColor" opacity=".16" />
            <path d="M10 26.5V18h16v8.5M7 30h22M15 18v8.5m6-8.5v8.5M13 13h10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </span>
        <span><strong>FORUM</strong><small>CITY OF CABUYAO</small></span>
      </a>
      <div class="portal-topbar__right">
        <span class="portal-topbar__city">Cabuyao City, Laguna</span>
      </div>
    </header>

    <div class="portal-layout">
      <aside class="portal-rail" aria-label="Portal navigation">
        <button class="portal-rail__home" type="button" aria-label="Return to FORUM home" title="Home" @click="emit('navigate-home')">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-6v-7h-4v7H4a1 1 0 0 1-1-1V10Z" /></svg>
        </button>
        <span class="portal-rail__rule"></span>
        <button class="portal-rail__item is-active" type="button" aria-current="page" title="Citizen portal">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4zM8 9h8M8 13h5" /></svg>
          <span>Proposals</span>
        </button>
        <button class="portal-rail__item" type="button" disabled title="Budget statistics coming soon">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5m0 14h16M8 16v-5m4 5V7m4 9v-8" /></svg>
          <span>Budget</span>
        </button>
      </aside>

      <main class="portal-main">
        <div class="portal-breadcrumb">
          <button type="button" @click="emit('navigate-home')">FORUM home</button>
          <span aria-hidden="true">/</span>
          <span>Citizen portal</span>
        </div>

        <div class="portal-page-heading">
          <div>
            <p class="portal-eyebrow">PUBLIC PARTICIPATION</p>
            <h1>Citizen Portal</h1>
          </div>
        </div>
        <section class="portal-proposals" aria-labelledby="proposals-title">
          <div class="portal-section-heading">
            <div>
              <h2 id="proposals-title">Public proposals</h2>
              <p>Review proposals and take part while the public consultation is open.</p>
            </div>
          </div>

          <form class="portal-filters" @submit.prevent="applyFilters">
            <label class="portal-search">
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" /><path d="m16 16 4.5 4.5" /></svg>
              <span class="sr-only">Search proposals</span>
              <input v-model="filters.search" type="search" placeholder="Search proposals by title or keyword" />
            </label>
            <label class="portal-select">
              <span class="sr-only">Filter by published date</span>
              <select v-model="filters.datePreset">
                <option value="all">Any published date</option>
                <option value="thisWeek">This week</option>
                <option value="lastWeek">Last week</option>
                <option value="lastMonth">Last month</option>
                <option value="lastYear">Last year</option>
                <option value="specificDate">Specific date</option>
                <option value="custom">Custom date range</option>
              </select>
            </label>
            <label v-if="filters.datePreset === 'specificDate'" class="portal-date-input">
              <span class="sr-only">Specific date</span>
              <input v-model="filters.dateFrom" type="date" />
            </label>
            <template v-if="filters.datePreset === 'custom'">
              <label class="portal-date-input">
                <span class="sr-only">Published from</span>
                <input v-model="filters.dateFrom" type="date" aria-label="Published from" />
              </label>
              <label class="portal-date-input">
                <span class="sr-only">Published to</span>
                <input v-model="filters.dateTo" type="date" aria-label="Published to" />
              </label>
            </template>
            <button class="portal-button portal-button--primary portal-filter-submit" type="submit">
              <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" /><path d="m13 13 4 4" /></svg>
              Search
            </button>
            <button class="portal-filter-clear" type="button" @click="resetFilters">Clear</button>
          </form>

          <div class="portal-status-tabs" role="group" aria-label="Filter proposals by status">
            <button
              v-for="status in statusFilters"
              :key="status.value || 'all'"
              type="button"
              :class="{ 'is-active': filters.status === status.value }"
              :aria-pressed="filters.status === status.value"
              @click="filters.status = status.value; applyFilters()"
            >{{ status.label }}</button>
          </div>

          <div class="portal-results-toolbar">
            <p><strong>{{ proposalTotal }}</strong> {{ proposalTotal === 1 ? 'proposal' : 'proposals' }} found</p>
            <div class="portal-view-toggle" role="group" aria-label="Proposal layout">
              <button type="button" :class="{ 'is-active': viewMode === 'grid' }" :aria-pressed="viewMode === 'grid'" @click="viewMode = 'grid'">
                <svg viewBox="0 0 20 20" aria-hidden="true"><rect x="3" y="3" width="5.5" height="5.5" rx="1" /><rect x="11.5" y="3" width="5.5" height="5.5" rx="1" /><rect x="3" y="11.5" width="5.5" height="5.5" rx="1" /><rect x="11.5" y="11.5" width="5.5" height="5.5" rx="1" /></svg>
                Cards
              </button>
              <button type="button" :class="{ 'is-active': viewMode === 'list' }" :aria-pressed="viewMode === 'list'" @click="viewMode = 'list'">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M7.5 4h9M7.5 10h9m-9 6h9M3.5 4h.1m-.1 6h.1m-.1 6h.1" /></svg>
                List
              </button>
            </div>
          </div>

          <div v-if="listLoading" class="portal-state" role="status"><span class="portal-spinner"></span>Loading proposals…</div>
          <div v-else-if="listError" class="portal-empty portal-empty--error" role="alert">
            <strong>We couldn't load proposals</strong>
            <span>{{ listError }}</span>
            <button class="portal-button portal-button--outline" type="button" @click="loadProposals(proposalPage)">Try again</button>
          </div>
          <div v-else-if="proposals.length === 0" class="portal-empty">
            <span class="portal-empty__icon" aria-hidden="true">⌕</span>
            <strong>No proposals found</strong>
            <span>Try a different search or clear the selected filters.</span>
            <button class="portal-button portal-button--outline" type="button" @click="resetFilters">Clear filters</button>
          </div>
          <div v-else class="portal-proposal-grid" :class="{ 'portal-proposal-grid--list': viewMode === 'list' }">
            <article v-for="proposal in proposals" :key="proposal.id" class="portal-proposal-card">
              <div class="portal-proposal-card__top">
                <span class="portal-proposal-card__type">{{ proposal.project_type || 'Infrastructure project' }}</span>
                <span class="portal-status" :class="statusClass(proposal)">{{ statusLabel(proposal) }}</span>
              </div>
              <h3>{{ proposal.title }}</h3>
              <p class="portal-proposal-card__location">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 18s6-5.3 6-9a6 6 0 1 0-12 0c0 3.7 6 9 6 9Z" /><circle cx="10" cy="9" r="2" /></svg>
                {{ proposal.location || proposal.region || 'Cabuyao City' }}
              </p>
              <p class="portal-proposal-card__summary">{{ proposal.justification || 'Project details are available for public review.' }}</p>
              <div class="portal-proposal-card__facts">
                <div>
                  <span class="portal-fact-icon" aria-hidden="true">₱</span>
                  <span><small>PROPOSED BUDGET</small><strong>{{ formatCurrency(proposal.estimated_cost_php) }}</strong></span>
                </div>
                <div>
                  <span class="portal-fact-icon portal-fact-icon--muted" aria-hidden="true">◷</span>
                  <span><small>CONSULTATION</small><strong>{{ proposal.consultation_status === 'open' ? `${daysRemaining(proposal)} days left` : statusLabel(proposal) }}</strong></span>
                </div>
              </div>
              <div class="portal-proposal-card__footer">
                <span class="portal-recommendation-count">
                  <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M16.5 9.5a6.5 6.5 0 0 1-9.6 5.7L3 16l.8-3.5A6.5 6.5 0 1 1 16.5 9.5Z" /></svg>
                  {{ proposal.approved_recommendations_count || 0 }} recommendations
                </span>
                <span class="portal-proposal-card__date">{{ formatDate(proposal.published_at, { month: 'short', day: 'numeric', year: 'numeric' }) }}</span>
              </div>
              <div class="portal-proposal-card__actions">
                <button class="portal-button portal-button--outline" type="button" @click="openProposal(proposal, 'details')">Details</button>
                <button class="portal-button portal-button--primary" type="button" @click="openProposal(proposal, 'discuss')">
                  Discuss <span aria-hidden="true">→</span>
                </button>
              </div>
            </article>
          </div>

          <nav v-if="proposalLastPage > 1" class="portal-pagination" aria-label="Proposal pages">
            <button type="button" :disabled="proposalPage <= 1" @click="loadProposals(proposalPage - 1)">Previous</button>
            <span>Page {{ proposalPage }} of {{ proposalLastPage }}</span>
            <button type="button" :disabled="proposalPage >= proposalLastPage" @click="loadProposals(proposalPage + 1)">Next</button>
          </nav>
          <p class="portal-benchmark-note">
            <span aria-hidden="true">i</span>
            Unit-cost benchmarking is not available from the current dataset.
          </p>
        </section>
      </main>
    </div>
  </div>

  <ProjectDetailsModal
    :open="Boolean(activeProposal) && modalMode === 'details'"
    :proposal="activeProposal"
    :loading="detailLoading"
    :error="detailError"
    :status-label="statusLabel(activeProposal)"
    :status-class="statusClass(activeProposal)"
    :format-currency="formatCurrency"
    :format-date="formatDate"
    :format-number="formatNumber"
    :budget-benchmark="budgetBenchmark"
    :budget-benchmark-loading="budgetBenchmarkLoading"
    :budget-benchmark-error="budgetBenchmarkError"
    :consultation-open="isConsultationOpen(activeProposal)"
    @close="closeProposal"
    @discuss="openDiscussion"
    @write="openRecommendation"
    @retry-benchmark="loadBudgetBenchmark"
    @retry="retryProposalDetails"
  />
  <PublicFeedbackThreadModal
    :open="Boolean(activeProposal) && modalMode === 'discuss'"
    :proposal="activeProposal"
    :comments="comments"
    :total="commentsTotal"
    :page="commentPage"
    :last-page="commentLastPage"
    :loading="commentsLoading"
    :error="commentsError"
    :sort="commentSort"
    :action-errors="actionErrors"
    :can-participate="canParticipate"
    :user-is-staff="Boolean(authSession.user) && !canParticipate"
    :status-label="statusLabel(activeProposal)"
    :status-class="statusClass(activeProposal)"
    :consultation-open="isConsultationOpen(activeProposal)"
    :format-date="formatDate"
    @close="closeProposal"
    @sort-change="commentSort = $event; loadComments(1)"
    @support="supportRecommendation"
    @delete="deleteRecommendation"
    @write="openRecommendation"
    @page="loadComments"
    @retry="loadComments(commentPage)"
  />
  <SubmitRecommendationModal
    :open="Boolean(activeProposal) && modalMode === 'write'"
    :proposal="activeProposal"
    :description="commentDescription"
    :submitting="commentSubmitting"
    :error="commentSubmitError"
    @update:description="commentDescription = $event"
    @close="closeRecommendation"
    @submit="submitRecommendation"
  />

  <div v-if="authOpen" class="modal-backdrop modal-backdrop--auth" @click.self="closeAuth">
    <section
      class="auth-dialog"
      role="dialog"
      aria-modal="true"
      aria-labelledby="auth-dialog-title"
      tabindex="-1"
      @keydown="handleAuthKeydown"
    >
      <button class="icon-button auth-dialog__close" type="button" aria-label="Close sign-in dialog" @click="closeAuth">
        <svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" /></svg>
      </button>
      <div class="auth-dialog__brand">
        <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 36 36" fill="none"><path d="M5 26.5 18 5l13 21.5H5Z" fill="currentColor" opacity=".16" /><path d="M10 26.5V18h16v8.5M7 30h22M15 18v8.5m6-8.5v8.5M13 13h10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg></span>
        <span>FORUM <small>City of Cabuyao</small></span>
      </div>
      <template v-if="authMode !== 'verify'">
        <p class="eyebrow eyebrow--muted">{{ authMode === 'register' ? 'Join the conversation' : 'Welcome back' }}</p>
        <h2 id="auth-dialog-title">{{ authMode === 'register' ? 'Create your citizen account' : 'Sign in to FORUM' }}</h2>
        <p class="auth-intro">Browse proposals anytime. A verified email is required to post or support recommendations.</p>
        <form class="auth-form" @submit.prevent="submitAuth">
          <label v-if="authMode === 'register'">
            <span>Your name</span>
            <input v-model="authForm.name" type="text" autocomplete="name" maxlength="255" required />
          </label>
          <label>
            <span>Email address</span>
            <input v-model="authForm.email" type="email" autocomplete="email" maxlength="255" required />
          </label>
          <label>
            <span>Password</span>
            <input v-model="authForm.password" type="password" :autocomplete="authMode === 'register' ? 'new-password' : 'current-password'" minlength="8" required />
          </label>
          <label v-if="authMode === 'register'">
            <span>Confirm password</span>
            <input v-model="authForm.password_confirmation" type="password" autocomplete="new-password" minlength="8" required />
          </label>
          <p v-if="authError" class="form-error" role="alert">{{ authError }}</p>
          <button class="button button--primary button--wide" type="submit" :disabled="authLoading">
            {{ authLoading ? 'Please wait…' : authMode === 'register' ? 'Create account' : 'Sign in' }}
          </button>
        </form>
        <p class="auth-switch">
          {{ authMode === 'register' ? 'Already have an account?' : 'New to the community?' }}
          <button type="button" @click="openAuth(authMode === 'register' ? 'login' : 'register')">
            {{ authMode === 'register' ? 'Sign in' : 'Create an account' }}
          </button>
        </p>
      </template>
      <template v-else>
        <p class="eyebrow eyebrow--muted">One more step</p>
        <h2 id="auth-dialog-title">Verify your email</h2>
        <p class="auth-intro">Enter the six-digit code sent to <strong>{{ authForm.email }}</strong>. It expires in 10 minutes.</p>
        <form class="auth-form" @submit.prevent="submitAuth">
          <label>
            <span>Verification code</span>
            <input v-model="authForm.code" class="otp-input" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required />
          </label>
          <p v-if="authMessage" class="form-success" role="status">{{ authMessage }}</p>
          <p v-if="authError" class="form-error" role="alert">{{ authError }}</p>
          <button class="button button--primary button--wide" type="submit" :disabled="authLoading">
            {{ authLoading ? 'Verifying…' : 'Verify and continue' }}
          </button>
        </form>
        <button class="resend-code" type="button" :disabled="authLoading || resendSeconds > 0" @click="resendCode">
          {{ resendSeconds > 0 ? `Request another code in ${resendSeconds}s` : 'Send a new code' }}
        </button>
      </template>
      <p class="auth-privacy">Email verification confirms access to your email address; it does not verify residency.</p>
    </section>
  </div>

  <div v-if="toastMessage" class="toast-message" role="status" aria-live="polite">{{ toastMessage }}</div>
</template>
