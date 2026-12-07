<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { apiRequest, queryString } from '../../lib/api'
import { clearAuthSession, useAuthSession } from '../../lib/authSession'
import TechnicalAssessmentModal from './TechnicalAssessmentModal.vue'
import BudgetStatisticsPanel from '../shared/BudgetStatisticsPanel.vue'

const emit = defineEmits(['public-portal'])
const session = useAuthSession()

const activeView = ref('queue')
const activeFilter = ref('all')
const search = ref('')
const dateFilter = ref('all')
const specificDate = ref('')
const reviews = ref([])
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
const page = ref(1)
const loading = ref(false)
const queueError = ref('')
const pageMessage = ref('')
const modalOpen = ref(false)
const selectedReview = ref(null)
const detailLoading = ref(false)
const detailError = ref('')
const budgetBenchmark = ref(null)
const budgetBenchmarkLoading = ref(false)
const budgetBenchmarkError = ref('')
const actionError = ref('')
const claiming = ref(false)
const saving = ref(false)
let requestSequence = 0
let budgetBenchmarkSequence = 0
let searchTimer

const filters = [
  { id: 'all', label: 'All' },
  { id: 'initial', label: 'Initial Review' },
  { id: 'waiting_refinement', label: 'Waiting for Refinement' },
  { id: 'refinement', label: 'Refinement Review' },
  { id: 'revision', label: 'For Revision' },
  { id: 'validated', label: 'Validated' },
]

const visibleReviews = computed(() => reviews.value.filter((review) => {
  if (activeFilter.value === 'initial') {
    return review.review_status === 'pending' && Number(review.review_round) === 1
  }
  if (activeFilter.value === 'waiting_refinement') {
    return review.review_status === 'pending' && Number(review.review_round) > 1
  }
  if (activeFilter.value === 'refinement') {
    return review.review_status === 'under_review' && Number(review.review_round) > 1
  }
  if (activeFilter.value === 'revision') return review.review_status === 'needs_revision'
  if (activeFilter.value === 'validated') return review.review_status === 'reviewed'
  return true
}))

const countLabel = computed(() =>
  `${visibleReviews.value.length} ${visibleReviews.value.length === 1 ? 'review' : 'reviews'}${pagination.value.total ? ` · ${pagination.value.total} total` : ''}`,
)

function localDate(date) {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

function dateFilters() {
  const today = new Date()
  const end = new Date(today)
  let start

  if (dateFilter.value === 'specific') {
    return specificDate.value
      ? { date_from: specificDate.value, date_to: specificDate.value }
      : {}
  }
  if (dateFilter.value === 'week') {
    start = new Date(today)
    start.setDate(today.getDate() - ((today.getDay() + 6) % 7))
  } else if (dateFilter.value === 'last_week') {
    start = new Date(today)
    start.setDate(today.getDate() - ((today.getDay() + 6) % 7) - 7)
    end.setTime(start.getTime())
    end.setDate(start.getDate() + 6)
  } else if (dateFilter.value === 'last_month') {
    start = new Date(today.getFullYear(), today.getMonth() - 1, 1)
    end.setTime(new Date(today.getFullYear(), today.getMonth(), 0).getTime())
  } else if (dateFilter.value === 'last_year') {
    start = new Date(today.getFullYear() - 1, 0, 1)
    end.setTime(new Date(today.getFullYear() - 1, 11, 31).getTime())
  } else {
    return {}
  }

  return { date_from: localDate(start), date_to: localDate(end) }
}

function apiStatus() {
  if (activeFilter.value === 'initial' || activeFilter.value === 'waiting_refinement') return 'pending'
  if (activeFilter.value === 'refinement') return 'under_review'
  if (activeFilter.value === 'revision') return 'needs_revision'
  if (activeFilter.value === 'validated') return 'reviewed'
  return ''
}

function apiReviewPhase() {
  if (activeFilter.value === 'initial') return 'initial'
  if (activeFilter.value === 'waiting_refinement' || activeFilter.value === 'refinement') return 'refinement'
  return ''
}

async function loadQueue({ resetPage = false } = {}) {
  if (resetPage) page.value = 1
  const sequence = ++requestSequence
  loading.value = true
  queueError.value = ''

  try {
    const result = await apiRequest(`/reviewer/technical-reviews${queryString({
      search: search.value.trim(),
      status: apiStatus(),
      review_phase: apiReviewPhase(),
      ...dateFilters(),
      page: page.value,
    })}`, { token: session.token })
    if (sequence !== requestSequence) return
    reviews.value = result.data || []
    pagination.value = {
      current_page: result.current_page || result.meta?.current_page || 1,
      last_page: result.last_page || result.meta?.last_page || 1,
      total: result.total || result.meta?.total || reviews.value.length,
    }
    page.value = pagination.value.current_page
  } catch (error) {
    if (sequence === requestSequence) queueError.value = error.message
  } finally {
    if (sequence === requestSequence) loading.value = false
  }
}

function reviewStatusLabel(review) {
  if (review.review_status === 'pending') {
    return Number(review.review_round) > 1 ? 'Waiting for Refinement' : 'Initial Review'
  }
  if (review.review_status === 'under_review') {
    return Number(review.review_round) > 1 ? 'Refinement Review' : 'Under Review'
  }
  if (review.review_status === 'needs_revision') return 'For Revision'
  if (review.review_status === 'reviewed' && review.decision === 'validated') return 'Validated'
  return 'Reviewed'
}

function reviewStatusClass(review) {
  if (review.review_status === 'needs_revision') return 'review-status--revision'
  if (review.review_status === 'reviewed' && review.decision === 'validated') return 'review-status--validated'
  if (review.review_status === 'under_review') return 'review-status--in-progress'
  return 'review-status--pending'
}

function formatCurrency(value) {
  if (value === null || value === undefined || value === '') return '—'
  const amount = Number(value)
  return Number.isFinite(amount)
    ? new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 0 }).format(amount)
    : '—'
}

function formatDate(value) {
  if (!value) return '—'
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? '—'
    : new Intl.DateTimeFormat('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }).format(date)
}

function proposalCost(review) {
  return review.proposal_snapshot?.estimated_cost_php
}

function selectFilter(filter) {
  activeFilter.value = filter
  loadQueue({ resetPage: true })
}

function selectView(view) {
  activeView.value = view
  pageMessage.value = ''
}

async function fetchReview(id) {
  return apiRequest(`/reviewer/technical-reviews/${id}`, { token: session.token })
}

async function openReview(review) {
  selectedReview.value = { ...review }
  modalOpen.value = true
  detailLoading.value = true
  detailError.value = ''
  actionError.value = ''
  budgetBenchmark.value = null
  budgetBenchmarkError.value = ''
  void loadBudgetBenchmark(review.proposal_id, review.id)

  try {
    const result = await fetchReview(review.id)
    selectedReview.value = result.data
  } catch (error) {
    detailError.value = error.message
  } finally {
    detailLoading.value = false
  }
}

async function loadBudgetBenchmark(proposalId, reviewId) {
  const sequence = ++budgetBenchmarkSequence
  budgetBenchmarkLoading.value = true
  budgetBenchmarkError.value = ''

  try {
    const result = await apiRequest(`/proposals/${proposalId}/budget-benchmark`, {
      token: session.token,
    })
    if (sequence === budgetBenchmarkSequence && String(selectedReview.value?.id) === String(reviewId)) {
      budgetBenchmark.value = result.data
    }
  } catch (error) {
    if (sequence === budgetBenchmarkSequence && String(selectedReview.value?.id) === String(reviewId)) {
      budgetBenchmarkError.value = error.message
    }
  } finally {
    if (sequence === budgetBenchmarkSequence && String(selectedReview.value?.id) === String(reviewId)) {
      budgetBenchmarkLoading.value = false
    }
  }
}

function retryBudgetBenchmark() {
  if (selectedReview.value) {
    void loadBudgetBenchmark(selectedReview.value.proposal_id, selectedReview.value.id)
  }
}

async function retryReview() {
  if (selectedReview.value) await openReview(selectedReview.value)
}

async function claimReview() {
  if (!selectedReview.value?.id) return
  claiming.value = true
  actionError.value = ''
  try {
    await apiRequest(`/reviewer/technical-reviews/${selectedReview.value.id}/claim`, {
      method: 'POST',
      token: session.token,
    })
    const result = await fetchReview(selectedReview.value.id)
    selectedReview.value = result.data
    pageMessage.value = `Review round ${result.data.review_round} claimed.`
    await loadQueue()
  } catch (error) {
    actionError.value = error.message
  } finally {
    claiming.value = false
  }
}

function assessmentRequest(fields, files) {
  const body = new FormData()
  Object.entries(fields).forEach(([key, value]) => {
    const formValue = value === true
      ? '1'
      : value === false
        ? '0'
        : value === null || value === undefined
          ? ''
          : String(value)
    body.append(key, formValue)
  })
  files.forEach((file) => body.append('attachments[]', file))
  body.append('_method', 'PATCH')
  return body
}

async function submitAssessment({ decision, fields, files }) {
  if (!selectedReview.value?.id) return
  saving.value = true
  actionError.value = ''
  try {
    const body = assessmentRequest({ ...fields, decision }, files)
    const result = await apiRequest(
      `/reviewer/technical-reviews/${selectedReview.value.id}/assessment`,
      { method: 'POST', body, token: session.token },
    )
    pageMessage.value = decision === 'validated'
      ? 'Technical review validated and endorsed to the legislative layer.'
      : 'Proposal returned to CPDO for revision.'
    modalOpen.value = false
    selectedReview.value = result.data
    await loadQueue()
  } catch (error) {
    actionError.value = error.message
  } finally {
    saving.value = false
  }
}

async function logout() {
  queueError.value = ''
  try {
    await apiRequest('/auth/logout', { method: 'POST', token: session.token })
    clearAuthSession()
  } catch (error) {
    queueError.value = `Sign out failed: ${error.message}`
  }
}

function changePage(nextPage) {
  if (nextPage < 1 || nextPage > pagination.value.last_page) return
  page.value = nextPage
  loadQueue()
}

function onSearchInput() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => loadQueue({ resetPage: true }), 300)
}

onMounted(() => loadQueue())
onBeforeUnmount(() => clearTimeout(searchTimer))
</script>

<template>
  <div class="technical-workbench">
    <header class="technical-topbar">
      <a class="technical-brand" href="/" @click.prevent="emit('public-portal')">
        <span class="technical-brand__mark" aria-hidden="true">F</span>
        <span><strong>FORUM</strong><small>TECHNICAL REVIEW</small></span>
      </a>
      <div class="technical-topbar__right">
        <div class="technical-topbar__identity">
          <strong>Technical Reviewer (DPWH)</strong>
          <span>DPWH District Engineering &amp; Site Validation · Cabuyao City, Laguna</span>
        </div>
        <button type="button" class="technical-topbar__button" @click="emit('public-portal')">Public portal</button>
        <button type="button" class="technical-topbar__button" @click="logout">Sign out</button>
      </div>
    </header>

    <main class="technical-page">
      <nav class="technical-view-tabs" aria-label="Technical reviewer views">
        <button
          type="button"
          :class="{ 'is-active': activeView === 'queue' }"
          @click="selectView('queue')"
        >
          <span aria-hidden="true">⌖</span> Engineering Queue
        </button>
        <button
          type="button"
          :class="{ 'is-active': activeView === 'statistics' }"
          @click="selectView('statistics')"
        >
          <span aria-hidden="true">▥</span> Budget Statistics
        </button>
      </nav>

      <div v-if="queueError" class="technical-page-alert" role="alert">
        {{ queueError }}
        <button type="button" aria-label="Dismiss error" @click="queueError = ''">×</button>
      </div>
      <div v-if="pageMessage" class="technical-page-message" role="status">
        {{ pageMessage }}
        <button type="button" aria-label="Dismiss message" @click="pageMessage = ''">×</button>
      </div>

      <section v-if="activeView === 'queue'" class="technical-panel">
        <div class="technical-page-heading">
          <div>
            <p class="technical-eyebrow">DPWH · CABUYAO CITY</p>
            <h1>Engineering Validation Queue</h1>
            <p>Verify geotagged surveys, ROW and DENR ECC clearances, soil stability, and DUPA plans before CPDO synthesis.</p>
          </div>
          <span class="technical-count">{{ countLabel }}</span>
        </div>

        <div class="technical-filter-card">
          <div class="technical-filter-row">
            <span class="technical-filter-label">Status:</span>
            <div class="technical-filter-list" role="group" aria-label="Filter technical reviews by status">
              <button
                v-for="filter in filters"
                :key="filter.id"
                type="button"
                :class="{ 'is-selected': activeFilter === filter.id }"
                @click="selectFilter(filter.id)"
              >
                {{ filter.label }}
              </button>
            </div>
          </div>
          <form class="technical-search-row" @submit.prevent="loadQueue({ resetPage: true })">
            <label class="technical-search-box">
              <span aria-hidden="true">⌕</span>
              <input v-model="search" type="search" placeholder="Search project title…" @input="onSearchInput" />
            </label>
            <label class="technical-date-select">
              <span>Date:</span>
              <select v-model="dateFilter" @change="loadQueue({ resetPage: true })">
                <option value="all">All Time</option>
                <option value="week">This Week</option>
                <option value="last_week">Last Week</option>
                <option value="last_month">Last Month</option>
                <option value="last_year">Last Year</option>
                <option value="specific">Specific Date</option>
              </select>
            </label>
            <label v-if="dateFilter === 'specific'" class="technical-specific-date">
              <span class="sr-only">Choose a specific date</span>
              <input v-model="specificDate" type="date" @change="loadQueue({ resetPage: true })" />
            </label>
          </form>
        </div>

        <section class="technical-table-wrap" aria-label="Technical reviews">
          <table class="technical-table">
            <thead>
              <tr>
                <th scope="col">Project</th>
                <th scope="col">AI Benchmark</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Action</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="loading">
                <td colspan="4" class="technical-table-state" role="status">Loading technical reviews…</td>
              </tr>
              <tr v-else-if="visibleReviews.length === 0">
                <td colspan="4" class="technical-table-state">No technical reviews match this status or search.</td>
              </tr>
              <template v-else>
                <tr v-for="review in visibleReviews" :key="review.id">
                  <td>
                    <strong class="technical-project-title">{{ review.proposal_title }}</strong>
                    <span class="technical-project-category">{{ review.proposal_snapshot?.project_type || 'Infrastructure Project' }}</span>
                    <span class="technical-project-meta">
                      {{ review.proposal_snapshot?.target_barangay || review.proposal_location || 'Location unavailable' }}
                      · {{ formatDate(review.submitted_at) }}
                    </span>
                  </td>
                  <td>
                    <button class="technical-benchmark-open" type="button" @click="openReview(review)">
                      View AI benchmark
                    </button>
                    <small class="technical-benchmark-note">Project-level Cabuyao DPWH comparison</small>
                  </td>
                  <td><span class="technical-review-status" :class="reviewStatusClass(review)">{{ reviewStatusLabel(review) }}</span></td>
                  <td class="technical-actions">
                    <button type="button" @click="openReview(review)">
                      {{ review.review_status === 'pending' ? 'Review' : review.review_status === 'under_review' ? 'Continue' : 'View' }}
                    </button>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
          <footer class="technical-pagination">
            <span>Page {{ pagination.current_page }} of {{ pagination.last_page }}</span>
            <div>
              <button type="button" :disabled="loading || pagination.current_page <= 1" @click="changePage(page - 1)">Previous</button>
              <button
                type="button"
                :disabled="loading || pagination.current_page >= pagination.last_page"
                @click="changePage(page + 1)"
              >
                Next
              </button>
            </div>
          </footer>
        </section>
      </section>

      <section v-else class="technical-panel">
        <BudgetStatisticsPanel :token="session.token" endpoint-prefix="/reviewer/planning/dpwh" />
      </section>
    </main>

    <TechnicalAssessmentModal
      :open="modalOpen"
      :review="selectedReview"
      :loading="detailLoading"
      :detail-error="detailError"
      :claiming="claiming"
      :saving="saving"
      :editable="selectedReview?.is_assigned_to_current_user === true"
      :budget-benchmark="budgetBenchmark"
      :budget-benchmark-loading="budgetBenchmarkLoading"
      :budget-benchmark-error="budgetBenchmarkError"
      :error="actionError"
      :token="session.token"
      @close="modalOpen = false"
      @retry="retryReview"
      @claim="claimReview"
      @submit="submitAssessment"
      @retry-budget-benchmark="retryBudgetBenchmark"
    />
  </div>
</template>

<style scoped>
.technical-workbench {
  min-height: 100vh;
  color: #0f172a;
  background: #f8fafc;
  font-family: "Source Sans 3", sans-serif;
}

.technical-topbar {
  min-height: 72px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  padding: 10px clamp(18px, 4vw, 58px);
  border-bottom: 1px solid #1e3a8a;
  color: #fff;
  background: #1e40af;
}

.technical-brand {
  display: inline-flex;
  align-items: center;
  gap: 11px;
  color: inherit;
  text-decoration: none;
}

.technical-brand__mark {
  width: 38px;
  height: 38px;
  display: grid;
  place-items: center;
  border: 1px solid rgb(255 255 255 / 45%);
  border-radius: 7px;
  font: 700 19px "Libre Franklin", sans-serif;
}

.technical-brand strong,
.technical-brand small {
  display: block;
}

.technical-brand strong {
  font: 700 14px "Libre Franklin", sans-serif;
  letter-spacing: .14em;
}

.technical-brand small {
  margin-top: 3px;
  color: #dbeafe;
  font: 600 9px "Source Code Pro", monospace;
  letter-spacing: .08em;
}

.technical-topbar__right {
  display: flex;
  align-items: center;
  gap: 18px;
}

.technical-topbar__identity {
  display: grid;
  gap: 2px;
  text-align: right;
}

.technical-topbar__identity strong {
  font: 600 13px "Libre Franklin", sans-serif;
}

.technical-topbar__identity span {
  color: #dbeafe;
  font-size: 10px;
}

.technical-topbar__button {
  padding: 8px 10px;
  border: 1px solid rgb(255 255 255 / 28%);
  border-radius: 6px;
  color: #fff;
  background: rgb(255 255 255 / 8%);
  cursor: pointer;
  font-size: 11px;
  font-weight: 600;
}

.technical-topbar__button:hover {
  background: rgb(255 255 255 / 16%);
}

.technical-page {
  width: min(100% - 36px, 1280px);
  margin: 0 auto;
  padding: 26px 0 42px;
}

.technical-view-tabs {
  position: sticky;
  top: 0;
  z-index: 3;
  display: inline-flex;
  gap: 4px;
  padding: 4px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: rgb(255 255 255 / 95%);
  box-shadow: 0 2px 6px rgb(15 23 42 / 5%);
  backdrop-filter: blur(8px);
}

.technical-view-tabs button {
  min-height: 38px;
  padding: 8px 13px;
  border: 0;
  border-radius: 6px;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 12px;
  font-weight: 700;
}

.technical-view-tabs button span {
  margin-right: 5px;
  font-size: 15px;
}

.technical-view-tabs button.is-active {
  color: #fff;
  background: #2563eb;
}

.technical-panel {
  display: grid;
  gap: 20px;
  margin-top: 25px;
}

.technical-page-heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 18px;
}

.technical-eyebrow {
  margin: 0 0 6px;
  color: #1d4ed8;
  font: 600 10px/1.4 "Source Code Pro", monospace;
  letter-spacing: .1em;
}

.technical-page-heading h1 {
  margin: 0;
  color: #0f172a;
  font: 700 clamp(23px, 3vw, 28px)/1.25 "Libre Franklin", sans-serif;
  letter-spacing: -.3px;
}

.technical-page-heading p:not(.technical-eyebrow) {
  max-width: 720px;
  margin: 7px 0 0;
  color: #64748b;
  font-size: 13px;
  line-height: 1.5;
}

.technical-count {
  flex: 0 0 auto;
  color: #64748b;
  font-size: 11px;
}

.technical-filter-card {
  display: grid;
  gap: 13px;
  padding: 14px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #fff;
}

.technical-filter-row,
.technical-filter-list,
.technical-search-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}

.technical-filter-label {
  color: #64748b;
  font-size: 11px;
  font-weight: 700;
}

.technical-filter-list button {
  min-height: 29px;
  padding: 5px 10px;
  border: 1px solid #e2e8f0;
  border-radius: 999px;
  color: #475569;
  background: #f1f5f9;
  cursor: pointer;
  font-size: 10px;
  font-weight: 600;
}

.technical-filter-list button:hover {
  border-color: #bfdbfe;
  color: #1d4ed8;
  background: #eff6ff;
}

.technical-filter-list button.is-selected {
  border-color: #2563eb;
  color: #fff;
  background: #2563eb;
}

.technical-search-row {
  justify-content: flex-end;
}

.technical-search-box {
  min-width: 230px;
  flex: 1 1 260px;
  display: flex;
  align-items: center;
  gap: 7px;
  padding: 0 10px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #64748b;
}

.technical-search-box > span {
  font-size: 19px;
  line-height: 1;
}

.technical-search-box input {
  width: 100%;
  min-height: 36px;
  border: 0;
  outline: 0;
  color: #0f172a;
  background: transparent;
  font-size: 12px;
}

.technical-date-select {
  display: flex;
  align-items: center;
  gap: 7px;
  color: #64748b;
  font-size: 10px;
  font-weight: 700;
}

.technical-date-select select,
.technical-specific-date input,
.technical-chart-card select {
  min-height: 36px;
  padding: 6px 9px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #334155;
  background: #fff;
  font: 500 11px "Source Sans 3", sans-serif;
}

.technical-table-wrap {
  overflow: hidden;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #fff;
}

.technical-table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
}

.technical-table th {
  padding: 12px 15px;
  border-bottom: 1px solid #e2e8f0;
  color: #64748b;
  background: #f8fafc;
  font: 600 10px "Source Code Pro", monospace;
  letter-spacing: .06em;
  text-transform: uppercase;
}

.technical-table td {
  padding: 13px 15px;
  border-bottom: 1px solid #f1f5f9;
  color: #475569;
  font-size: 12px;
  vertical-align: middle;
}

.technical-table tbody tr:last-child td {
  border-bottom: 0;
}

.technical-project-title,
.technical-project-category,
.technical-project-meta {
  display: block;
}

.technical-project-title {
  color: #0f172a;
  font-size: 12px;
  font-weight: 700;
}

.technical-project-category {
  margin-top: 3px;
  color: #1d4ed8;
  font-size: 10px;
  font-weight: 600;
}

.technical-project-meta {
  margin-top: 3px;
  color: #64748b;
  font-size: 10px;
}

.technical-benchmark-open {
  padding: 0;
  border: 0;
  color: #1d4ed8;
  background: transparent;
  cursor: pointer;
  font-size: 11px;
  font-weight: 700;
}

.technical-benchmark-open:hover {
  text-decoration: underline;
}

.technical-table td small.technical-benchmark-note {
  display: block;
  margin-top: 3px;
  color: #94a3b8;
  font-size: 9px;
}

.technical-review-status {
  display: inline-flex;
  padding: 5px 8px;
  border: 1px solid #bfdbfe;
  border-radius: 999px;
  color: #1d4ed8;
  background: #eff6ff;
  font-size: 9px;
  font-weight: 700;
  white-space: nowrap;
}

.review-status--in-progress {
  border-color: #fde68a;
  color: #a16207;
  background: #fffbeb;
}

.review-status--revision {
  border-color: #fecaca;
  color: #b91c1c;
  background: #fef2f2;
}

.review-status--validated {
  border-color: #a7f3d0;
  color: #047857;
  background: #ecfdf5;
}

.technical-actions {
  text-align: right;
}

.technical-actions button {
  padding: 6px 10px;
  border: 1px solid #bfdbfe;
  border-radius: 5px;
  color: #1d4ed8;
  background: #fff;
  cursor: pointer;
  font-size: 10px;
  font-weight: 700;
}

.technical-actions button:hover {
  background: #eff6ff;
}

.technical-table-state {
  height: 125px;
  color: #64748b !important;
  text-align: center;
}

.technical-pagination {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 14px;
  border-top: 1px solid #e2e8f0;
  color: #64748b;
  font-size: 10px;
}

.technical-pagination div {
  display: flex;
  gap: 7px;
}

.technical-pagination button {
  min-height: 29px;
  padding: 5px 9px;
  border: 1px solid #cbd5e1;
  border-radius: 5px;
  color: #334155;
  background: #fff;
  cursor: pointer;
  font-size: 10px;
}

.technical-pagination button:disabled {
  cursor: not-allowed;
  opacity: .5;
}

.technical-page-alert,
.technical-page-message {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-top: 15px;
  padding: 10px 12px;
  border: 1px solid #fecaca;
  border-radius: 7px;
  color: #991b1b;
  background: #fef2f2;
  font-size: 12px;
}

.technical-page-message {
  border-color: #a7f3d0;
  color: #065f46;
  background: #ecfdf5;
}

.technical-page-alert button,
.technical-page-message button {
  flex: 0 0 auto;
  padding: 4px 8px;
  border: 0;
  border-radius: 4px;
  color: inherit;
  background: rgb(255 255 255 / 65%);
  cursor: pointer;
  font-size: 10px;
}

.technical-stat-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
}

.technical-stat-grid article {
  min-height: 120px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 8px;
  padding: 15px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #fff;
}

.technical-stat-grid article span {
  color: #64748b;
  font-size: 11px;
  font-weight: 600;
}

.technical-stat-grid article strong {
  color: #0f172a;
  font: 700 20px "Libre Franklin", sans-serif;
  font-variant-numeric: tabular-nums;
}

.technical-stat-grid article small {
  color: #64748b;
  font-size: 9px;
}

.technical-stat-grid .technical-stat-card--unavailable strong {
  color: #64748b;
  font-size: 16px;
}

.technical-chart-card {
  padding: 18px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #fff;
}

.technical-chart-card header {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}

.technical-chart-card h2 {
  margin: 0;
  color: #0f172a;
  font: 600 15px "Libre Franklin", sans-serif;
}

.technical-chart-card header p {
  margin: 5px 0 0;
  color: #64748b;
  font-size: 11px;
}

.technical-chart {
  height: 270px;
  display: grid;
  grid-template-columns: 58px 1fr;
  gap: 10px;
  margin-top: 20px;
}

.technical-chart__axis {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding-bottom: 30px;
  color: #94a3b8;
  font: 9px "Source Code Pro", monospace;
  text-align: right;
}

.technical-chart__plot {
  display: flex;
  align-items: stretch;
  justify-content: space-around;
  gap: 10px;
  border-bottom: 1px solid #cbd5e1;
  background: repeating-linear-gradient(to bottom, transparent 0, transparent 32%, #f1f5f9 32.5%, transparent 33%);
}

.technical-chart__year {
  min-width: 40px;
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-end;
  gap: 5px;
}

.technical-chart__bar-wrap {
  width: min(42px, 68%);
  height: calc(100% - 42px);
  display: flex;
  align-items: flex-end;
}

.technical-chart__bar {
  width: 100%;
  display: flex;
  flex-direction: column-reverse;
  overflow: hidden;
  border-radius: 4px 4px 0 0;
  background: #dbeafe;
  transition: height 180ms ease-out;
}

.technical-chart__bar span {
  width: 100%;
  display: block;
}

.technical-chart__bar span.technical-chart__single {
  height: 100%;
}

.technical-chart__year strong {
  color: #475569;
  font: 600 10px "Source Code Pro", monospace;
}

.technical-chart__year small {
  color: #64748b;
  font-size: 9px;
}

.technical-chart-legend {
  display: flex;
  flex-wrap: wrap;
  gap: 10px 15px;
  margin: 15px 0 0 68px;
}

.technical-chart-legend span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: #475569;
  font-size: 9px;
}

.technical-chart-legend i {
  width: 9px;
  height: 9px;
  border-radius: 2px;
}

.technical-dataset-note {
  margin: 13px 0 0;
  padding-top: 10px;
  border-top: 1px solid #f1f5f9;
  color: #64748b;
  font-size: 9px;
  line-height: 1.5;
}

.technical-statistics-loading,
.technical-chart-empty {
  padding: 45px 15px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  color: #64748b;
  background: #fff;
  text-align: center;
  font-size: 12px;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  clip-path: inset(50%);
}

@media (max-width: 900px) {
  .technical-stat-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .technical-table-wrap {
    overflow-x: auto;
  }

  .technical-table {
    min-width: 760px;
  }
}

@media (max-width: 600px) {
  .technical-topbar {
    align-items: flex-start;
    padding: 12px 15px;
  }

  .technical-topbar__right {
    gap: 7px;
  }

  .technical-topbar__identity {
    display: none;
  }

  .technical-topbar__button {
    padding: 7px;
    font-size: 9px;
  }

  .technical-page {
    width: calc(100% - 28px);
    padding-top: 18px;
  }

  .technical-view-tabs button {
    padding: 7px 9px;
    font-size: 10px;
  }

  .technical-page-heading {
    align-items: flex-start;
    flex-direction: column;
  }

  .technical-search-row {
    align-items: stretch;
    flex-direction: column;
  }

  .technical-date-select {
    justify-content: space-between;
  }

  .technical-date-select select,
  .technical-specific-date input {
    flex: 1;
  }

  .technical-stat-grid {
    grid-template-columns: 1fr;
  }

  .technical-stat-grid article {
    min-height: 100px;
  }

  .technical-chart-card {
    padding: 14px;
  }

  .technical-chart-card header {
    flex-direction: column;
  }

  .technical-chart {
    grid-template-columns: 44px 1fr;
  }

  .technical-chart-legend {
    margin-left: 0;
  }
}
</style>
