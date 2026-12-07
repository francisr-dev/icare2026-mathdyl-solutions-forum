<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { apiDownload } from '../../lib/api'
import PortalModal from '../citizen/PortalModal.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  review: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  detailError: { type: String, default: '' },
  claiming: { type: Boolean, default: false },
  saving: { type: Boolean, default: false },
  editable: { type: Boolean, default: false },
  budgetBenchmark: { type: Object, default: null },
  budgetBenchmarkLoading: { type: Boolean, default: false },
  budgetBenchmarkError: { type: String, default: '' },
  error: { type: String, default: '' },
  token: { type: String, default: '' },
})

const emit = defineEmits(['close', 'claim', 'submit', 'retry', 'retry-budget-benchmark'])
const activeTab = ref('assessment')
const decisionChoice = ref('')
const selectedDocuments = ref([])
const downloadError = ref('')
const downloadingKind = ref('')
const attachmentError = ref('')

const form = reactive({
  geotag_status: 'false',
  soil_bearing_test_status: 'pending',
  right_of_way_status: 'pending',
  denr_ecc_status: 'pending',
  technical_feasibility_score: '',
  engineering_notes: '',
})

const snapshot = computed(() => props.review?.proposal_snapshot || {})
const proposalVersions = computed(() => props.review?.proposal_versions || [])
const currentProposalVersion = computed(() =>
  proposalVersions.value.find((version) => version.id === props.review?.proposal_version_id)?.version
    || props.review?.review_round
    || 1,
)
const existingAttachments = computed(() => props.review?.attachments || [])
const projectDescription = computed(() =>
  snapshot.value.justification || snapshot.value.description || 'No project description was included in this proposal version.',
)
const refinementNote = computed(() => {
  if (snapshot.value.refinement_note) return snapshot.value.refinement_note

  const previousVersion = proposalVersions.value
    .filter((version) => Number(version.version) < Number(currentProposalVersion.value))
    .sort((left, right) => Number(right.version) - Number(left.version))[0]
  if (!previousVersion) return 'No separate CPDO planning refinement note was recorded for this version.'

  const changedFields = [
    ['justification', 'project description'],
    ['objectives', 'project objectives'],
    ['location', 'project location'],
    ['target_barangay', 'target barangay'],
    ['estimated_cost_php', 'cost estimate'],
    ['funding_source', 'funding source'],
    ['project_start_date', 'project start date'],
    ['project_end_date', 'project end date'],
    ['attachments', 'supporting attachments'],
  ].filter(([key]) =>
    JSON.stringify(previousVersion.snapshot?.[key] ?? null) !== JSON.stringify(snapshot.value[key] ?? null),
  ).map(([, label]) => label)

  return changedFields.length
    ? `No written refinement note was recorded. CPDO updated ${changedFields.join(', ')} from v${previousVersion.version} to v${currentProposalVersion.value}.`
    : `No separate CPDO planning refinement note was recorded for version ${currentProposalVersion.value}.`
})
const reviewStatus = computed(() => {
  const statuses = {
    pending: props.review?.review_round > 1 ? 'Waiting for Refinement' : 'Initial Review',
    under_review: props.review?.review_round > 1 ? 'Refinement Review' : 'Under Review',
    needs_revision: 'For Revision',
    reviewed: props.review?.decision === 'validated' ? 'Validated' : 'Reviewed',
  }
  return statuses[props.review?.review_status] || props.review?.review_status || 'Technical Review'
})

watch(
  () => [props.open, props.review],
  ([open, review]) => {
    if (!open || !review) return
    activeTab.value = 'assessment'
    decisionChoice.value = ''
    selectedDocuments.value = []
    downloadError.value = ''
    attachmentError.value = ''
    Object.assign(form, {
      geotag_status: review.geotagged_survey_validated === true ? 'true' : 'false',
      soil_bearing_test_status: review.soil_bearing_test_status || 'pending',
      right_of_way_status: review.right_of_way_status || 'pending',
      denr_ecc_status: review.denr_ecc_status || 'pending',
      technical_feasibility_score: review.technical_feasibility_score == null
        ? ''
        : String(review.technical_feasibility_score),
      engineering_notes: review.engineering_notes || review.comments || '',
    })
  },
  { immediate: true },
)

function formatCurrency(value) {
  if (value === null || value === undefined || value === '') return 'Not provided'
  const amount = Number(value)
  return Number.isFinite(amount)
    ? new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 0 }).format(amount)
    : 'Not provided'
}

function formatDate(value) {
  if (!value) return 'Date unavailable'
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? 'Date unavailable'
    : new Intl.DateTimeFormat('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }).format(date)
}

function formatVariance(value) {
  if (value === null || value === undefined || value === '') return 'Not available'
  const variance = Number(value)
  return Number.isFinite(variance)
    ? `${variance > 0 ? '+' : ''}${variance.toFixed(1)}%`
    : 'Not available'
}

function benchmarkAssessmentLabel(assessment) {
  return {
    below_reference: 'Below historical reference',
    within_reference: 'Within historical reference',
    above_reference: 'Above historical reference',
    not_comparable: 'Not comparable',
  }[assessment] || 'AI assessment'
}

function numericValue(value) {
  return value === '' ? null : Number(value)
}

function selectDocuments(event) {
  const files = Array.from(event.target.files || [])
  event.target.value = ''
  attachmentError.value = selectedDocuments.value.length + files.length > 10
    ? 'Select no more than 10 files at a time.'
    : ''
  if (!attachmentError.value) selectedDocuments.value.push(...files)
}

function removeSelectedDocument(index) {
  selectedDocuments.value.splice(index, 1)
}

async function downloadAttachment(attachment) {
  downloadingKind.value = attachment.id
  downloadError.value = ''
  try {
    const result = await apiDownload(attachment.download_path, { token: props.token })
    const objectUrl = URL.createObjectURL(result.blob)
    const link = document.createElement('a')
    link.href = objectUrl
    link.download = result.filename || attachment.original_name || 'technical-review-attachment'
    link.click()
    URL.revokeObjectURL(objectUrl)
  } catch (error) {
    downloadError.value = error.message
  } finally {
    downloadingKind.value = ''
  }
}

function submitAssessment(event) {
  if (attachmentError.value) return

  const engineeringNotes = form.engineering_notes.trim()
  if (!engineeringNotes) {
    const notesField = event.currentTarget.querySelector('[name="engineering_notes"]')
    notesField?.setCustomValidity('Engineering notes are required.')
    notesField?.reportValidity()
    return
  }

  emit('submit', {
    decision: decisionChoice.value,
    fields: {
      engineering_notes: engineeringNotes,
      geotagged_survey_validated: form.geotag_status === 'true',
      soil_bearing_test_status: form.soil_bearing_test_status,
      right_of_way_status: form.right_of_way_status,
      denr_ecc_status: form.denr_ecc_status,
      technical_feasibility_score: numericValue(form.technical_feasibility_score),
    },
    files: [...selectedDocuments.value],
  })
}
</script>

<template>
  <PortalModal :open="open" labelledby="technical-review-modal-title" size="wide" @close="emit('close')">
    <header class="technical-modal__header">
      <div>
        <p class="technical-eyebrow">DPWH DISTRICT ENGINEERING</p>
        <h2 id="technical-review-modal-title">Technical Feasibility &amp; Refinement Audit</h2>
        <p>
          {{ review?.proposal_title || 'Proposal review' }} · {{ snapshot.location || review?.proposal_location || 'Location unavailable' }}
          · {{ formatCurrency(snapshot.estimated_cost_php) }}
        </p>
      </div>
      <div class="technical-modal__header-actions">
        <span class="technical-status" :class="`technical-status--${review?.review_status || 'pending'}`">{{ reviewStatus }}</span>
        <button class="technical-icon-button" type="button" aria-label="Close assessment" @click="emit('close')">×</button>
      </div>
    </header>

    <div v-if="loading" class="technical-modal__state" role="status">Loading proposal and review history…</div>
    <div v-else-if="detailError" class="technical-modal__state technical-modal__state--error" role="alert">
      <strong>Review details are unavailable</strong>
      <span>{{ detailError }}</span>
      <button class="technical-button technical-button--outline" type="button" @click="emit('retry')">Try again</button>
    </div>
    <template v-else-if="review">
      <nav class="technical-modal__tabs" aria-label="Review details">
        <button type="button" :class="{ 'is-active': activeTab === 'assessment' }" @click="activeTab = 'assessment'">
          Engineering Audit
        </button>
        <button type="button" :class="{ 'is-active': activeTab === 'context' }" @click="activeTab = 'context'">
          Proposal Context
        </button>
        <button type="button" :class="{ 'is-active': activeTab === 'history' }" @click="activeTab = 'history'">
          Revisions &amp; Versions
        </button>
      </nav>

      <form class="technical-modal__body" @submit.prevent="submitAssessment">
        <section v-if="activeTab === 'assessment'" class="technical-tab-panel">
          <div class="technical-project-summary">
            <div>
              <span>{{ snapshot.project_type || 'Infrastructure Project' }}</span>
              <h3>{{ review.proposal_title }}</h3>
              <p>{{ snapshot.target_barangay || snapshot.location || review.proposal_location || 'Location not provided' }}</p>
            </div>
            <strong>{{ formatCurrency(snapshot.estimated_cost_php) }}</strong>
          </div>

          <div v-if="!editable" class="technical-readonly-note" role="status">
            <template v-if="review.review_status === 'pending'">
              Claim this review before entering an assessment.
            </template>
            <template v-else-if="review.review_status === 'under_review'">
              This review is assigned to another reviewer.
            </template>
            <template v-else>
              This review is complete and shown as read-only.
            </template>
          </div>

          <div class="technical-reference-card">
            <p class="technical-eyebrow">PROJECT DESCRIPTION</p>
            <p>{{ projectDescription }}</p>
          </div>
          <div class="technical-refinement-card">
            <p class="technical-eyebrow">CPDO PLANNING REFINEMENT NOTE (v{{ currentProposalVersion }})</p>
            <p>{{ refinementNote }}</p>
          </div>

          <section class="technical-budget-benchmark" aria-labelledby="technical-budget-benchmark-title">
            <header>
              <div>
                <p class="technical-eyebrow">DPWH CABUYAO CONTRACT DATA</p>
                <h3 id="technical-budget-benchmark-title">Project AI budget benchmark</h3>
              </div>
              <button
                type="button"
                :disabled="budgetBenchmarkLoading"
                @click="emit('retry-budget-benchmark')"
              >
                {{ budgetBenchmarkLoading ? 'Analyzing…' : 'Refresh benchmark' }}
              </button>
            </header>
            <p v-if="budgetBenchmarkLoading" class="technical-budget-benchmark__message" role="status">
              Comparing the proposed budget with eligible same-type Cabuyao contracts…
            </p>
            <p v-else-if="budgetBenchmarkError" class="technical-budget-benchmark__message technical-budget-benchmark__message--error" role="alert">
              {{ budgetBenchmarkError }}
            </p>
            <template v-else-if="budgetBenchmark">
              <dl class="technical-budget-benchmark__metrics">
                <div>
                  <dt>Comparable contracts</dt>
                  <dd>{{ budgetBenchmark.source_record_count ?? 0 }}</dd>
                </div>
                <div>
                  <dt>Median approved budget</dt>
                  <dd>{{ formatCurrency(budgetBenchmark.median_approved_budget_php) }}</dd>
                </div>
                <div>
                  <dt>Median contract cost</dt>
                  <dd>{{ formatCurrency(budgetBenchmark.median_contract_cost_php) }}</dd>
                </div>
                <div>
                  <dt>Proposed cost vs. median</dt>
                  <dd>{{ formatVariance(budgetBenchmark.variance_from_median_pct) }}</dd>
                </div>
              </dl>
              <div v-if="budgetBenchmark.ai_summary" class="technical-budget-benchmark__summary">
                <strong>{{ benchmarkAssessmentLabel(budgetBenchmark.ai_summary.assessment) }}</strong>
                <p>{{ budgetBenchmark.ai_summary.remarks }}</p>
                <ul v-if="budgetBenchmark.ai_summary.caveats?.length">
                  <li v-for="caveat in budgetBenchmark.ai_summary.caveats" :key="caveat">{{ caveat }}</li>
                </ul>
              </div>
              <p v-else-if="budgetBenchmark.status === 'insufficient_data'" class="technical-budget-benchmark__message">
                AI remarks require at least {{ budgetBenchmark.minimum_comparable_count ?? 3 }} eligible same-type contracts.
              </p>
              <p v-else-if="budgetBenchmark.ai_error" class="technical-budget-benchmark__message technical-budget-benchmark__message--error">
                {{ budgetBenchmark.ai_error }}
              </p>
              <p v-else-if="budgetBenchmark.ai_summary_status === 'generating'" class="technical-budget-benchmark__message">
                The AI interpretation is being prepared. Refresh the benchmark shortly.
              </p>
              <p v-else class="technical-budget-benchmark__message">
                The DPWH comparison is available; an AI interpretation has not been generated yet.
              </p>
            </template>
            <p v-else class="technical-budget-benchmark__message">
              The project-level AI benchmark is loading.
            </p>
          </section>

          <div class="technical-fields-grid">
            <label class="technical-field">
              <span>Geotagged Survey</span>
              <small>Site Map &amp; Span (Attachments)</small>
              <select id="geotagged-survey-status" v-model="form.geotag_status" name="geotag_status" :disabled="!editable" required>
                <option value="true">Validated</option>
                <option value="false">Not validated</option>
              </select>
            </label>
            <label class="technical-field">
              <span>Soil Bearing Test</span>
              <small>Geotechnical / kPa</small>
              <select id="soil-bearing-test-status" v-model="form.soil_bearing_test_status" name="soil_bearing_test_status" :disabled="!editable">
                <option value="pending">Pending</option>
                <option value="passed">Passed</option>
                <option value="needs_retest">Needs Re-test</option>
              </select>
            </label>

            <label class="technical-field">
              <span>ROW Clearance</span>
              <small>Deed / Corridor Check</small>
              <select id="right-of-way-status" v-model="form.right_of_way_status" name="right_of_way_status" :disabled="!editable">
                <option value="pending">Pending</option>
                <option value="clear">Clear</option>
                <option value="blocked">Blocked</option>
                <option value="needs_revision">Needs Revision</option>
                <option value="not_applicable">Not Applicable</option>
              </select>
            </label>
            <label class="technical-field">
              <span>DENR ECC</span>
              <small>Environmental Clearance</small>
              <select id="denr-ecc-status" v-model="form.denr_ecc_status" name="denr_ecc_status" :disabled="!editable">
                <option value="pending">Pending</option>
                <option value="clear">Approved</option>
                <option value="needs_revision">Needs Revision</option>
                <option value="not_applicable">Not Applicable</option>
              </select>
            </label>

            <label class="technical-field">
              <span>Technical Feasibility Score (0–100)</span>
              <input
                id="technical-feasibility-score"
                v-model="form.technical_feasibility_score"
                name="technical_feasibility_score"
                type="number"
                min="0"
                max="100"
                step="1"
                placeholder="Enter score (0–100)"
                :disabled="!editable"
              />
            </label>
          </div>

          <section class="technical-documents" aria-labelledby="technical-documents-title">
            <div class="technical-documents__header">
              <h3 id="technical-documents-title">File Attachments</h3>
              <label v-if="editable" class="technical-attach-button">
                + Attach Files
                <input
                  id="technical-review-attachments"
                  name="attachments"
                  type="file"
                  multiple
                  accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.jpg,.jpeg,.png"
                  :disabled="saving"
                  @change="selectDocuments"
                />
              </label>
            </div>
            <div v-if="existingAttachments.length || selectedDocuments.length" class="technical-attachment-list">
              <button
                v-for="attachment in existingAttachments"
                :key="attachment.id"
                class="technical-attachment-chip"
                type="button"
                :disabled="downloadingKind === attachment.id"
                :title="attachment.original_name"
                @click="downloadAttachment(attachment)"
              >
                {{ downloadingKind === attachment.id ? 'Downloading…' : attachment.original_name }}
              </button>
              <span v-for="(file, index) in selectedDocuments" :key="`${file.name}-${file.size}-${index}`" class="technical-attachment-chip technical-attachment-chip--pending">
                <span :title="file.name">{{ file.name }}</span>
                <button
                  type="button"
                  :aria-label="`Remove ${file.name}`"
                  :disabled="saving"
                  @click="removeSelectedDocument(index)"
                >
                  ×
                </button>
              </span>
            </div>
            <p v-else class="technical-attachment-empty">No files attached to this review.</p>
            <p v-if="attachmentError" class="technical-inline-error" role="alert">{{ attachmentError }}</p>
            <p v-if="downloadError" class="technical-inline-error" role="alert">{{ downloadError }}</p>
          </section>

          <label class="technical-field technical-comments">
            <span>Engineering Notes <strong aria-hidden="true">*</strong></span>
            <textarea
              id="engineering-notes"
              v-model="form.engineering_notes"
              name="engineering_notes"
              rows="3"
              maxlength="10000"
              placeholder="Enter required engineering notes, design specifications, or review findings…"
              required
              :disabled="!editable"
              @input="$event.target.setCustomValidity('')"
            />
          </label>
        </section>

        <section v-else-if="activeTab === 'context'" class="technical-tab-panel technical-context">
          <h3>Proposal Context &amp; History</h3>
          <dl class="technical-context__facts">
            <div><dt>Project category</dt><dd>{{ snapshot.project_type || 'Not provided' }}</dd></div>
            <div><dt>Target barangay</dt><dd>{{ snapshot.target_barangay || snapshot.location || 'Not provided' }}</dd></div>
            <div><dt>Proposed budget</dt><dd>{{ formatCurrency(snapshot.estimated_cost_php) }}</dd></div>
            <div><dt>Plan dates</dt><dd>{{ formatDate(snapshot.project_start_date) }} – {{ formatDate(snapshot.project_end_date) }}</dd></div>
            <div><dt>Submission round</dt><dd>Round {{ review.review_round }} · {{ formatDate(review.submitted_at) }}</dd></div>
          </dl>
          <section>
            <p class="technical-eyebrow">PROJECT DESCRIPTION</p>
            <p>{{ projectDescription }}</p>
          </section>
          <section v-if="snapshot.objectives">
            <p class="technical-eyebrow">OBJECTIVES</p>
            <p>{{ snapshot.objectives }}</p>
          </section>
          <section>
            <p class="technical-eyebrow">CPDO PLANNING REFINEMENT NOTE</p>
            <p>{{ refinementNote }}</p>
          </section>
          <p class="technical-benchmark-note">
            Regional aggregates are not used as project-level cost benchmarks. The Cabuyao DPWH comparison above is based on eligible same-type contracts.
          </p>
        </section>

        <section v-else class="technical-tab-panel technical-history">
          <h3>Revisions &amp; Proposal Versions</h3>
          <p v-if="proposalVersions.length === 0" class="technical-muted">
            No proposal version history is available for this review.
          </p>
          <article v-for="version in proposalVersions" :key="version.id" class="technical-history__item">
            <div>
              <strong>v{{ version.version }} <span v-if="version.id === review.proposal_version_id">· Submitted for this review</span></strong>
              <time>{{ formatDate(version.created_at) }}</time>
            </div>
            <p>{{ version.snapshot?.justification || 'No version note recorded.' }}</p>
            <p class="technical-history__title">{{ version.snapshot?.title || review.proposal_title }}</p>
          </article>
        </section>

        <p v-if="error" class="technical-inline-error" role="alert">{{ error }}</p>
        <p v-if="review.review_status === 'under_review' && !editable" class="technical-readonly-note">
          This review is assigned to another reviewer.
        </p>

        <footer class="technical-modal__footer">
          <button
            v-if="review.review_status === 'pending'"
            class="technical-button technical-button--primary"
            type="button"
            :disabled="claiming"
            @click="emit('claim')"
          >
            {{ claiming ? 'Claiming…' : 'Claim Review' }}
          </button>
          <template v-else-if="editable && activeTab === 'assessment'">
            <button
              class="technical-button technical-button--revision"
              type="submit"
              :disabled="saving || Boolean(attachmentError)"
              @click="decisionChoice = 'for_revision'"
            >
              {{ saving && decisionChoice === 'for_revision' ? 'Submitting…' : 'Revise' }}
            </button>
            <button
              class="technical-button technical-button--primary"
              type="submit"
              :disabled="saving || Boolean(attachmentError)"
              @click="decisionChoice = 'validated'"
            >
              {{ saving && decisionChoice === 'validated' ? 'Submitting…' : 'Validate' }}
            </button>
          </template>
          <button v-else-if="review.review_status === 'under_review' && !editable" class="technical-button" type="button" disabled>
            Assigned to another reviewer
          </button>
        </footer>
      </form>
    </template>
  </PortalModal>
</template>

<style scoped>
.technical-modal__header {
  display: flex;
  justify-content: space-between;
  gap: 18px;
  padding: 20px 24px 16px;
  border-bottom: 1px solid #e2e8f0;
}

.technical-modal__header h2 {
  margin: 0;
  color: #0f172a;
  font: 700 20px/1.35 "Libre Franklin", sans-serif;
}

.technical-modal__header p:not(.technical-eyebrow) {
  margin: 6px 0 0;
  color: #64748b;
  font-size: 12px;
}

.technical-modal__header-actions {
  display: flex;
  align-items: flex-start;
  gap: 10px;
}

.technical-eyebrow {
  margin: 0 0 6px;
  color: #1d4ed8;
  font: 600 10px/1.4 "Source Code Pro", monospace;
  letter-spacing: .08em;
}

.technical-icon-button {
  width: 34px;
  height: 34px;
  border: 0;
  border-radius: 6px;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 24px;
}

.technical-icon-button:hover {
  background: #f1f5f9;
}

.technical-status {
  padding: 5px 9px;
  border: 1px solid #bfdbfe;
  border-radius: 999px;
  color: #1d4ed8;
  background: #eff6ff;
  font-size: 10px;
  font-weight: 700;
  white-space: nowrap;
}

.technical-status--reviewed {
  border-color: #a7f3d0;
  color: #047857;
  background: #ecfdf5;
}

.technical-status--needs_revision {
  border-color: #fecaca;
  color: #b91c1c;
  background: #fef2f2;
}

.technical-modal__tabs {
  display: flex;
  gap: 4px;
  padding: 10px 24px 0;
  border-bottom: 1px solid #e2e8f0;
}

.technical-modal__tabs button {
  padding: 9px 11px;
  border: 0;
  border-bottom: 2px solid transparent;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 11px;
  font-weight: 700;
}

.technical-modal__tabs button.is-active {
  border-bottom-color: #2563eb;
  color: #1d4ed8;
}

.technical-modal__body {
  min-height: 0;
  display: flex;
  flex: 1;
  flex-direction: column;
}

.technical-modal__state {
  min-height: 240px;
  display: grid;
  justify-items: center;
  align-content: center;
  gap: 10px;
  padding: 25px;
  color: #64748b;
  text-align: center;
  font-size: 13px;
}

.technical-modal__state--error {
  color: #b91c1c;
}

.technical-tab-panel {
  max-height: min(65vh, 680px);
  overflow: auto;
  padding: 16px 22px;
}

.technical-project-summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 15px;
  padding: 14px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #f8fafc;
}

.technical-project-summary span {
  color: #1d4ed8;
  font-size: 10px;
  font-weight: 700;
}

.technical-project-summary h3 {
  margin: 4px 0;
  color: #0f172a;
  font: 600 15px "Libre Franklin", sans-serif;
}

.technical-project-summary p {
  margin: 0;
  color: #64748b;
  font-size: 11px;
}

.technical-project-summary > strong {
  color: #0f172a;
  font: 600 13px "Source Code Pro", monospace;
  white-space: nowrap;
}

.technical-reference-card,
.technical-refinement-card {
  margin-top: 10px;
  padding: 11px 12px;
  border: 1px solid #e2e8f0;
  border-radius: 7px;
  background: #f8fafc;
}

.technical-refinement-card {
  border-color: #bfdbfe;
  background: #eff6ff;
}

.technical-reference-card .technical-eyebrow,
.technical-refinement-card .technical-eyebrow {
  margin-bottom: 5px;
}

.technical-reference-card > p:last-child,
.technical-refinement-card > p:last-child {
  margin: 0;
  color: #334155;
  font-size: 11px;
  line-height: 1.5;
}

.technical-readonly-note,
.technical-benchmark-note {
  margin: 11px 0;
  padding: 10px 12px;
  border: 1px solid #bfdbfe;
  border-radius: 6px;
  color: #1e40af;
  background: #eff6ff;
  font-size: 11px;
  line-height: 1.5;
}

.technical-budget-benchmark {
  display: grid;
  gap: 10px;
  margin-top: 13px;
  padding: 13px;
  border: 1px solid #bfdbfe;
  border-radius: 7px;
  background: #eff6ff;
}

.technical-budget-benchmark > header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.technical-budget-benchmark > header h3 {
  margin: 0;
  color: #1e3a8a;
  font-size: 13px;
}

.technical-budget-benchmark > header .technical-eyebrow {
  margin-bottom: 4px;
}

.technical-budget-benchmark > header button {
  flex: 0 0 auto;
  min-height: 29px;
  padding: 5px 8px;
  border: 1px solid #93c5fd;
  border-radius: 5px;
  color: #1d4ed8;
  background: #fff;
  cursor: pointer;
  font-size: 10px;
  font-weight: 700;
}

.technical-budget-benchmark > header button:disabled {
  cursor: wait;
  opacity: .65;
}

.technical-budget-benchmark__metrics {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
  gap: 7px;
  margin: 0;
}

.technical-budget-benchmark__metrics div {
  min-width: 0;
  padding: 8px;
  border: 1px solid #dbeafe;
  border-radius: 5px;
  background: #fff;
}

.technical-budget-benchmark__metrics dt {
  color: #64748b;
  font-size: 9px;
}

.technical-budget-benchmark__metrics dd {
  margin: 4px 0 0;
  color: #0f172a;
  font-size: 11px;
  font-weight: 700;
}

.technical-budget-benchmark__summary,
.technical-budget-benchmark__message {
  margin: 0;
  color: #334155;
  font-size: 10px;
  line-height: 1.5;
}

.technical-budget-benchmark__summary > strong {
  color: #1e3a8a;
}

.technical-budget-benchmark__summary p {
  margin: 4px 0 0;
}

.technical-budget-benchmark__summary ul {
  margin: 5px 0 0;
  padding-left: 17px;
}

.technical-budget-benchmark__message--error {
  color: #b91c1c;
}

.technical-fields-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin-top: 13px;
}

.technical-field {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 5px;
  color: #334155;
  font-size: 11px;
  font-weight: 700;
}

.technical-field--wide {
  grid-column: 1 / -1;
}

.technical-field input,
.technical-field select,
.technical-field textarea {
  width: 100%;
  min-height: 36px;
  padding: 7px 9px;
  border: 1px solid #cbd5e1;
  border-radius: 5px;
  color: #0f172a;
  background: #fff;
  font: 400 12px/1.45 "Source Sans 3", sans-serif;
}

.technical-field textarea {
  resize: vertical;
}

.technical-field input:focus,
.technical-field select:focus,
.technical-field textarea:focus {
  border-color: #2563eb;
  outline: 3px solid rgb(37 99 235 / 13%);
}

.technical-field input:disabled,
.technical-field select:disabled,
.technical-field textarea:disabled {
  color: #475569;
  background: #f8fafc;
}

.technical-field small {
  color: #64748b;
  font-size: 10px;
  font-weight: 400;
}

.technical-field__inline {
  display: grid;
  grid-template-columns: 1fr minmax(88px, .75fr);
  gap: 6px;
}

.technical-documents {
  margin-top: 14px;
  padding: 12px;
  border: 1px solid #e2e8f0;
  border-radius: 7px;
  background: #f8fafc;
}

.technical-documents__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.technical-documents__header h3 {
  margin: 0;
  color: #334155;
  font: 600 12px "Libre Franklin", sans-serif;
}

.technical-attach-button {
  position: relative;
  flex: 0 0 auto;
  padding: 6px 9px;
  border: 1px solid #93c5fd;
  border-radius: 5px;
  color: #1d4ed8;
  background: #fff;
  cursor: pointer;
  font-size: 10px;
  font-weight: 700;
}

.technical-attach-button:hover {
  background: #eff6ff;
}

.technical-attach-button input {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  clip-path: inset(50%);
  white-space: nowrap;
}

.technical-attach-button:focus-within {
  outline: 3px solid rgb(37 99 235 / 20%);
  outline-offset: 2px;
}

.technical-attachment-list {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 10px;
}

.technical-attachment-chip {
  max-width: 100%;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  overflow: hidden;
  padding: 5px 8px;
  border: 1px solid #dbeafe;
  border-radius: 5px;
  color: #334155;
  background: #fff;
  cursor: pointer;
  font: 600 10px "Source Code Pro", monospace;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.technical-attachment-chip:hover:not(:disabled) {
  border-color: #93c5fd;
  color: #1d4ed8;
}

.technical-attachment-chip:disabled {
  cursor: wait;
  opacity: .65;
}

.technical-attachment-chip--pending {
  border-color: #cbd5e1;
  background: #f8fafc;
}

.technical-attachment-chip--pending > span {
  overflow: hidden;
  text-overflow: ellipsis;
}

.technical-attachment-chip--pending button {
  width: 18px;
  height: 18px;
  flex: 0 0 auto;
  padding: 0;
  border: 0;
  border-radius: 3px;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 15px;
  line-height: 1;
}

.technical-attachment-chip--pending button:hover:not(:disabled) {
  color: #b91c1c;
  background: #fee2e2;
}

.technical-attachment-empty {
  margin: 10px 0 0;
  color: #64748b;
  font-size: 10px;
}

.technical-comments {
  margin-top: 13px;
}

.technical-comments textarea {
  min-height: 70px;
}

.technical-documents__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 9px;
  margin-top: 10px;
}

.technical-upload {
  display: grid;
  gap: 7px;
  padding: 10px;
  border: 1px dashed #94a3b8;
  border-radius: 6px;
  background: #fff;
  color: #334155;
  font-size: 11px;
}

.technical-upload span,
.technical-upload small {
  display: block;
}

.technical-upload small {
  margin-top: 3px;
  color: #64748b;
  font-size: 9px;
  font-weight: 400;
}

.technical-upload input {
  width: 100%;
  color: #64748b;
  font-size: 10px;
}

.technical-upload strong {
  overflow: hidden;
  color: #1d4ed8;
  font-size: 10px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.technical-existing-file {
  min-height: 38px;
  padding: 8px;
  border: 1px solid #bfdbfe;
  border-radius: 6px;
  color: #1d4ed8;
  background: #fff;
  cursor: pointer;
  font-size: 11px;
  font-weight: 700;
}

.technical-existing-file:disabled {
  opacity: .6;
}

.technical-context h3,
.technical-history h3 {
  margin: 0 0 14px;
  color: #0f172a;
  font: 600 15px "Libre Franklin", sans-serif;
}

.technical-context__facts {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin: 0 0 18px;
  padding: 14px;
  border: 1px solid #e2e8f0;
  border-radius: 7px;
  background: #f8fafc;
}

.technical-context__facts div {
  display: grid;
  gap: 3px;
}

.technical-context__facts dt {
  color: #64748b;
  font-size: 10px;
}

.technical-context__facts dd {
  margin: 0;
  color: #0f172a;
  font-size: 12px;
  font-weight: 600;
}

.technical-context section {
  margin-top: 14px;
}

.technical-context section > p:last-child {
  margin: 0;
  color: #334155;
  font-size: 12px;
  line-height: 1.55;
}

.technical-history__item {
  margin-bottom: 10px;
  padding: 12px;
  border: 1px solid #e2e8f0;
  border-radius: 7px;
  background: #fff;
}

.technical-history__item > div {
  display: flex;
  justify-content: space-between;
  gap: 10px;
}

.technical-history__item strong {
  color: #1d4ed8;
  font-size: 12px;
}

.technical-history__item strong span {
  color: #047857;
}

.technical-history__item time {
  color: #64748b;
  font-size: 10px;
}

.technical-history__item p {
  margin: 7px 0 0;
  color: #475569;
  font-size: 11px;
  line-height: 1.5;
}

.technical-history__title {
  color: #0f172a !important;
  font-weight: 700;
}

.technical-muted {
  color: #64748b;
  font-size: 12px;
}

.technical-inline-error {
  margin: 8px 0 0;
  color: #b91c1c;
  font-size: 11px;
}

.technical-modal__footer {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 8px;
  padding: 12px 22px;
  border-top: 1px solid #e2e8f0;
  background: #f8fafc;
}

.technical-button {
  min-height: 36px;
  padding: 7px 12px;
  border: 1px solid transparent;
  border-radius: 6px;
  cursor: pointer;
  font-size: 11px;
  font-weight: 700;
}

.technical-button:disabled {
  cursor: not-allowed;
  opacity: .6;
}

.technical-button--outline {
  border-color: #cbd5e1;
  color: #334155;
  background: #fff;
}

.technical-button--primary {
  color: #fff;
  background: #2563eb;
}

.technical-button--primary:hover:not(:disabled) {
  background: #1d4ed8;
}

.technical-button--revision {
  border-color: #fecaca;
  color: #b91c1c;
  background: #fff;
}

@media (max-width: 640px) {
  .technical-modal__header {
    padding: 16px;
  }

  .technical-modal__header h2 {
    font-size: 17px;
  }

  .technical-modal__tabs {
    padding-right: 12px;
    padding-left: 12px;
  }

  .technical-modal__tabs button {
    padding: 8px 6px;
    font-size: 9px;
  }

  .technical-tab-panel {
    padding: 13px;
  }

  .technical-fields-grid,
  .technical-documents__grid,
  .technical-context__facts {
    grid-template-columns: 1fr;
  }

  .technical-field--wide {
    grid-column: auto;
  }
}
</style>
