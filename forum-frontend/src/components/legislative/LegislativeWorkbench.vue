<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { apiDownload, apiRequest, queryString } from '../../lib/api'
import { clearAuthSession, useAuthSession } from '../../lib/authSession'
import BudgetStatisticsPanel from '../shared/BudgetStatisticsPanel.vue'
import LegislativeEnactmentModal from './LegislativeEnactmentModal.vue'
import LegislativeReviewModal from './LegislativeReviewModal.vue'

const emit = defineEmits(['public-portal'])
const session = useAuthSession()
const activeView = ref('docket')
const activeFilter = ref('all')
const search = ref('')
const dateFrom = ref('')
const dateTo = ref('')
const reviews = ref([])
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
const page = ref(1)
const summary = ref({ total: 0, by_status: {} })
const loading = ref(false)
const summaryLoading = ref(false)
const queueError = ref('')
const summaryError = ref('')
const actionError = ref('')
const modalOpen = ref(false)
const enactmentModalOpen = ref(false)
const detailLoading = ref(false)
const saving = ref(false)
const selectedReview = ref(null)
const pendingDecisionReason = ref('')
let searchTimer
let requestSequence = 0

const filters = [
  { id: 'all', label: 'All Docket Items' },
  { id: 'city_council_review', label: 'For Council Review' },
  { id: 'enacted', label: 'Enacted' },
  { id: 'for_revision', label: 'For Revision' },
  { id: 'rejected', label: 'Rejected' },
]

const visibleCount = computed(() => reviews.value.length)

watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => loadReviews({ resetPage: true }), 300)
})

watch([activeFilter, dateFrom, dateTo], () => loadReviews({ resetPage: true }))

function statusLabel(status) {
  return ({
    city_council_review: 'Council Review',
    rejected: 'Rejected',
    for_revision: 'For Revision',
    enacted: 'Enacted',
  })[status] || status || '—'
}

function statusClass(status) {
  return ({
    city_council_review: 'is-review',
    rejected: 'is-rejected',
    for_revision: 'is-revision',
    enacted: 'is-enacted',
  })[status] || ''
}

function formatCurrency(value) {
  if (value === null || value === undefined || value === '') return '—'
  const amount = Number(value)
  return Number.isFinite(amount)
    ? new Intl.NumberFormat('en-PH', {
      style: 'currency',
      currency: 'PHP',
      maximumFractionDigits: 0,
    }).format(amount)
    : '—'
}

function formatDate(value) {
  if (!value) return '—'
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? '—'
    : new Intl.DateTimeFormat('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }).format(date)
}

async function loadReviews({ resetPage = false } = {}) {
  if (resetPage) page.value = 1
  const sequence = ++requestSequence
  loading.value = true
  queueError.value = ''

  try {
    const result = await apiRequest(`/legislative/reviews${queryString({
      status: activeFilter.value === 'all' ? '' : activeFilter.value,
      search: search.value.trim(),
      date_from: dateFrom.value,
      date_to: dateTo.value,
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

async function loadSummary() {
  summaryLoading.value = true
  summaryError.value = ''
  try {
    const result = await apiRequest('/legislative/summary', { token: session.token })
    summary.value = result.data || { total: 0, by_status: {} }
  } catch (error) {
    summaryError.value = error.message
  } finally {
    summaryLoading.value = false
  }
}

async function openReview(review) {
  selectedReview.value = { ...review }
  modalOpen.value = true
  detailLoading.value = true
  actionError.value = ''
  try {
    const result = await apiRequest(`/legislative/reviews/${review.id}`, { token: session.token })
    selectedReview.value = result.data
  } catch (error) {
    actionError.value = error.message
  } finally {
    detailLoading.value = false
  }
}

async function submitDecision({ decision, fields }) {
  if (!selectedReview.value?.id) return
  saving.value = true
  actionError.value = ''
  try {
    const result = await apiRequest(`/legislative/reviews/${selectedReview.value.id}/decision`, {
      method: 'PATCH',
      body: { ...fields, decision },
      token: session.token,
    })
    selectedReview.value = result.data
    modalOpen.value = false
    enactmentModalOpen.value = false
    await Promise.all([loadReviews(), loadSummary()])
  } catch (error) {
    actionError.value = error.message
  } finally {
    saving.value = false
  }
}

function prepareEnactment({ decision_reason }) {
  pendingDecisionReason.value = decision_reason
  actionError.value = ''
  enactmentModalOpen.value = true
}

function cancelEnactment() {
  enactmentModalOpen.value = false
  actionError.value = ''
}

function closeReview() {
  modalOpen.value = false
  enactmentModalOpen.value = false
}

function confirmEnactment(fields) {
  return submitDecision({
    decision: 'enacted',
    fields: {
      ...fields,
      decision_reason: pendingDecisionReason.value,
    },
  })
}

async function downloadDocument(path, suggestedName) {
  actionError.value = ''
  try {
    const file = await apiDownload(path, { token: session.token })
    const url = URL.createObjectURL(file.blob)
    const anchor = document.createElement('a')
    anchor.href = url
    anchor.download = file.filename || suggestedName
    document.body.appendChild(anchor)
    anchor.click()
    anchor.remove()
    URL.revokeObjectURL(url)
  } catch (error) {
    actionError.value = error.message
  }
}

function changePage(nextPage) {
  if (nextPage < 1 || nextPage > pagination.value.last_page) return
  page.value = nextPage
  loadReviews()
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

onMounted(() => {
  loadReviews()
  loadSummary()
})

onBeforeUnmount(() => clearTimeout(searchTimer))
</script>

<template>
  <div class="legislative-workbench">
    <header class="legislative-topbar">
      <a class="legislative-brand" href="/" @click.prevent="emit('public-portal')">
        <span class="legislative-brand__mark" aria-hidden="true">F</span>
        <span><strong>FORUM</strong><small>LEGISLATIVE PORTAL</small></span>
      </a>
      <div class="legislative-topbar__right">
        <span>{{ session.user?.name || 'Legislative Staff' }} <small>City Council</small></span>
        <button type="button" @click="logout">Sign out</button>
      </div>
    </header>

    <main class="legislative-main">
      <nav class="legislative-nav" aria-label="Legislative portal sections">
        <button :class="{ 'is-active': activeView === 'docket' }" type="button" @click="activeView = 'docket'">
          Review Docket
        </button>
        <button :class="{ 'is-active': activeView === 'budget' }" type="button" @click="activeView = 'budget'">
          Budget Statistics
        </button>
      </nav>

      <section v-if="activeView === 'docket'" class="legislative-docket">
        <header class="legislative-page-heading">
          <div>
            <p class="legislative-eyebrow">4.0 · CITY COUNCIL REVIEW</p>
            <h1>Legislative Docket</h1>
            <p>Review technically validated proposals and record statutory fiscal and policy findings.</p>
          </div>
          <div class="legislative-page-heading__period">Cabuyao City · Local Development Program</div>
        </header>

        <div class="legislative-summary-grid">
          <article class="legislative-summary-card">
            <span>Total docket items</span>
            <strong>{{ summaryLoading ? '…' : summary.total }}</strong>
            <small>All legislative records</small>
          </article>
          <article class="legislative-summary-card">
            <span>For council review</span>
            <strong>{{ summaryLoading ? '…' : summary.by_status?.city_council_review || 0 }}</strong>
            <small>Awaiting a council decision</small>
          </article>
          <article class="legislative-summary-card">
            <span>Enacted</span>
            <strong>{{ summaryLoading ? '…' : summary.by_status?.enacted || 0 }}</strong>
            <small>Approved ordinances</small>
          </article>
          <article class="legislative-summary-card">
            <span>Returned / rejected</span>
            <strong>{{ summaryLoading ? '…' : (summary.by_status?.for_revision || 0) + (summary.by_status?.rejected || 0) }}</strong>
            <small>Recorded council decisions</small>
          </article>
        </div>
        <p v-if="summaryError" class="legislative-alert" role="alert">
          Docket summary could not be loaded: {{ summaryError }}
          <button type="button" @click="loadSummary">Retry</button>
        </p>
        <p v-if="actionError && !modalOpen" class="legislative-alert" role="alert">{{ actionError }}</p>

        <section class="legislative-table-panel" aria-label="Legislative proposal docket">
          <div class="legislative-table-panel__tools">
            <div class="legislative-filter-list" aria-label="Filter by status">
              <button
                v-for="filter in filters"
                :key="filter.id"
                :class="{ 'is-active': activeFilter === filter.id }"
                type="button"
                @click="activeFilter = filter.id"
              >
                {{ filter.label }}
              </button>
            </div>
            <div class="legislative-search-tools">
              <label>
                <span>Search proposals</span>
                <input v-model="search" type="search" placeholder="Search title…" />
              </label>
              <label>
                <span>From</span>
                <input v-model="dateFrom" type="date" />
              </label>
              <label>
                <span>To</span>
                <input v-model="dateTo" type="date" />
              </label>
            </div>
          </div>

          <div v-if="queueError" class="legislative-alert" role="alert">
            {{ queueError }}
            <button type="button" @click="loadReviews">Retry</button>
          </div>
          <p v-else-if="loading && reviews.length === 0" class="legislative-empty" role="status">Loading legislative docket…</p>
          <div v-else-if="reviews.length" class="legislative-table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Proposal</th>
                  <th>Estimated budget</th>
                  <th>Technical feasibility</th>
                  <th>Public input</th>
                  <th>Date received</th>
                  <th>Status</th>
                  <th><span class="legislative-sr-only">Action</span></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="review in reviews" :key="review.id">
                  <td>
                    <strong>{{ review.proposal?.title || 'Untitled proposal' }}</strong>
                    <small>{{ review.proposal?.location || review.proposal?.region || 'Location unavailable' }}</small>
                  </td>
                  <td>{{ formatCurrency(review.proposal?.snapshot?.estimated_cost_php) }}</td>
                  <td>
                    <span v-if="review.technical_audit?.technical_feasibility_score != null">
                      {{ review.technical_audit.technical_feasibility_score }}/100
                    </span>
                    <span v-else>Not scored</span>
                  </td>
                  <td>
                    <strong>{{ review.public_audit?.verified_upvotes || 0 }} upvotes</strong>
                    <small>{{ review.public_audit?.approved_comments_count || 0 }} comments</small>
                  </td>
                  <td>{{ formatDate(review.created_at) }}</td>
                  <td><span class="legislative-status" :class="statusClass(review.status)">{{ statusLabel(review.status) }}</span></td>
                  <td>
                    <button class="legislative-row-action" type="button" @click="openReview(review)">
                      {{ review.status === 'city_council_review' ? 'Review' : 'View Record' }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="legislative-empty">No proposals match these filters.</p>

          <footer class="legislative-table-footer">
            <span>{{ loading ? 'Updating…' : `Showing ${visibleCount} of ${pagination.total} proposals` }}</span>
            <div>
              <button type="button" :disabled="page <= 1 || loading" @click="changePage(page - 1)">Previous</button>
              <span>Page {{ pagination.current_page }} of {{ pagination.last_page }}</span>
              <button type="button" :disabled="page >= pagination.last_page || loading" @click="changePage(page + 1)">Next</button>
            </div>
          </footer>
        </section>
      </section>

      <section v-else class="legislative-budget">
        <BudgetStatisticsPanel :token="session.token" endpoint-prefix="/legislative/planning/dpwh" />
      </section>
    </main>

    <LegislativeReviewModal
      v-if="modalOpen"
      :review="selectedReview"
      :loading="detailLoading"
      :busy="saving"
      :error="actionError"
      @close="closeReview"
      @decide="submitDecision"
      @enact="prepareEnactment"
      @download="downloadDocument"
    />
    <LegislativeEnactmentModal
      v-if="enactmentModalOpen"
      :review="selectedReview"
      :decision-reason="pendingDecisionReason"
      :busy="saving"
      :error="actionError"
      @cancel="cancelEnactment"
      @confirm="confirmEnactment"
    />
  </div>
</template>

<style scoped>
.legislative-workbench {
  min-height: 100vh;
  color: #172033;
  background: #f5f7fb;
  font-family: "Source Sans 3", sans-serif;
}

.legislative-topbar {
  min-height: 68px;
  padding: 11px clamp(18px, 5vw, 64px);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  color: #fff;
  background: #1e40af;
  box-shadow: 0 2px 6px rgb(15 23 42 / 10%);
}

.legislative-brand {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  color: inherit;
  text-decoration: none;
}

.legislative-brand__mark {
  width: 36px;
  height: 36px;
  display: grid;
  place-items: center;
  border: 1px solid rgb(255 255 255 / 45%);
  border-radius: 7px;
  font: 700 18px "Libre Franklin", sans-serif;
}

.legislative-brand strong,
.legislative-brand small {
  display: block;
}

.legislative-brand strong {
  font: 700 13px "Libre Franklin", sans-serif;
  letter-spacing: .14em;
}

.legislative-brand small {
  margin-top: 3px;
  color: #dbeafe;
  font: 9px "Source Code Pro", monospace;
  letter-spacing: .08em;
}

.legislative-topbar__right {
  display: flex;
  align-items: center;
  gap: 17px;
}

.legislative-topbar__right > span {
  font-size: 11px;
  font-weight: 650;
  text-align: right;
}

.legislative-topbar__right small {
  display: block;
  margin-top: 2px;
  color: #dbeafe;
  font-size: 9px;
  font-weight: 400;
}

.legislative-topbar__right button {
  min-height: 33px;
  padding: 6px 10px;
  border: 1px solid rgb(255 255 255 / 45%);
  border-radius: 5px;
  color: #fff;
  background: transparent;
  cursor: pointer;
  font-size: 10px;
}

.legislative-main {
  width: min(100% - 40px, 1420px);
  margin: 0 auto;
  padding: 0 0 40px;
}

.legislative-nav {
  display: flex;
  gap: 22px;
  border-bottom: 1px solid #dbe3ee;
}

.legislative-nav button {
  padding: 17px 3px 14px;
  border: 0;
  border-bottom: 2px solid transparent;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 12px;
  font-weight: 650;
}

.legislative-nav button.is-active {
  border-bottom-color: #1d4ed8;
  color: #1d4ed8;
}

.legislative-docket,
.legislative-budget {
  padding-top: 25px;
}

.legislative-page-heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 20px;
  margin-bottom: 18px;
}

.legislative-eyebrow {
  margin: 0 0 6px;
  color: #1d4ed8;
  font: 600 10px "Source Code Pro", monospace;
  letter-spacing: .09em;
}

.legislative-page-heading h1 {
  margin: 0;
  color: #0f172a;
  font: 700 clamp(23px, 3vw, 29px)/1.25 "Libre Franklin", sans-serif;
}

.legislative-page-heading p:not(.legislative-eyebrow) {
  margin: 7px 0 0;
  color: #64748b;
  font-size: 12px;
}

.legislative-page-heading__period {
  color: #64748b;
  font: 10px "Source Code Pro", monospace;
}

.legislative-summary-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 14px;
}

.legislative-summary-card {
  min-height: 104px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 7px;
  padding: 14px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #fff;
  box-shadow: 0 1px 2px rgb(15 23 42 / 3%);
}

.legislative-summary-card span {
  color: #64748b;
  font-size: 10px;
  font-weight: 650;
}

.legislative-summary-card strong {
  color: #0f172a;
  font: 700 23px "Libre Franklin", sans-serif;
  font-variant-numeric: tabular-nums;
}

.legislative-summary-card small {
  color: #94a3b8;
  font-size: 9px;
}

.legislative-table-panel {
  overflow: hidden;
  border: 1px solid #dbe3ee;
  border-radius: 8px;
  background: #fff;
}

.legislative-table-panel__tools {
  padding: 14px;
  display: grid;
  gap: 13px;
  border-bottom: 1px solid #e2e8f0;
}

.legislative-filter-list {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.legislative-filter-list button {
  padding: 6px 9px;
  border: 1px solid #e2e8f0;
  border-radius: 5px;
  color: #64748b;
  background: #fff;
  cursor: pointer;
  font-size: 10px;
}

.legislative-filter-list button.is-active {
  border-color: #bfdbfe;
  color: #1d4ed8;
  background: #eff6ff;
  font-weight: 650;
}

.legislative-search-tools {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 8px;
}

.legislative-search-tools label {
  display: grid;
  gap: 4px;
  color: #64748b;
  font-size: 9px;
  font-weight: 650;
}

.legislative-search-tools label:first-child {
  flex: 1 1 210px;
}

.legislative-search-tools input {
  min-height: 34px;
  min-width: 130px;
  padding: 6px 8px;
  border: 1px solid #cbd5e1;
  border-radius: 5px;
  color: #172033;
  background: #fff;
  font: 400 11px "Source Sans 3", sans-serif;
}

.legislative-search-tools label:first-child input {
  width: 100%;
}

.legislative-table-wrap {
  overflow-x: auto;
}

.legislative-table-wrap table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
}

.legislative-table-wrap th {
  padding: 10px 12px;
  border-bottom: 1px solid #e2e8f0;
  color: #64748b;
  background: #f8fafc;
  font: 600 9px "Source Code Pro", monospace;
  white-space: nowrap;
}

.legislative-table-wrap td {
  padding: 12px;
  border-bottom: 1px solid #f1f5f9;
  color: #334155;
  font-size: 10px;
  white-space: nowrap;
}

.legislative-table-wrap td:first-child {
  min-width: 190px;
  max-width: 250px;
  white-space: normal;
}

.legislative-table-wrap td strong,
.legislative-table-wrap td small {
  display: block;
}

.legislative-table-wrap td:first-child strong {
  color: #0f172a;
  font-size: 11px;
}

.legislative-table-wrap td small {
  margin-top: 4px;
  color: #94a3b8;
  font-size: 9px;
}

.legislative-status {
  display: inline-flex;
  padding: 4px 7px;
  border: 1px solid #e2e8f0;
  border-radius: 999px;
  color: #475569;
  background: #f8fafc;
  font-size: 9px;
  font-weight: 650;
}

.legislative-status.is-review {
  border-color: #bfdbfe;
  color: #1d4ed8;
  background: #eff6ff;
}

.legislative-status.is-enacted {
  border-color: #a7f3d0;
  color: #047857;
  background: #ecfdf5;
}

.legislative-status.is-revision {
  border-color: #fde68a;
  color: #a16207;
  background: #fffbeb;
}

.legislative-status.is-rejected {
  border-color: #fecaca;
  color: #b91c1c;
  background: #fef2f2;
}

.legislative-row-action {
  padding: 6px 9px;
  border: 1px solid #bfdbfe;
  border-radius: 5px;
  color: #1d4ed8;
  background: #fff;
  cursor: pointer;
  font-size: 9px;
  font-weight: 650;
}

.legislative-row-action:hover {
  background: #eff6ff;
}

.legislative-table-footer {
  min-height: 48px;
  padding: 8px 13px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  color: #64748b;
  font-size: 9px;
}

.legislative-table-footer > div {
  display: flex;
  align-items: center;
  gap: 8px;
}

.legislative-table-footer button {
  min-height: 28px;
  padding: 4px 8px;
  border: 1px solid #cbd5e1;
  border-radius: 4px;
  color: #475569;
  background: #fff;
  cursor: pointer;
  font-size: 9px;
}

.legislative-table-footer button:disabled {
  cursor: default;
  opacity: .5;
}

.legislative-empty {
  padding: 30px 14px;
  color: #64748b;
  font-size: 12px;
  text-align: center;
}

.legislative-alert {
  margin: 12px 0;
  padding: 10px 12px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  border: 1px solid #fecaca;
  border-radius: 6px;
  color: #991b1b;
  background: #fef2f2;
  font-size: 11px;
}

.legislative-alert button {
  padding: 5px 8px;
  border: 0;
  border-radius: 4px;
  color: inherit;
  background: #fff;
  cursor: pointer;
  font-size: 10px;
}

.legislative-sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  clip-path: inset(50%);
}

@media (max-width: 800px) {
  .legislative-summary-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 600px) {
  .legislative-main {
    width: min(100% - 24px, 1420px);
  }

  .legislative-topbar {
    padding-right: 14px;
    padding-left: 14px;
  }

  .legislative-page-heading {
    align-items: flex-start;
    flex-direction: column;
  }

  .legislative-search-tools {
    align-items: stretch;
  }

  .legislative-search-tools label:first-child {
    flex-basis: 100%;
  }

  .legislative-table-footer {
    align-items: flex-start;
    flex-direction: column;
  }
}
</style>
