<script setup>
import { computed, ref, watch } from 'vue'
import { apiDownload } from '../../lib/api'
import PortalModal from '../citizen/PortalModal.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  proposal: { type: Object, default: null },
  workspace: { type: Object, default: null },
  recommendations: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  analysisRequesting: { type: Boolean, default: false },
  saving: { type: Boolean, default: false },
  error: { type: String, default: '' },
  recommendationsError: { type: String, default: '' },
  briefMarkdown: { type: String, default: '' },
  briefVersion: { type: [Number, String], default: null },
  editable: { type: Boolean, default: false },
  token: { type: String, default: '' },
})

const emit = defineEmits(['close', 'save', 'generate-analysis', 'retry'])
const refinementText = ref('')
const selectedFiles = ref([])
const downloadError = ref('')
const downloadingId = ref(null)

watch(
  () => [props.open, props.proposal?.id, props.workspace?.proposal?.justification],
  ([open]) => {
    if (open) {
      refinementText.value = props.workspace?.proposal?.justification || ''
      selectedFiles.value = []
      downloadError.value = ''
    }
  },
  { immediate: true },
)

const concernAnalysis = computed(() => props.workspace?.public_concern_analysis || null)
const analysisReport = computed(() => concernAnalysis.value?.report || null)
const technicalReview = computed(() =>
  props.workspace?.latest_technical_review || props.workspace?.technical_reviews?.[0] || null,
)
const publicFeedback = computed(() => props.workspace?.public_feedback || {})
const analysisThemes = computed(() => {
  const themes = concernAnalysis.value?.themes
  if (!Array.isArray(themes)) return []

  return themes.map((theme) =>
    typeof theme === 'string' ? theme : theme.label || theme.theme || theme.name || '',
  ).filter(Boolean)
})

function formatCurrency(value) {
  const amount = Number(value)
  return Number.isFinite(amount)
    ? new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 0 }).format(amount)
    : 'Not provided'
}

function formatCount(value) {
  return Number.isFinite(Number(value)) ? new Intl.NumberFormat('en-PH').format(Number(value)) : '0'
}

function handleFiles(event) {
  selectedFiles.value = Array.from(event.target.files || []).slice(0, 10)
  event.target.value = ''
}

function removeFile(index) {
  selectedFiles.value.splice(index, 1)
}

async function downloadAttachment(attachment) {
  const proposalId = props.workspace?.proposal?.id || props.proposal?.id
  if (!proposalId) return
  downloadingId.value = attachment.id
  downloadError.value = ''

  try {
    const result = await apiDownload(
      `/cpdo/proposals/${proposalId}/attachments/${attachment.id}`,
      { token: props.token },
    )
    const url = URL.createObjectURL(result.blob)
    const link = document.createElement('a')
    link.href = url
    link.download = result.filename || attachment.original_name
    link.click()
    URL.revokeObjectURL(url)
  } catch (error) {
    downloadError.value = error.message
  } finally {
    downloadingId.value = null
  }
}
</script>

<template>
  <PortalModal :open="open" labelledby="cpdo-synthesis-title" size="wide" @close="emit('close')">
    <header class="cpdo-modal__header">
      <div>
        <p class="cpdo-eyebrow">EVIDENCE-BASED BRIEF</p>
        <h2 id="cpdo-synthesis-title">CPDO Refinement &amp; Synthesis Engine</h2>
        <p>{{ proposal?.title || 'Infrastructure proposal' }} · Public and technical evidence</p>
      </div>
      <button class="cpdo-icon-button" type="button" aria-label="Close dialog" @click="emit('close')">×</button>
    </header>

    <div v-if="loading" class="cpdo-synthesis-state" role="status">Loading proposal evidence…</div>
    <div v-else-if="error" class="cpdo-synthesis-state cpdo-synthesis-state--error" role="alert">
      <strong>Proposal evidence is unavailable</strong>
      <span>{{ error }}</span>
      <button class="cpdo-button cpdo-button--secondary" type="button" @click="emit('retry')">Try again</button>
    </div>
    <div v-else class="cpdo-synthesis-body">
      <section class="cpdo-evidence-card cpdo-evidence-card--ai">
        <div class="cpdo-evidence-heading">
          <div>
            <p class="cpdo-section-label">PUBLIC CONCERN ANALYSIS · AI</p>
            <h3>Summarized public insights</h3>
          </div>
          <span class="cpdo-status-tag">{{ concernAnalysis?.status || 'Not run' }}</span>
        </div>
        <p v-if="concernAnalysis?.summary">{{ concernAnalysis.summary }}</p>
        <p v-else class="cpdo-muted-copy">
          No completed AI concern summary is available for this proposal.
        </p>
        <div v-if="analysisThemes.length" class="cpdo-theme-list">
          <span v-for="theme in analysisThemes" :key="theme">{{ theme }}</span>
        </div>
        <p v-if="analysisReport" class="cpdo-analysis-sentiment">
          Sentiment: <strong>{{ analysisReport.overall_sentiment }}</strong>
          <span>{{ analysisReport.sentiment_explanation }}</span>
        </p>
        <div v-if="analysisReport" class="cpdo-report-grid">
          <section v-for="section in [
            ['Main concerns', analysisReport.main_concerns],
            ['Public suggestions', analysisReport.public_suggestions],
            ['Positive feedback', analysisReport.positive_feedback],
            ['Questions raised', analysisReport.questions_raised],
            ['Recommended actions', analysisReport.recommended_actions],
          ]" :key="section[0]">
            <h4>{{ section[0] }}</h4>
            <ul v-if="section[1]?.length">
              <li v-for="(item, index) in section[1]" :key="`${section[0]}-${index}`">{{ item }}</li>
            </ul>
            <p v-else>No recurring items identified.</p>
          </section>
        </div>
        <p v-if="analysisReport?.public_feedback_assessment" class="cpdo-muted-copy">
          {{ analysisReport.public_feedback_assessment }}
        </p>
        <p v-if="concernAnalysis?.provenance" class="cpdo-analysis-provenance">
          Analyzed {{ formatCount(concernAnalysis.provenance.analyzed_comment_count || concernAnalysis.source_comment_count) }}
          distinct approved comments from {{ formatCount(concernAnalysis.source_comment_count) }} approved comments.
        </p>
        <button
          class="cpdo-text-button"
          type="button"
          :disabled="analysisRequesting || ['pending', 'running'].includes(concernAnalysis?.status)"
          @click="emit('generate-analysis')"
        >
          {{
            analysisRequesting || ['pending', 'running'].includes(concernAnalysis?.status)
              ? 'Generating public synthesis…'
              : concernAnalysis?.status === 'failed'
                ? 'Retry public synthesis'
                : concernAnalysis?.status === 'completed'
                  ? 'Refresh public synthesis'
                  : 'Generate public synthesis'
          }}
        </button>
      </section>

      <section class="cpdo-evidence-card cpdo-evidence-card--public">
        <div class="cpdo-evidence-heading">
          <div>
            <p class="cpdo-section-label">PUBLIC INSIGHTS</p>
            <h3>Top citizen recommendations</h3>
          </div>
          <span class="cpdo-status-tag">{{ formatCount(publicFeedback.votes_count) }} total upvotes</span>
        </div>
        <p v-if="recommendationsError" class="cpdo-inline-error" role="alert">{{ recommendationsError }}</p>
        <p v-else-if="!recommendations.length" class="cpdo-muted-copy">
          No approved recommendations with upvotes are available yet.
        </p>
        <div v-else class="cpdo-recommendation-list">
          <article v-for="(recommendation, index) in recommendations.slice(0, 3)" :key="recommendation.id">
            <p><strong>#{{ index + 1 }}</strong> {{ recommendation.description }}</p>
            <span>{{ formatCount(recommendation.votes_count) }} upvotes</span>
          </article>
        </div>
      </section>

      <section class="cpdo-evidence-card cpdo-evidence-card--technical">
        <div class="cpdo-evidence-heading">
          <div>
            <p class="cpdo-section-label">TECHNICAL REVIEW</p>
            <h3>{{ technicalReview?.office_name || 'Engineering assessment' }}</h3>
          </div>
          <span class="cpdo-status-tag">{{ technicalReview?.decision || technicalReview?.review_status || 'Pending' }}</span>
        </div>
        <template v-if="technicalReview">
          <p v-if="technicalReview.recommendation">{{ technicalReview.recommendation }}</p>
          <dl class="cpdo-review-facts">
            <div v-if="technicalReview.suggested_cost_php != null">
              <dt>Suggested cost</dt><dd>{{ formatCurrency(technicalReview.suggested_cost_php) }}</dd>
            </div>
            <div v-if="technicalReview.technical_feasibility_score != null">
              <dt>Feasibility score</dt><dd>{{ technicalReview.technical_feasibility_score }}/100</dd>
            </div>
            <div v-if="technicalReview.right_of_way_status">
              <dt>Right of way</dt><dd>{{ technicalReview.right_of_way_status }}</dd>
            </div>
            <div v-if="technicalReview.denr_ecc_status">
              <dt>DENR ECC</dt><dd>{{ technicalReview.denr_ecc_status }}</dd>
            </div>
          </dl>
          <p v-if="technicalReview.engineering_notes" class="cpdo-muted-copy">{{ technicalReview.engineering_notes }}</p>
        </template>
        <p v-else class="cpdo-muted-copy">No technical assessment has been recorded.</p>
      </section>

      <label v-if="editable" class="cpdo-refinement-field">
        <span>Refinement / project justification</span>
        <textarea v-model="refinementText" rows="4" maxlength="10000" />
        <small>Saving updates the proposal version and generates a brief from the available evidence.</small>
      </label>
      <section v-else class="cpdo-evidence-card">
        <p class="cpdo-section-label">PROJECT JUSTIFICATION</p>
        <p>{{ workspace?.proposal?.justification || 'No project justification has been recorded.' }}</p>
      </section>

      <section v-if="briefMarkdown" class="cpdo-generated-brief">
        <div>
          <p class="cpdo-section-label">SAVED VERSION {{ briefVersion }}</p>
          <h3>Generated evidence-based brief</h3>
        </div>
        <pre>{{ briefMarkdown }}</pre>
      </section>

      <section class="cpdo-attachments">
        <div class="cpdo-attachments__heading">
          <div>
            <p class="cpdo-section-label">SUPPORTING DOCUMENTS</p>
            <h3>File attachments</h3>
          </div>
          <label v-if="editable" class="cpdo-attach-button">
            + Attach Files
            <input
              type="file"
              multiple
              accept=".pdf,.xlsx,.csv,.jpg,.jpeg,.png"
              :disabled="saving || selectedFiles.length >= 10"
              @change="handleFiles"
            />
          </label>
        </div>
        <div class="cpdo-attachment-list">
          <button
            v-for="attachment in workspace?.proposal?.attachments || []"
            :key="`existing-${attachment.id}`"
            class="cpdo-file-chip"
            type="button"
            :disabled="downloadingId === attachment.id"
            @click="downloadAttachment(attachment)"
          >
            {{ downloadingId === attachment.id ? 'Downloading…' : attachment.original_name }}
          </button>
          <span
            v-for="(file, index) in selectedFiles"
            :key="`${file.name}-${index}`"
            class="cpdo-file-chip cpdo-file-chip--new"
          >
            {{ file.name }}
            <button type="button" :aria-label="`Remove ${file.name}`" @click="removeFile(index)">×</button>
          </span>
          <span v-if="!workspace?.proposal?.attachments?.length && !selectedFiles.length" class="cpdo-muted-copy">
            No supporting files attached.
          </span>
        </div>
        <p>PDF, XLSX, CSV, JPG, or PNG · up to 10 files per save, 10 MB each.</p>
        <p v-if="downloadError" class="cpdo-inline-error" role="alert">{{ downloadError }}</p>
      </section>
      <section class="cpdo-attachment-note">
        <strong>Direct submission to LDC is not available.</strong>
        <span>The current API supports proposal refinement and versioned brief generation, but not a CPDO-to-LDC handoff.</span>
      </section>
      <p v-if="error" class="cpdo-inline-error" role="alert">{{ error }}</p>
    </div>

    <footer class="cpdo-modal__footer">
      <button class="cpdo-button cpdo-button--secondary" type="button" :disabled="saving" @click="emit('close')">
        Close
      </button>
      <button
        v-if="editable"
        class="cpdo-button cpdo-button--primary"
        type="button"
        :disabled="loading || saving"
        @click="emit('save', { justification: refinementText, attachments: [...selectedFiles] })"
      >
        {{ saving ? 'Saving brief…' : 'Save & generate brief' }}
      </button>
      <button
        class="cpdo-button cpdo-button--disabled"
        type="button"
        disabled
        title="The current workflow has no CPDO-to-LDC submission endpoint."
      >
        Submit to LDC unavailable
      </button>
    </footer>
  </PortalModal>
</template>

<style scoped>
.cpdo-modal__header {
  display: flex;
  justify-content: space-between;
  gap: 20px;
  padding: 22px 26px 18px;
  border-bottom: 1px solid #e2e8f0;
}

.cpdo-modal__header h2 {
  margin: 0;
  color: #0f172a;
  font: 700 20px/1.35 "Libre Franklin", sans-serif;
}

.cpdo-modal__header p:not(.cpdo-eyebrow) {
  margin: 6px 0 0;
  color: #64748b;
  font-size: 13px;
}

.cpdo-eyebrow,
.cpdo-section-label {
  margin: 0 0 6px;
  color: #1d4ed8;
  font: 600 10px/1.4 "Source Code Pro", monospace;
  letter-spacing: .08em;
}

.cpdo-icon-button {
  flex: 0 0 36px;
  width: 36px;
  height: 36px;
  border: 0;
  border-radius: 6px;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 26px;
  line-height: 1;
}

.cpdo-icon-button:hover {
  background: #f1f5f9;
}

.cpdo-synthesis-body {
  display: grid;
  max-height: min(73vh, 760px);
  gap: 12px;
  overflow: auto;
  padding: 16px 22px;
}

.cpdo-synthesis-state {
  display: grid;
  justify-items: start;
  gap: 10px;
  padding: 28px;
  color: #475569;
  font-size: 14px;
}

.cpdo-synthesis-state--error {
  color: #b91c1c;
}

.cpdo-evidence-card {
  padding: 14px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #fff;
}

.cpdo-evidence-card--ai {
  border-color: #bfdbfe;
  background: #eff6ff;
}

.cpdo-evidence-card--public {
  border-color: #bfdbfe;
  background: #f8fbff;
}

.cpdo-evidence-card--technical {
  border-color: #fde68a;
  background: #fffbeb;
}

.cpdo-evidence-heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.cpdo-evidence-heading h3,
.cpdo-generated-brief h3 {
  margin: 0;
  color: #0f172a;
  font: 600 15px/1.4 "Libre Franklin", sans-serif;
}

.cpdo-evidence-card p {
  margin: 8px 0 0;
  color: #334155;
  font-size: 13px;
  line-height: 1.55;
}

.cpdo-status-tag {
  flex: 0 0 auto;
  padding: 4px 8px;
  border: 1px solid #dbeafe;
  border-radius: 999px;
  color: #1d4ed8;
  background: #fff;
  font-size: 10px;
  font-weight: 700;
  text-transform: capitalize;
}

.cpdo-theme-list {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 10px;
}

.cpdo-theme-list span {
  padding: 4px 8px;
  border: 1px solid #bfdbfe;
  border-radius: 999px;
  color: #1e40af;
  background: #fff;
  font-size: 11px;
}

.cpdo-analysis-sentiment {
  display: grid;
  gap: 4px;
  margin: 12px 0 0;
  color: #334155;
  font-size: 12px;
  line-height: 1.5;
}

.cpdo-analysis-sentiment strong {
  color: #1e40af;
}

.cpdo-report-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 9px;
  margin-top: 12px;
}

.cpdo-report-grid section {
  padding: 10px;
  border: 1px solid #dbeafe;
  border-radius: 6px;
  background: #fff;
}

.cpdo-report-grid h4 {
  margin: 0;
  color: #1e3a8a;
  font: 600 11px "Libre Franklin", sans-serif;
}

.cpdo-report-grid ul {
  margin: 6px 0 0;
  padding-left: 16px;
  color: #475569;
  font-size: 11px;
  line-height: 1.5;
}

.cpdo-report-grid p,
.cpdo-analysis-provenance {
  margin: 6px 0 0;
  color: #64748b;
  font-size: 10px;
  line-height: 1.5;
}

.cpdo-recommendation-list {
  display: grid;
  gap: 7px;
  margin-top: 10px;
}

.cpdo-recommendation-list article {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 9px;
  border: 1px solid #dbeafe;
  border-radius: 6px;
  background: #fff;
}

.cpdo-recommendation-list article p {
  margin: 0;
}

.cpdo-recommendation-list article span {
  flex: 0 0 auto;
  color: #1d4ed8;
  font: 600 11px "Source Code Pro", monospace;
}

.cpdo-review-facts {
  display: flex;
  flex-wrap: wrap;
  gap: 9px 18px;
  margin: 10px 0 0;
}

.cpdo-review-facts div {
  display: grid;
  gap: 3px;
}

.cpdo-review-facts dt {
  color: #64748b;
  font-size: 10px;
}

.cpdo-review-facts dd {
  margin: 0;
  color: #0f172a;
  font-size: 12px;
  font-weight: 700;
}

.cpdo-muted-copy {
  color: #64748b !important;
}

.cpdo-text-button {
  margin-top: 9px;
  padding: 0;
  border: 0;
  color: #1d4ed8;
  background: transparent;
  cursor: pointer;
  font-size: 12px;
  font-weight: 700;
}

.cpdo-refinement-field {
  display: grid;
  gap: 7px;
  color: #334155;
  font-size: 12px;
  font-weight: 700;
}

.cpdo-refinement-field textarea {
  width: 100%;
  padding: 10px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #0f172a;
  font: 400 13px/1.5 "Source Sans 3", sans-serif;
  resize: vertical;
}

.cpdo-refinement-field small {
  color: #64748b;
  font-size: 11px;
  font-weight: 400;
}

.cpdo-generated-brief {
  padding: 14px;
  border: 1px solid #a7f3d0;
  border-radius: 8px;
  background: #ecfdf5;
}

.cpdo-generated-brief pre {
  max-height: 220px;
  overflow: auto;
  margin: 10px 0 0;
  white-space: pre-wrap;
  color: #334155;
  font: 400 12px/1.6 "Source Sans 3", sans-serif;
}

.cpdo-attachments {
  padding: 12px;
  border: 1px solid #e2e8f0;
  border-radius: 7px;
  background: #f8fafc;
}

.cpdo-attachments__heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.cpdo-attachments__heading h3 {
  margin: 0;
  color: #334155;
  font: 600 13px "Libre Franklin", sans-serif;
}

.cpdo-attach-button {
  position: relative;
  padding: 6px 10px;
  overflow: hidden;
  border: 1px solid #2563eb;
  border-radius: 6px;
  color: #1d4ed8;
  background: #fff;
  cursor: pointer;
  font-size: 10px;
  font-weight: 700;
}

.cpdo-attach-button input {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  opacity: 0;
}

.cpdo-attachment-list {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 9px;
}

.cpdo-file-chip {
  max-width: 100%;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 4px 7px;
  overflow: hidden;
  border: 1px solid #e2e8f0;
  border-radius: 5px;
  color: #334155;
  background: #fff;
  cursor: pointer;
  font: 600 10px "Source Code Pro", monospace;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cpdo-file-chip--new {
  cursor: default;
}

.cpdo-file-chip--new button {
  padding: 0;
  border: 0;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 14px;
}

.cpdo-attachments > p {
  margin: 7px 0 0;
  color: #64748b;
  font-size: 10px;
}

.cpdo-attachment-note {
  display: grid;
  gap: 4px;
  padding: 12px;
  border: 1px dashed #cbd5e1;
  border-radius: 7px;
  color: #475569;
  background: #f8fafc;
  font-size: 11px;
}

.cpdo-attachment-note strong {
  color: #334155;
  font-size: 12px;
}

.cpdo-inline-error {
  margin: 0;
  color: #b91c1c !important;
  font-size: 12px;
}

.cpdo-modal__footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  padding: 14px 22px;
  border-top: 1px solid #e2e8f0;
  background: #f8fafc;
}

.cpdo-button {
  min-height: 36px;
  padding: 7px 12px;
  border: 1px solid transparent;
  border-radius: 6px;
  cursor: pointer;
  font-size: 12px;
  font-weight: 700;
}

.cpdo-button:disabled {
  cursor: not-allowed;
  opacity: .62;
}

.cpdo-button--secondary {
  border-color: #cbd5e1;
  color: #334155;
  background: #fff;
}

.cpdo-button--primary {
  color: #fff;
  background: #2563eb;
}

.cpdo-button--disabled {
  border-color: #e2e8f0;
  color: #64748b;
  background: #f1f5f9;
}

@media (max-width: 640px) {
  .cpdo-modal__header {
    padding-right: 18px;
    padding-left: 18px;
  }

  .cpdo-synthesis-body {
    padding: 14px;
  }
}
</style>
