<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { apiRequest, queryString } from '../../lib/api'
import { clearAuthSession, useAuthSession } from '../../lib/authSession'
import CpdoBenchmarkModal from './CpdoBenchmarkModal.vue'
import CpdoProposalModal from './CpdoProposalModal.vue'
import CpdoSynthesisModal from './CpdoSynthesisModal.vue'
import BudgetStatisticsPanel from '../shared/BudgetStatisticsPanel.vue'

const emit = defineEmits(['public-portal'])
const session = useAuthSession()

const activeView = ref('planner')
const activeFilter = ref('all')
const search = ref('')
const dateFilter = ref('all')
const specificDate = ref('')
const proposals = ref([])
const pagination = ref({ current_page: 1, last_page: 1, total: 0 })
const page = ref(1)
const loading = ref(false)
const saving = ref(false)
const submitting = ref(false)
const pageError = ref('')
const pageMessage = ref('')
const benchmarkError = ref('')
const budgetAnalysis = ref(null)
const budgetAnalysisLoading = ref(false)
const budgetAnalysisError = ref('')
const selectedProposal = ref(null)
const editorOpen = ref(false)
const benchmarkOpen = ref(false)
const synthesisOpen = ref(false)
const editorRevision = ref(false)
const synthesisEditable = ref(false)
const synthesisWorkspace = ref(null)
const recommendations = ref([])
const synthesisLoading = ref(false)
const synthesisSaving = ref(false)
const analysisRequesting = ref(false)
const synthesisError = ref('')
const recommendationsError = ref('')
const briefMarkdown = ref('')
const briefVersion = ref(null)
let requestSequence = 0
let analysisPollTimer

const filters = [
  { id: 'all', label: 'All' },
  { id: 'draft', label: 'Draft' },
  { id: 'public_technical', label: 'Public & Technical Review' },
  { id: 'ready', label: 'Ready for Synthesis' },
  { id: 'revision', label: 'For Revision' },
  { id: 'enacted', label: 'Enacted' },
]

const visibleProposals = computed(() => proposals.value.filter((proposal) => {
  if (activeFilter.value === 'public_technical') {
    return ['public_review', 'technical_review'].includes(proposal.portal_status)
  }
  if (activeFilter.value === 'ready') return isReadyForSynthesis(proposal)
  return true
}))

const countLabel = computed(() => {
  const total = pagination.value.total
  return `${visibleProposals.value.length} ${visibleProposals.value.length === 1 ? 'proposal' : 'proposals'}${total ? ` · ${total} total` : ''}`
})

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

function apiStatusFilter() {
  if (activeFilter.value === 'draft') return 'draft'
  if (activeFilter.value === 'ready') return 'expired'
  if (activeFilter.value === 'revision') return 'for_revision'
  if (activeFilter.value === 'enacted') return 'enacted'
  return ''
}

async function loadProposals({ resetPage = false } = {}) {
  if (resetPage) page.value = 1
  const sequence = ++requestSequence
  loading.value = true
  pageError.value = ''

  try {
    const params = {
      search: search.value.trim(),
      ...dateFilters(),
      status: apiStatusFilter(),
      page: page.value,
    }
    const result = await apiRequest(`/cpdo/proposals${queryString(params)}`, { token: session.token })
    if (sequence !== requestSequence) return
    proposals.value = result.data || []
    pagination.value = result.meta || { current_page: 1, last_page: 1, total: proposals.value.length }
  } catch (error) {
    if (sequence === requestSequence) pageError.value = error.message
  } finally {
    if (sequence === requestSequence) loading.value = false
  }
}

function isReadyForSynthesis(proposal) {
  return proposal.portal_status === 'expired'
    && proposal.technical_review_status === 'validated'
    && !proposal.legislative_review_status
}

function statusLabel(proposal) {
  if (proposal.portal_status === 'draft') return 'Draft'
  if (proposal.portal_status === 'for_revision') return 'For Revision'
  if (proposal.portal_status === 'enacted') return 'Enacted'
  if (proposal.portal_status === 'rejected') return 'Rejected'
  if (proposal.portal_status === 'legislative_review') return 'City Council Review'
  if (proposal.portal_status === 'technical_review' || proposal.portal_status === 'public_review') {
    return 'Public & Technical Review'
  }
  if (isReadyForSynthesis(proposal)) return 'Ready for Synthesis'
  if (proposal.portal_status === 'expired') return 'Consultation Closed'
  return 'In Progress'
}

function statusClass(proposal) {
  if (proposal.portal_status === 'draft') return 'status--draft'
  if (proposal.portal_status === 'for_revision' || proposal.portal_status === 'rejected') return 'status--revision'
  if (proposal.portal_status === 'enacted') return 'status--enacted'
  if (isReadyForSynthesis(proposal)) return 'status--ready'
  if (proposal.portal_status === 'legislative_review') return 'status--legislative'
  return 'status--review'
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

function selectFilter(filter) {
  activeFilter.value = filter
  loadProposals({ resetPage: true })
}

function selectView(view) {
  activeView.value = view
  pageMessage.value = ''
}

function openNewProposal() {
  selectedProposal.value = null
  editorRevision.value = false
  pageError.value = ''
  editorOpen.value = true
}

async function getProposalWorkspace(proposalId) {
  return apiRequest(`/cpdo/proposals/${proposalId}/workspace`, { token: session.token })
}

function proposalSaveRequest(fields, attachments = [], proposalId = null) {
  if (!attachments.length) {
    return {
      method: proposalId ? 'PATCH' : 'POST',
      body: fields,
    }
  }

  const body = new FormData()
  Object.entries(fields).forEach(([key, value]) => {
    if (value !== undefined) body.append(key, value === null ? '' : String(value))
  })
  attachments.forEach((file) => body.append('attachments[]', file))
  if (proposalId) body.append('_method', 'PATCH')

  return { method: 'POST', body }
}

async function openEditor(proposal) {
  pageError.value = ''
  pageMessage.value = ''
  editorRevision.value = proposal.portal_status === 'for_revision'
  try {
    const result = await getProposalWorkspace(proposal.id)
    selectedProposal.value = result.data.proposal
    editorOpen.value = true
  } catch (error) {
    pageError.value = `Proposal details could not be loaded: ${error.message}`
  }
}

function openBenchmark(proposal) {
  selectedProposal.value = { ...proposal }
  benchmarkError.value = ''
  budgetAnalysis.value = null
  budgetAnalysisError.value = ''
  benchmarkOpen.value = true
  loadBudgetAnalysis(proposal)
}

async function loadBudgetAnalysis(proposal) {
  budgetAnalysisLoading.value = true
  budgetAnalysisError.value = ''

  try {
    const result = await apiRequest(
      `/cpdo/proposals/${proposal.id}/budget-analysis`,
      { token: session.token },
    )
    const stored = result.data
    const currentEstimate = proposal.estimated_cost_php == null ? null : Number(proposal.estimated_cost_php)
    const storedEstimate = stored?.source_snapshot?.candidate_estimated_cost_php ?? null
    const isCurrent = stored
      && stored.source_snapshot?.project_type === (proposal.project_type || '')
      && storedEstimate === currentEstimate

    if (isCurrent) {
      budgetAnalysis.value = stored
      if (stored.status === 'failed') budgetAnalysisError.value = stored.error_message || 'Budget analysis failed.'
      return
    }

    await requestBudgetAnalysis(proposal.id)
  } catch (error) {
    budgetAnalysisError.value = error.message
  } finally {
    budgetAnalysisLoading.value = false
  }
}

async function requestBudgetAnalysis(proposalId = selectedProposal.value?.id) {
  if (!proposalId) return
  budgetAnalysisLoading.value = true
  budgetAnalysisError.value = ''

  try {
    const result = await apiRequest(
      `/cpdo/proposals/${proposalId}/budget-analysis`,
      { method: 'POST', token: session.token },
    )
    budgetAnalysis.value = result.data
  } catch (error) {
    budgetAnalysisError.value = error.message
  } finally {
    budgetAnalysisLoading.value = false
  }
}

function editSelectedProposal() {
  const proposal = selectedProposal.value
  benchmarkOpen.value = false
  if (proposal) openEditor(proposal)
}

async function saveProposal({ fields, attachments }) {
  saving.value = true
  pageError.value = ''
  pageMessage.value = ''
  const existing = selectedProposal.value
  const request = proposalSaveRequest(fields, attachments, existing?.id || null)

  try {
    const result = existing?.id
      ? await apiRequest(`/cpdo/proposals/${existing.id}`, {
        ...request,
        token: session.token,
      })
      : await apiRequest('/cpdo/proposals', {
        ...request,
        token: session.token,
      })
    selectedProposal.value = result.data
  } catch (error) {
    pageError.value = error.message
    saving.value = false
    return
  }

  editorOpen.value = false
  saving.value = false
  await loadProposals()

  if (editorRevision.value) {
    try {
      await apiRequest(`/cpdo/proposals/${selectedProposal.value.id}/technical-review`, {
        method: 'POST',
        token: session.token,
      })
      pageMessage.value = 'Proposal revision saved and resubmitted for technical review.'
      await loadProposals()
    } catch (error) {
      pageError.value = `The revised proposal was saved, but technical review submission failed: ${error.message}`
      await loadProposals()
    }
    return
  }

  benchmarkError.value = ''
  benchmarkOpen.value = true
}

async function publishAndSubmit() {
  if (!selectedProposal.value?.id) return
  submitting.value = true
  benchmarkError.value = ''

  try {
    if ((selectedProposal.value.proposal_status || selectedProposal.value.status) !== 'published') {
      const publishResult = await apiRequest(
        `/cpdo/proposals/${selectedProposal.value.id}/publish`,
        { method: 'POST', token: session.token },
      )
      selectedProposal.value = publishResult.data
    }
  } catch (error) {
    benchmarkError.value = error.message
    submitting.value = false
    return
  }

  try {
    await apiRequest(`/cpdo/proposals/${selectedProposal.value.id}/technical-review`, {
      method: 'POST',
      token: session.token,
    })
    benchmarkOpen.value = false
    pageMessage.value = 'Proposal published and submitted for technical review.'
    await loadProposals()
  } catch (error) {
    benchmarkError.value = `The proposal is published, but technical review submission failed: ${error.message}`
    await loadProposals()
    const current = proposals.value.find((proposal) => proposal.id === selectedProposal.value.id)
    if (current) selectedProposal.value = { ...selectedProposal.value, ...current }
  } finally {
    submitting.value = false
  }
}

async function openSynthesis(proposal, editable) {
  clearTimeout(analysisPollTimer)
  selectedProposal.value = { ...proposal }
  synthesisEditable.value = editable
  synthesisWorkspace.value = null
  recommendations.value = []
  synthesisLoading.value = true
  synthesisError.value = ''
  recommendationsError.value = ''
  briefMarkdown.value = ''
  briefVersion.value = null
  analysisRequesting.value = false
  synthesisOpen.value = true

  const [workspaceResult, recommendationsResult] = await Promise.allSettled([
    getProposalWorkspace(proposal.id),
    apiRequest(`/proposals/${proposal.id}/comments?category=recommendation&sort=top`, { token: session.token }),
  ])
  synthesisLoading.value = false

  if (workspaceResult.status === 'rejected') {
    synthesisError.value = workspaceResult.reason.message
    return
  }

  synthesisWorkspace.value = workspaceResult.value.data
  selectedProposal.value = workspaceResult.value.data.proposal
  if (['pending', 'running'].includes(synthesisWorkspace.value.public_concern_analysis?.status)) {
    scheduleConcernAnalysisPoll(proposal.id)
  }
  if (recommendationsResult.status === 'rejected') {
    recommendationsError.value = recommendationsResult.reason.message
  } else {
    recommendations.value = recommendationsResult.value.data || []
  }
}

async function retrySynthesis() {
  if (!selectedProposal.value) return
  await openSynthesis(selectedProposal.value, synthesisEditable.value)
}

function updateConcernAnalysis(analysis) {
  if (synthesisWorkspace.value) {
    synthesisWorkspace.value.public_concern_analysis = analysis
  }
}

function scheduleConcernAnalysisPoll(proposalId) {
  clearTimeout(analysisPollTimer)
  analysisPollTimer = setTimeout(() => pollConcernAnalysis(proposalId), 1800)
}

async function pollConcernAnalysis(proposalId) {
  if (!synthesisOpen.value || selectedProposal.value?.id !== proposalId) return

  try {
    const result = await apiRequest(
      `/cpdo/proposals/${proposalId}/concern-analysis`,
      { token: session.token },
    )
    updateConcernAnalysis(result.data)
    if (['pending', 'running'].includes(result.data?.status)) {
      scheduleConcernAnalysisPoll(proposalId)
    }
  } catch (error) {
    synthesisError.value = `Synthesis status could not be refreshed: ${error.message}`
  }
}

async function generateConcernAnalysis() {
  if (!selectedProposal.value?.id) return
  synthesisError.value = ''
  analysisRequesting.value = true
  try {
    const result = await apiRequest(
      `/cpdo/proposals/${selectedProposal.value.id}/concern-analysis`,
      { method: 'POST', token: session.token },
    )
    updateConcernAnalysis(result.data)
    if (['pending', 'running'].includes(result.data?.status)) {
      scheduleConcernAnalysisPoll(selectedProposal.value.id)
    }
  } catch (error) {
    synthesisError.value = error.message
  } finally {
    analysisRequesting.value = false
  }
}

function closeSynthesis() {
  synthesisOpen.value = false
  clearTimeout(analysisPollTimer)
}

async function saveSynthesis({ justification, attachments }) {
  const proposal = synthesisWorkspace.value?.proposal
  if (!proposal?.id) return

  synthesisSaving.value = true
  synthesisError.value = ''
  let savedChanges = false
  try {
    if (justification !== (proposal.justification || '') || attachments.length) {
      const request = proposalSaveRequest({ justification }, attachments, proposal.id)
      const updateResult = await apiRequest(`/cpdo/proposals/${proposal.id}`, {
        ...request,
        token: session.token,
      })
      synthesisWorkspace.value.proposal = updateResult.data
      selectedProposal.value = updateResult.data
      savedChanges = true
    }

    const briefResult = await apiRequest(`/cpdo/proposals/${proposal.id}/brief`, {
      method: 'POST',
      token: session.token,
    })
    briefMarkdown.value = briefResult.data.brief_markdown
    briefVersion.value = briefResult.data.version
    pageMessage.value = `Evidence-based brief saved as proposal version ${briefResult.data.version}.`
    await loadProposals()
  } catch (error) {
    synthesisError.value = savedChanges
      ? `Proposal changes were saved, but brief generation failed: ${error.message}`
      : error.message
  } finally {
    synthesisSaving.value = false
  }
}

async function logout() {
  pageError.value = ''
  try {
    await apiRequest('/auth/logout', { method: 'POST', token: session.token })
    clearAuthSession()
  } catch (error) {
    pageError.value = `Sign out failed: ${error.message}`
  }
}

function changePage(nextPage) {
  if (nextPage < 1 || nextPage > pagination.value.last_page) return
  page.value = nextPage
  loadProposals()
}

let searchTimer
function onSearchInput() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => loadProposals({ resetPage: true }), 300)
}

onMounted(() => loadProposals())
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(analysisPollTimer)
})
</script>

<template>
  <div class="cpdo-workbench">
    <header class="cpdo-topbar">
      <a class="cpdo-brand" href="/" @click.prevent="emit('public-portal')">
        <span class="cpdo-brand__mark" aria-hidden="true">F</span>
        <span>
          <strong>FORUM</strong>
          <small>CPDO WORKBENCH</small>
        </span>
      </a>
      <div class="cpdo-topbar__right">
        <div class="cpdo-user-label">
          <strong>CPDO Planner</strong>
          <span>Cabuyao City, Laguna · City-locked</span>
        </div>
        <button class="cpdo-topbar__button" type="button" @click="emit('public-portal')">Public portal</button>
        <button class="cpdo-topbar__button cpdologout" type="button" @click="logout">Sign out</button>
      </div>
    </header>

    <main class="cpdo-page">
      <nav class="cpdo-view-tabs" aria-label="Workbench views">
        <button
          type="button"
          :class="{ 'is-active': activeView === 'planner' }"
          @click="selectView('planner')"
        >
          <span aria-hidden="true">⌂</span> Planner Workbench
        </button>
        <button
          type="button"
          :class="{ 'is-active': activeView === 'budget' }"
          @click="selectView('budget')"
        >
          <span aria-hidden="true">▥</span> Budget Statistics
        </button>
      </nav>

      <div v-if="pageError" class="cpdo-page-alert" role="alert">
        {{ pageError }}
        <button type="button" aria-label="Dismiss error" @click="pageError = ''">×</button>
      </div>
      <div v-if="pageMessage" class="cpdo-page-message" role="status">
        {{ pageMessage }}
        <button type="button" aria-label="Dismiss message" @click="pageMessage = ''">×</button>
      </div>

      <section v-if="activeView === 'planner'" class="cpdo-panel">
        <div class="cpdo-page-heading">
          <div>
            <p class="cpdo-eyebrow">PLANNING &amp; DEVELOPMENT</p>
            <h1>Infrastructure Pipeline</h1>
            <p>Create proposals, benchmark available data, and synthesize public &amp; technical feedback.</p>
          </div>
          <span class="cpdo-count">{{ countLabel }}</span>
        </div>

        <div class="cpdo-filter-card">
          <div class="cpdo-filter-row">
            <span class="cpdo-filter-label">Status:</span>
            <div class="cpdo-filter-list" role="group" aria-label="Filter proposals by status">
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
          <form class="cpdo-search-row" @submit.prevent="loadProposals({ resetPage: true })">
            <label class="cpdo-search-box">
              <span aria-hidden="true">⌕</span>
              <input v-model="search" type="search" placeholder="Search project title…" @input="onSearchInput" />
            </label>
            <label class="cpdo-date-select">
              <span>Proposed Date</span>
              <select v-model="dateFilter" @change="loadProposals({ resetPage: true })">
                <option value="all">All Time</option>
                <option value="week">This Week</option>
                <option value="last_week">Last Week</option>
                <option value="last_month">Last Month</option>
                <option value="last_year">Last Year</option>
                <option value="specific">Specific Date</option>
              </select>
            </label>
            <label v-if="dateFilter === 'specific'" class="cpdo-specific-date">
              <span class="sr-only">Choose a specific date</span>
              <input v-model="specificDate" type="date" @change="loadProposals({ resetPage: true })" />
            </label>
            <button class="cpdo-create-button" type="button" @click="openNewProposal">
              <span aria-hidden="true">＋</span> Create Proposal
            </button>
          </form>
        </div>

        <div class="cpdo-table-wrap">
          <table class="cpdo-table">
            <thead>
              <tr>
                <th scope="col">Proposal</th>
                <th scope="col">Budget</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="loading">
                <td colspan="4" class="cpdo-table-state" role="status">Loading proposals…</td>
              </tr>
              <tr v-else-if="visibleProposals.length === 0">
                <td colspan="4" class="cpdo-table-state">
                  No proposals match this view. Try another status or search.
                </td>
              </tr>
              <template v-else>
                <tr v-for="proposal in visibleProposals" :key="proposal.id">
                  <td>
                    <strong class="cpdo-project-title">{{ proposal.title }}</strong>
                    <span class="cpdo-project-location">{{ proposal.location || 'Location not provided' }}</span>
                  </td>
                  <td class="cpdo-currency">{{ formatCurrency(proposal.estimated_cost_php) }}</td>
                  <td><span class="cpdo-status" :class="statusClass(proposal)">{{ statusLabel(proposal) }}</span></td>
                  <td class="cpdo-actions">
                    <template v-if="proposal.portal_status === 'draft'">
                      <button type="button" @click="openEditor(proposal)">Edit</button>
                      <button type="button" @click="openBenchmark(proposal)">Benchmark</button>
                    </template>
                    <template v-else-if="proposal.portal_status === 'for_revision'">
                      <button type="button" @click="openEditor(proposal)">Revise</button>
                    </template>
                    <template v-else-if="isReadyForSynthesis(proposal)">
                      <button type="button" @click="openSynthesis(proposal, true)">Synthesize</button>
                    </template>
                    <template v-else>
                      <button type="button" @click="openSynthesis(proposal, false)">View</button>
                    </template>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
          <footer class="cpdo-pagination">
            <span>Page {{ pagination.current_page }} of {{ pagination.last_page }}</span>
            <div>
              <button type="button" :disabled="loading || pagination.current_page <= 1" @click="changePage(page - 1)">
                Previous
              </button>
              <button
                type="button"
                :disabled="loading || pagination.current_page >= pagination.last_page"
                @click="changePage(page + 1)"
              >
                Next
              </button>
            </div>
          </footer>
        </div>
      </section>

      <section v-else class="cpdo-panel">
        <BudgetStatisticsPanel :token="session.token" endpoint-prefix="/cpdo/planning/dpwh" />
      </section>
    </main>

    <CpdoProposalModal
      :open="editorOpen"
      :proposal="selectedProposal"
      :saving="saving"
      :revision="editorRevision"
      :token="session.token"
      @close="editorOpen = false"
      @save="saveProposal"
    />
    <CpdoBenchmarkModal
      :open="benchmarkOpen"
      :proposal="selectedProposal"
      :loading="submitting"
      :error="benchmarkError"
      :budget-analysis="budgetAnalysis"
      :budget-loading="budgetAnalysisLoading"
      :budget-error="budgetAnalysisError"
      @close="benchmarkOpen = false"
      @edit="editSelectedProposal"
      @proceed="publishAndSubmit"
      @refresh-budget="requestBudgetAnalysis()"
    />
    <CpdoSynthesisModal
      :open="synthesisOpen"
      :proposal="selectedProposal"
      :workspace="synthesisWorkspace"
      :recommendations="recommendations"
      :loading="synthesisLoading"
      :analysis-requesting="analysisRequesting"
      :saving="synthesisSaving"
      :error="synthesisError"
      :recommendations-error="recommendationsError"
      :brief-markdown="briefMarkdown"
      :brief-version="briefVersion"
      :editable="synthesisEditable"
      :token="session.token"
      @close="closeSynthesis"
      @retry="retrySynthesis"
      @generate-analysis="generateConcernAnalysis"
      @save="saveSynthesis"
    />
  </div>
</template>

<style scoped>
.cpdo-workbench {
  min-height: 100vh;
  color: #0f172a;
  background: #f8fafc;
  font-family: "Source Sans 3", sans-serif;
}

.cpdo-topbar {
  min-height: 72px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  padding: 10px clamp(18px, 4vw, 58px);
  color: #fff;
  background: #1e40af;
  border-bottom: 1px solid #1e3a8a;
}

.cpdo-brand {
  display: inline-flex;
  align-items: center;
  gap: 11px;
  color: inherit;
  text-decoration: none;
}

.cpdo-brand__mark {
  width: 38px;
  height: 38px;
  display: grid;
  place-items: center;
  border: 1px solid rgb(255 255 255 / 45%);
  border-radius: 7px;
  font: 700 19px "Libre Franklin", sans-serif;
}

.cpdo-brand strong,
.cpdo-brand small {
  display: block;
}

.cpdo-brand strong {
  font: 700 14px "Libre Franklin", sans-serif;
  letter-spacing: .14em;
}

.cpdo-brand small {
  margin-top: 3px;
  color: #dbeafe;
  font: 600 9px "Source Code Pro", monospace;
  letter-spacing: .08em;
}

.cpdo-topbar__right {
  display: flex;
  align-items: center;
  gap: 20px;
}

.cpdo-user-label {
  display: grid;
  gap: 2px;
  text-align: right;
}

.cpdo-user-label strong {
  font: 600 13px "Libre Franklin", sans-serif;
}

.cpdo-user-label span {
  color: #dbeafe;
  font-size: 11px;
}

.cpdo-topbar__button {
  padding: 8px 10px;
  border: 1px solid rgb(255 255 255 / 28%);
  border-radius: 6px;
  color: #fff;
  background: rgb(255 255 255 / 8%);
  cursor: pointer;
  font-size: 12px;
  font-weight: 600;
}

.cpdo-topbar__button:hover {
  background: rgb(255 255 255 / 16%);
}

.cpdo-page {
  width: min(100% - 36px, 1280px);
  margin: 0 auto;
  padding: 26px 0 42px;
}

.cpdo-view-tabs {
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

.cpdo-view-tabs button {
  min-height: 38px;
  padding: 8px 13px;
  border: 0;
  border-radius: 6px;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 13px;
  font-weight: 700;
}

.cpdo-view-tabs button span {
  margin-right: 5px;
  font-size: 16px;
}

.cpdo-view-tabs button:hover {
  color: #0f172a;
  background: #f1f5f9;
}

.cpdo-view-tabs button.is-active {
  color: #fff;
  background: #2563eb;
}

.cpdo-panel {
  display: grid;
  gap: 21px;
  margin-top: 25px;
}

.cpdo-page-heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 18px;
}

.cpdo-eyebrow {
  margin: 0 0 6px;
  color: #1d4ed8;
  font: 600 10px/1.4 "Source Code Pro", monospace;
  letter-spacing: .1em;
}

.cpdo-page-heading h1 {
  margin: 0;
  color: #0f172a;
  font: 700 clamp(23px, 3vw, 28px)/1.25 "Libre Franklin", sans-serif;
  letter-spacing: -.3px;
}

.cpdo-page-heading p:not(.cpdo-eyebrow) {
  margin: 7px 0 0;
  color: #64748b;
  font-size: 14px;
  line-height: 1.5;
}

.cpdo-count,
.cpdo-data-source {
  flex: 0 0 auto;
  color: #64748b;
  font-size: 12px;
}

.cpdo-filter-card {
  display: grid;
  gap: 14px;
  padding: 15px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #fff;
}

.cpdo-filter-row,
.cpdo-filter-list,
.cpdo-search-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}

.cpdo-filter-label {
  margin-right: 2px;
  color: #64748b;
  font-size: 12px;
  font-weight: 700;
}

.cpdo-filter-list button {
  min-height: 30px;
  padding: 5px 11px;
  border: 1px solid #e2e8f0;
  border-radius: 999px;
  color: #475569;
  background: #f1f5f9;
  cursor: pointer;
  font-size: 11px;
  font-weight: 600;
  transition: background-color 120ms ease-out, border-color 120ms ease-out, color 120ms ease-out;
}

.cpdo-filter-list button:hover {
  border-color: #bfdbfe;
  color: #1d4ed8;
  background: #eff6ff;
}

.cpdo-filter-list button.is-selected {
  border-color: #2563eb;
  color: #fff;
  background: #2563eb;
}

.cpdo-search-row {
  justify-content: flex-end;
}

.cpdo-search-box {
  min-width: 220px;
  flex: 1 1 230px;
  display: flex;
  align-items: center;
  gap: 7px;
  padding: 0 10px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #64748b;
}

.cpdo-search-box span {
  font-size: 20px;
  line-height: 1;
}

.cpdo-search-box input {
  width: 100%;
  min-height: 38px;
  border: 0;
  outline: 0;
  color: #0f172a;
  background: transparent;
  font-size: 13px;
}

.cpdo-date-select {
  display: flex;
  align-items: center;
  gap: 7px;
  color: #64748b;
  font-size: 11px;
  font-weight: 700;
}

.cpdo-date-select select,
.cpdo-specific-date input,
.cpdo-chart-card select {
  min-height: 38px;
  padding: 7px 9px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #334155;
  background: #fff;
  font: 500 12px "Source Sans 3", sans-serif;
}

.cpdo-create-button {
  min-height: 38px;
  padding: 8px 13px;
  border: 0;
  border-radius: 6px;
  color: #fff;
  background: #2563eb;
  cursor: pointer;
  font-size: 12px;
  font-weight: 700;
}

.cpdo-create-button:hover {
  background: #1d4ed8;
}

.cpdo-create-button span {
  margin-right: 4px;
  font-size: 15px;
}

.cpdo-table-wrap {
  overflow: hidden;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #fff;
}

.cpdo-table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
}

.cpdo-table th {
  padding: 12px 16px;
  border-bottom: 1px solid #e2e8f0;
  color: #64748b;
  background: #f8fafc;
  font: 600 10px "Source Code Pro", monospace;
  letter-spacing: .06em;
  text-transform: uppercase;
}

.cpdo-table td {
  padding: 13px 16px;
  border-bottom: 1px solid #f1f5f9;
  color: #475569;
  font-size: 13px;
  vertical-align: middle;
}

.cpdo-table tbody tr:last-child td {
  border-bottom: 0;
}

.cpdo-project-title,
.cpdo-project-location {
  display: block;
}

.cpdo-project-title {
  color: #0f172a;
  font-size: 13px;
  font-weight: 700;
}

.cpdo-project-location {
  margin-top: 3px;
  color: #64748b;
  font-size: 11px;
}

.cpdo-currency {
  color: #0f172a !important;
  font: 600 12px "Source Code Pro", monospace !important;
  white-space: nowrap;
}

.cpdo-status {
  display: inline-flex;
  align-items: center;
  padding: 5px 8px;
  border: 1px solid transparent;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 700;
  white-space: nowrap;
}

.status--draft {
  border-color: #e2e8f0;
  color: #334155;
  background: #f1f5f9;
}

.status--review {
  border-color: #bfdbfe;
  color: #1d4ed8;
  background: #eff6ff;
}

.status--ready {
  border-color: #a7f3d0;
  color: #047857;
  background: #ecfdf5;
}

.status--revision {
  border-color: #fecaca;
  color: #b91c1c;
  background: #fef2f2;
}

.status--legislative {
  border-color: #c7d2fe;
  color: #4338ca;
  background: #eef2ff;
}

.status--enacted {
  border-color: #a7f3d0;
  color: #047857;
  background: #ecfdf5;
}

.cpdo-actions {
  min-width: 165px;
  text-align: right;
  white-space: nowrap;
}

.cpdo-actions button {
  padding: 5px 7px;
  border: 0;
  color: #1d4ed8;
  background: transparent;
  cursor: pointer;
  font-size: 11px;
  font-weight: 700;
}

.cpdo-actions button:hover {
  color: #1e3a8a;
  text-decoration: underline;
}

.cpdo-table-state {
  height: 120px;
  color: #64748b !important;
  text-align: center;
}

.cpdo-pagination {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 11px 15px;
  border-top: 1px solid #e2e8f0;
  color: #64748b;
  font-size: 11px;
}

.cpdo-pagination div {
  display: flex;
  gap: 7px;
}

.cpdo-pagination button {
  min-height: 30px;
  padding: 5px 9px;
  border: 1px solid #cbd5e1;
  border-radius: 5px;
  color: #334155;
  background: #fff;
  cursor: pointer;
  font-size: 11px;
}

.cpdo-pagination button:disabled {
  cursor: not-allowed;
  opacity: .5;
}

.cpdo-page-alert,
.cpdo-page-message {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-top: 16px;
  padding: 11px 13px;
  border: 1px solid #fecaca;
  border-radius: 7px;
  color: #991b1b;
  background: #fef2f2;
  font-size: 13px;
}

.cpdo-page-message {
  border-color: #a7f3d0;
  color: #065f46;
  background: #ecfdf5;
}

.cpdo-page-alert button,
.cpdo-page-message button {
  flex: 0 0 auto;
  padding: 4px 8px;
  border: 0;
  border-radius: 4px;
  color: inherit;
  background: rgb(255 255 255 / 65%);
  cursor: pointer;
  font-size: 11px;
}

.cpdo-stat-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 13px;
}

.cpdo-stat-card {
  min-height: 125px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 8px;
  padding: 16px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #fff;
}

.cpdo-stat-card span {
  color: #64748b;
  font-size: 12px;
  font-weight: 600;
}

.cpdo-stat-card strong {
  color: #0f172a;
  font: 700 22px/1.2 "Libre Franklin", sans-serif;
  font-variant-numeric: tabular-nums;
}

.cpdo-stat-card small {
  color: #64748b;
  font-size: 10px;
}

.cpdo-stat-card--unavailable strong {
  color: #64748b;
  font-size: 17px;
}

.cpdo-chart-card {
  padding: 19px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #fff;
}

.cpdo-chart-card header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
}

.cpdo-chart-card h2 {
  margin: 0;
  color: #0f172a;
  font: 600 16px "Libre Franklin", sans-serif;
}

.cpdo-chart-card header p {
  margin: 5px 0 0;
  color: #64748b;
  font-size: 12px;
}

.cpdo-chart {
  height: 280px;
  display: grid;
  grid-template-columns: 58px 1fr;
  gap: 10px;
  margin-top: 22px;
}

.cpdo-chart__axis {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding: 0 0 32px;
  color: #94a3b8;
  font: 10px "Source Code Pro", monospace;
  text-align: right;
}

.cpdo-chart__plot {
  display: flex;
  align-items: stretch;
  justify-content: space-around;
  gap: 10px;
  border-bottom: 1px solid #cbd5e1;
  background: repeating-linear-gradient(to bottom, transparent 0, transparent 32%, #f1f5f9 32.5%, transparent 33%);
}

.cpdo-chart__year {
  min-width: 42px;
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-end;
  gap: 5px;
}

.cpdo-chart__bar-wrap {
  width: min(44px, 68%);
  height: calc(100% - 44px);
  display: flex;
  align-items: flex-end;
}

.cpdo-chart__bar {
  width: 100%;
  display: flex;
  flex-direction: column-reverse;
  overflow: hidden;
  border-radius: 4px 4px 0 0;
  background: #dbeafe;
  transition: height 180ms ease-out;
}

.cpdo-chart__bar span {
  display: block;
  width: 100%;
  min-height: 0;
}

.cpdo-chart__bar span.cpdo-chart__single {
  height: 100%;
}

.cpdo-chart__year strong {
  color: #475569;
  font: 600 11px "Source Code Pro", monospace;
}

.cpdo-chart__year small {
  color: #64748b;
  font-size: 9px;
}

.cpdo-chart-legend {
  display: flex;
  flex-wrap: wrap;
  gap: 10px 16px;
  margin: 16px 0 0 68px;
}

.cpdo-chart-legend span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: #475569;
  font-size: 10px;
}

.cpdo-chart-legend i {
  width: 9px;
  height: 9px;
  border-radius: 2px;
}

.cpdo-chart-empty,
.cpdo-budget-loading {
  padding: 50px 16px;
  color: #64748b;
  text-align: center;
  font-size: 13px;
}

.cpdo-budget-loading {
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #fff;
}

.cpdo-data-note {
  margin: 14px 0 0;
  padding-top: 11px;
  border-top: 1px solid #f1f5f9;
  color: #64748b;
  font-size: 10px;
  line-height: 1.5;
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
  .cpdo-stat-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .cpdo-table-wrap {
    overflow-x: auto;
  }

  .cpdo-table {
    min-width: 760px;
  }
}

@media (max-width: 600px) {
  .cpdo-topbar {
    align-items: flex-start;
    padding: 12px 15px;
  }

  .cpdo-topbar__right {
    gap: 7px;
  }

  .cpdo-user-label {
    display: none;
  }

  .cpdo-topbar__button {
    padding: 7px;
    font-size: 10px;
  }

  .cpdo-page {
    width: calc(100% - 28px);
    padding-top: 18px;
  }

  .cpdo-view-tabs button {
    padding: 7px 9px;
    font-size: 11px;
  }

  .cpdo-page-heading {
    align-items: flex-start;
    flex-direction: column;
  }

  .cpdo-filter-card {
    padding: 12px;
  }

  .cpdo-search-row {
    align-items: stretch;
    flex-direction: column;
  }

  .cpdo-date-select {
    justify-content: space-between;
  }

  .cpdo-date-select select,
  .cpdo-specific-date input {
    flex: 1;
  }

  .cpdo-create-button {
    width: 100%;
  }

  .cpdo-stat-grid {
    grid-template-columns: 1fr;
  }

  .cpdo-stat-card {
    min-height: 105px;
  }

  .cpdo-chart-card {
    padding: 14px;
  }

  .cpdo-chart-card header {
    flex-direction: column;
  }

  .cpdo-chart {
    grid-template-columns: 45px 1fr;
  }

  .cpdo-chart-legend {
    margin-left: 0;
  }
}
</style>
