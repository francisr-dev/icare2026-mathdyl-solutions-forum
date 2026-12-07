<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue'

const props = defineProps({
  review: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['close', 'decide', 'enact', 'download'])
const activeTab = ref('audit')
const commentsField = ref(null)
const decisionForm = reactive({ decision_reason: '' })

const readOnly = computed(() => props.review?.status !== 'city_council_review')
const proposal = computed(() => props.review?.proposal || {})
const snapshot = computed(() => proposal.value.snapshot || {})
const technical = computed(() => props.review?.technical_audit || {})
const publicAudit = computed(() => props.review?.public_audit || {})
const developmentFund = computed(() => props.review?.development_fund || {})
const clup = computed(() => props.review?.clup || {})
const technicalReadinessPasses = computed(() =>
  technical.value.geotagged_survey_validated === true
  && technical.value.soil_bearing_test_status === 'passed'
  && technical.value.right_of_way_status === 'clear'
  && technical.value.denr_ecc_status === 'clear',
)
const fundCapPasses = computed(() => {
  const commitmentValue = developmentFund.value.commitment_php
  const capValue = developmentFund.value.cap_php
  if (commitmentValue === null || commitmentValue === undefined || commitmentValue === '') return false
  if (capValue === null || capValue === undefined || capValue === '') return false
  const commitment = Number(commitmentValue)
  const cap = Number(capValue)
  return developmentFund.value.check === 'pass'
    && Number.isFinite(commitment)
    && Number.isFinite(cap)
    && commitment <= cap
})
const clupPasses = computed(() => clup.value.check === 'pass' && technicalReadinessPasses.value)
const canEnact = computed(() => fundCapPasses.value && clupPasses.value)
const clupStatus = computed(() => {
  if (clup.value.check === 'fail') return 'FAIL'
  if (clupPasses.value) return 'PASS'
  if (clup.value.check === 'pass' || clup.value.check === 'pending') return 'INCOMPLETE'
  return 'PENDING'
})
const projectCategory = computed(() => snapshot.value.project_type || snapshot.value.category || 'Infrastructure Project')
const projectDescription = computed(() =>
  snapshot.value.justification || snapshot.value.description || 'No project description recorded.',
)

watch(() => props.review, (review) => {
  activeTab.value = 'audit'
  decisionForm.decision_reason = review?.decision_reason || ''
}, { immediate: true })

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
    : new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium' }).format(date)
}

function compactCurrency(value) {
  if (value === null || value === undefined || value === '') return 'Not recorded'
  const amount = Number(value)
  return Number.isFinite(amount)
    ? new Intl.NumberFormat('en-PH', {
      style: 'currency',
      currency: 'PHP',
      notation: 'compact',
      maximumFractionDigits: 1,
    }).format(amount)
    : 'Not recorded'
}

function clearanceLabel(status, isEcc = false) {
  return ({
    clear: isEcc ? 'Passed' : 'Clear',
    pending: 'Pending',
    needs_revision: 'Needs Revision',
    not_applicable: 'Not Applicable',
    blocked: 'Blocked',
  })[status] || 'Not recorded'
}

async function requestDecision(decision) {
  if (!decisionForm.decision_reason.trim()) {
    activeTab.value = 'audit'
    await nextTick()
    commentsField.value?.setCustomValidity('Comments are required.')
    commentsField.value?.reportValidity()
    return
  }

  const fields = { decision_reason: decisionForm.decision_reason.trim() }
  if (decision === 'enacted') {
    emit('enact', fields)
    return
  }

  emit('decide', { decision, fields })
}
</script>

<template>
  <div class="legislative-modal-backdrop" @click.self="emit('close')">
    <section
      class="legislative-modal"
      role="dialog"
      aria-modal="true"
      aria-labelledby="legislative-review-title"
    >
      <header class="legislative-modal__header">
        <div>
          <p class="legislative-modal__eyebrow">LEGISLATIVE DOCKET · #{{ review?.id || '—' }}</p>
          <h2 id="legislative-review-title">City Council Ordinance Review</h2>
          <div class="legislative-modal__project">
            <span>{{ proposal.title || 'Proposal review' }}</span>
            <span class="legislative-modal__category">{{ projectCategory }}</span>
          </div>
        </div>
        <button class="legislative-modal__close" type="button" aria-label="Close review" @click="emit('close')">×</button>
      </header>

      <nav class="legislative-modal__tabs" aria-label="Review details">
        <button :class="{ 'is-active': activeTab === 'audit' }" type="button" @click="activeTab = 'audit'">
          Ordinance Review
        </button>
        <button :class="{ 'is-active': activeTab === 'trail' }" type="button" @click="activeTab = 'trail'">
          Full Trail &amp; Specs
        </button>
      </nav>

      <div v-if="loading" class="legislative-modal__state" role="status">Loading proposal audit…</div>
      <div v-else-if="review" class="legislative-modal__body">
        <template v-if="activeTab === 'audit'">
          <div class="legislative-audit-grid">
            <article class="legislative-audit-card">
              <div>
                <h3>Proposed Budget</h3>
                <p>{{ compactCurrency(snapshot.estimated_cost_php) }}</p>
                <small>Estimated project cost · Fund-cap validation is a separate enactment requirement.</small>
              </div>
              <span class="legislative-audit-card__status">PROPOSED</span>
            </article>
            <article class="legislative-audit-card" :class="`is-${clupStatus.toLowerCase()}`">
              <div>
                <h3>Land Use &amp; Zoning (CLUP)</h3>
                <p>{{ clup.evidence || 'Land-use finding not recorded.' }}</p>
                <small v-if="!technicalReadinessPasses">
                  Requires validated geotagging, passed soil bearing, clear ROW, and passed DENR ECC.
                </small>
              </div>
              <span class="legislative-audit-card__status">{{ clupStatus }}</span>
            </article>
          </div>

          <div class="legislative-audit-grid legislative-audit-grid--secondary">
            <article class="legislative-evidence-card">
              <h3>Public Audit Trail</h3>
              <strong>{{ publicAudit.verified_upvotes || 0 }} Verified Upvotes</strong>
              <p>Verified Members <span>•</span> {{ proposal.location || proposal.region || 'Location not recorded' }}</p>
              <small>{{ publicAudit.approved_comments_count || 0 }} approved comments</small>
            </article>
            <article class="legislative-evidence-card">
              <h3>DPWH Technical Audit</h3>
              <strong>Feasibility: {{ technical.technical_feasibility_score ?? '—' }} / 100</strong>
              <p>
                {{ technical.geotagged_survey_validated === true ? 'Geotag Validated' : technical.geotagged_survey_validated === false ? 'Geotag Not Validated' : 'Geotag Not Recorded' }}
                <span>•</span>
                Soil {{ technical.soil_bearing_test_kpa == null ? 'not recorded' : `${technical.soil_bearing_test_kpa} kPa` }}
                <span>•</span>
                ROW {{ clearanceLabel(technical.right_of_way_status) }}
                <span>•</span>
                ECC {{ clearanceLabel(technical.denr_ecc_status, true) }}
              </p>
            </article>
          </div>

          <section class="legislative-project-description">
            <h3>Project Description</h3>
            <p>{{ projectDescription }}</p>
          </section>

          <label v-if="!readOnly" class="legislative-comments">
            <span>Comments</span>
            <textarea
              ref="commentsField"
              v-model="decisionForm.decision_reason"
              rows="3"
              maxlength="10000"
              required
              placeholder="Record the council's comments or decision rationale…"
              @input="commentsField?.setCustomValidity('')"
            />
          </label>
          <section v-else class="legislative-readonly-comments">
            <h3>Comments</h3>
            <p>{{ review.decision_reason || 'No comments recorded.' }}</p>
            <p v-if="review.status === 'enacted'" class="legislative-readonly-comments__details">
              Ordinance {{ review.enactment_details?.ordinance_number || '—' }}
              <span>•</span>
              Implementation budget {{ formatCurrency(review.enactment_details?.implementation_budget_php) }}
              <span>•</span>
              {{ formatDate(review.enactment_details?.implementation_start_date) }} – {{ formatDate(review.enactment_details?.implementation_end_date) }}
            </p>
          </section>
        </template>

        <div v-else class="legislative-trail">
          <section>
            <h3>Proposal Specifications</h3>
            <dl>
              <div><dt>Project category</dt><dd>{{ snapshot.category || snapshot.project_type || '—' }}</dd></div>
              <div><dt>Region</dt><dd>{{ proposal.region || '—' }}</dd></div>
              <div><dt>Location</dt><dd>{{ proposal.location || '—' }}</dd></div>
              <div><dt>Estimated cost</dt><dd>{{ formatCurrency(snapshot.estimated_cost_php) }}</dd></div>
              <div><dt>Proposal version</dt><dd>{{ proposal.proposal_version_id || '—' }}</dd></div>
            </dl>
            <p>{{ snapshot.justification || snapshot.description || 'No proposal justification recorded.' }}</p>
            <p v-if="snapshot.objectives"><strong>Objectives:</strong> {{ snapshot.objectives }}</p>
          </section>
          <section>
            <h3>Public Participation</h3>
            <div class="legislative-trail__metrics">
              <span><strong>{{ publicAudit.approved_comments_count || 0 }}</strong> approved comments</span>
              <span><strong>{{ publicAudit.verified_upvotes || 0 }}</strong> verified upvotes</span>
            </div>
            <ul v-if="publicAudit.comments_by_category?.length">
              <li v-for="item in publicAudit.comments_by_category" :key="item.category">
                {{ item.category }}: {{ item.comments_count }} comments
              </li>
            </ul>
            <p v-if="publicAudit.concern_analysis?.summary">{{ publicAudit.concern_analysis.summary }}</p>
            <p v-else>No AI public-comment synthesis is available.</p>
            <ul v-if="publicAudit.concern_analysis?.themes?.length">
              <li v-for="(theme, index) in publicAudit.concern_analysis.themes" :key="index">
                {{ typeof theme === 'string' ? theme : theme.label || theme.theme || JSON.stringify(theme) }}
              </li>
            </ul>
          </section>
          <section>
            <h3>Technical Validation</h3>
            <p><strong>Review decision:</strong> {{ technical.decision || '—' }} · {{ technical.office_name || 'Review office not recorded' }}</p>
            <p><strong>Feasibility score:</strong> {{ technical.technical_feasibility_score ?? '—' }}</p>
            <p><strong>Geotagged survey:</strong> {{ technical.geotagged_survey_validated === true ? 'Validated' : technical.geotagged_survey_validated === false ? 'Not validated' : 'Not recorded' }}</p>
            <p><strong>Soil bearing test:</strong> {{ technical.soil_bearing_test_kpa == null ? 'Not recorded' : `${technical.soil_bearing_test_kpa} kPa` }} · {{ technical.soil_bearing_test_status || 'Pending' }}</p>
            <p><strong>ROW clearance:</strong> {{ clearanceLabel(technical.right_of_way_status) }} · <strong>DENR ECC:</strong> {{ clearanceLabel(technical.denr_ecc_status, true) }}</p>
            <p><strong>Recommendation:</strong> {{ technical.recommendation || technical.comments || 'No recommendation recorded.' }}</p>
            <div class="legislative-trail__files">
              <button
                v-if="technical.assessment_document_url"
                type="button"
                @click="emit('download', technical.assessment_document_url, 'technical-assessment')"
              >
                Download technical assessment
              </button>
              <button
                v-if="technical.cost_plan_document_url"
                type="button"
                @click="emit('download', technical.cost_plan_document_url, 'technical-cost-plan')"
              >
                Download cost plan
              </button>
              <button
                v-for="attachment in technical.attachments || []"
                :key="attachment.id"
                type="button"
                @click="emit('download', attachment.download_url, attachment.original_name)"
              >
                {{ attachment.original_name }}
              </button>
              <p v-if="!technical.assessment_document_url && !technical.cost_plan_document_url && !technical.attachments?.length">
                No technical-review files attached.
              </p>
            </div>
          </section>
        </div>
      </div>

      <footer v-if="review" class="legislative-modal__footer">
        <p v-if="error" class="legislative-modal__error" role="alert">{{ error }}</p>
        <template v-if="!readOnly">
          <button class="legislative-button legislative-button--danger" type="button" :disabled="busy" @click="requestDecision('rejected')">
            Reject
          </button>
          <button class="legislative-button legislative-button--muted" type="button" :disabled="busy" @click="requestDecision('for_revision')">
            Revise
          </button>
          <button
            class="legislative-button legislative-button--primary"
            type="button"
            :disabled="busy || !canEnact"
            :title="canEnact ? '' : 'Fund-cap and CLUP findings must pass, and all required technical checks must pass before enactment.'"
            @click="requestDecision('enacted')"
          >
            Enact
          </button>
        </template>
        <button v-else class="legislative-button legislative-button--muted" type="button" @click="emit('close')">Close</button>
      </footer>
    </section>
  </div>
</template>

<style scoped>
.legislative-modal-backdrop {
  position: fixed;
  z-index: 100;
  inset: 0;
  display: grid;
  place-items: center;
  padding: 18px;
  background: rgb(15 23 42 / 62%);
}

.legislative-modal {
  width: min(100%, 620px);
  max-height: min(92vh, 900px);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid #dbe3ee;
  border-radius: 12px;
  color: #172033;
  background: #f8fafc;
  box-shadow: 0 24px 70px rgb(15 23 42 / 25%);
}

.legislative-modal__header {
  padding: 22px 24px 18px;
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
  border-bottom: 1px solid #e2e8f0;
  background: #fff;
}

.legislative-modal__eyebrow {
  margin: 0 0 6px;
  color: #1d4ed8;
  font: 600 10px "Source Code Pro", monospace;
  letter-spacing: .08em;
}

.legislative-modal__header h2 {
  margin: 0;
  font: 700 19px/1.35 "Libre Franklin", sans-serif;
}

.legislative-modal__project {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 5px;
  color: #64748b;
  font-size: 11px;
}

.legislative-modal__category {
  padding: 4px 8px;
  border: 1px solid #bfdbfe;
  border-radius: 999px;
  color: #1d4ed8;
  background: #eff6ff;
  font-size: 10px;
  font-weight: 650;
}

.legislative-modal__close {
  width: 34px;
  height: 34px;
  border: 0;
  border-radius: 6px;
  color: #64748b;
  background: #f1f5f9;
  cursor: pointer;
  font-size: 24px;
  line-height: 1;
}

.legislative-modal__tabs {
  padding: 0 24px;
  display: flex;
  gap: 20px;
  border-bottom: 1px solid #e2e8f0;
  background: #fff;
}

.legislative-modal__tabs button {
  padding: 13px 2px 11px;
  border: 0;
  border-bottom: 2px solid transparent;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 12px;
  font-weight: 650;
}

.legislative-modal__tabs button.is-active {
  border-bottom-color: #1d4ed8;
  color: #1d4ed8;
}

.legislative-modal__body {
  min-height: 180px;
  overflow-y: auto;
  padding: 18px 24px 24px;
}

.legislative-modal__state {
  padding: 32px;
  color: #64748b;
  text-align: center;
}

.legislative-audit-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  margin-bottom: 10px;
}

.legislative-audit-card {
  min-width: 0;
  min-height: 67px;
  padding: 12px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #f8fafc;
}

.legislative-audit-card.is-pass {
  border-color: #a7f3d0;
  background: #ecfdf5;
}

.legislative-audit-card.is-fail,
.legislative-audit-card.is-incomplete {
  border-color: #fecaca;
  background: #fef2f2;
}

.legislative-audit-card h3,
.legislative-evidence-card h3,
.legislative-project-description h3,
.legislative-readonly-comments h3 {
  margin: 0 0 6px;
  color: #64748b;
  font: 650 10px "Libre Franklin", sans-serif;
}

.legislative-audit-card.is-pass h3 {
  color: #047857;
}

.legislative-audit-card p {
  margin: 0;
  color: #334155;
  font-size: 11px;
  line-height: 1.4;
  overflow-wrap: anywhere;
}

.legislative-audit-card small {
  display: block;
  margin-top: 4px;
  color: #64748b;
  font-size: 9px;
  line-height: 1.35;
}

.legislative-audit-card.is-pass p {
  color: #065f46;
  font-family: "Source Code Pro", monospace;
  font-size: 10px;
  font-weight: 600;
}

.legislative-audit-card__status {
  flex: 0 0 auto;
  padding: 5px 8px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #64748b;
  background: #fff;
  font: 650 9px "Source Code Pro", monospace;
}

.is-pass .legislative-audit-card__status {
  border-color: #a7f3d0;
  color: #047857;
}

.is-fail .legislative-audit-card__status,
.is-incomplete .legislative-audit-card__status {
  border-color: #fecaca;
  color: #b91c1c;
}

.legislative-evidence-card,
.legislative-project-description,
.legislative-readonly-comments {
  min-width: 0;
  padding: 12px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #f8fafc;
}

.legislative-evidence-card strong {
  display: block;
  margin-bottom: 4px;
  color: #1e293b;
  font-size: 11px;
}

.legislative-evidence-card p,
.legislative-evidence-card small,
.legislative-project-description p,
.legislative-readonly-comments p {
  margin: 0;
  color: #64748b;
  font-size: 10px;
  line-height: 1.5;
}

.legislative-evidence-card p span,
.legislative-readonly-comments__details span {
  padding: 0 2px;
  color: #94a3b8;
}

.legislative-evidence-card small {
  display: block;
  margin-top: 4px;
  color: #94a3b8;
  font-size: 9px;
}

.legislative-project-description {
  margin-bottom: 10px;
  background: #fff;
}

.legislative-project-description h3 {
  color: #475569;
}

.legislative-project-description p,
.legislative-readonly-comments p {
  color: #334155;
  font-size: 11px;
}

.legislative-comments {
  display: grid;
  gap: 5px;
  color: #475569;
  font-size: 10px;
  font-weight: 650;
}

.legislative-comments textarea {
  width: 100%;
  min-height: 68px;
  padding: 9px 10px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #172033;
  background: #fff;
  font: 400 11px/1.5 "Source Sans 3", sans-serif;
  resize: vertical;
}

.legislative-comments textarea:focus {
  border-color: #2563eb;
  outline: 3px solid rgb(37 99 235 / 13%);
}

.legislative-readonly-comments__details {
  margin-top: 7px !important;
  padding-top: 7px;
  border-top: 1px solid #e2e8f0;
  color: #64748b !important;
}

.legislative-modal__footer {
  padding: 12px 20px;
  display: flex;
  align-items: center;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 8px;
  border-top: 1px solid #e2e8f0;
  background: #fff;
}

.legislative-modal__summary {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  margin-bottom: 17px;
}

.legislative-modal__summary div {
  min-width: 0;
  display: grid;
  gap: 6px;
  padding: 12px;
  border: 1px solid #e2e8f0;
  border-radius: 7px;
  background: #fff;
}

.legislative-modal__summary span {
  color: #64748b;
  font-size: 10px;
  font-weight: 650;
}

.legislative-modal__summary strong {
  overflow-wrap: anywhere;
  color: #0f172a;
  font-size: 13px;
}

.legislative-audit-form {
  display: grid;
  gap: 14px;
}

.legislative-audit-form__grid,
.legislative-readonly__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}

.legislative-audit-form fieldset,
.legislative-readonly__grid article,
.legislative-readonly__enactment,
.legislative-trail section {
  min-width: 0;
  padding: 14px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #fff;
}

.legislative-audit-form legend {
  padding: 0 5px;
  color: #0f172a;
  font: 650 12px "Libre Franklin", sans-serif;
}

.legislative-audit-form label,
.legislative-enactment-fields label {
  display: grid;
  gap: 5px;
  margin-bottom: 11px;
  color: #475569;
  font-size: 10px;
  font-weight: 650;
}

.legislative-audit-form input,
.legislative-audit-form select,
.legislative-audit-form textarea,
.legislative-enactment-fields input {
  width: 100%;
  min-height: 36px;
  padding: 7px 9px;
  border: 1px solid #cbd5e1;
  border-radius: 5px;
  color: #172033;
  background: #fff;
  font: 400 12px "Source Sans 3", sans-serif;
}

.legislative-audit-form textarea {
  resize: vertical;
}

.legislative-audit-form input:focus,
.legislative-audit-form select:focus,
.legislative-audit-form textarea:focus,
.legislative-enactment-fields input:focus {
  border-color: #2563eb;
  outline: 3px solid rgb(37 99 235 / 13%);
}

.legislative-audit-form__wide {
  display: grid;
  gap: 6px;
  color: #475569;
  font-size: 11px;
  font-weight: 650;
}

.legislative-enactment-fields {
  padding: 15px;
  border: 1px solid #93c5fd;
  border-radius: 8px;
  background: #eff6ff;
}

.legislative-enactment-fields h3 {
  margin: 0 0 12px;
  color: #1e3a8a;
  font: 650 13px "Libre Franklin", sans-serif;
}

.legislative-enactment-fields > div {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.legislative-enactment-fields p {
  margin: 0;
  color: #475569;
  font-size: 10px;
}

.legislative-audit-form__actions,
.legislative-modal__footer {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 8px;
}

.legislative-modal__footer {
  padding: 12px 24px;
  border-top: 1px solid #e2e8f0;
  background: #fff;
}

.legislative-modal__error {
  flex: 1;
  margin: 0 auto 0 0;
  color: #b91c1c;
  font-size: 11px;
}

.legislative-button {
  min-height: 36px;
  padding: 7px 12px;
  border: 1px solid transparent;
  border-radius: 5px;
  cursor: pointer;
  font: 650 11px "Source Sans 3", sans-serif;
}

.legislative-button:disabled {
  cursor: wait;
  opacity: .6;
}

.legislative-button--primary {
  color: #fff;
  background: #1d4ed8;
}

.legislative-button--primary:hover:not(:disabled) {
  background: #1e40af;
}

.legislative-button--muted {
  border-color: #cbd5e1;
  color: #334155;
  background: #fff;
}

.legislative-button--danger {
  color: #fff;
  background: #b91c1c;
}

.legislative-readonly {
  display: grid;
  gap: 12px;
  color: #475569;
  font-size: 11px;
  line-height: 1.55;
}

.legislative-readonly h3,
.legislative-trail h3 {
  margin: 0 0 10px;
  color: #0f172a;
  font: 650 12px "Libre Franklin", sans-serif;
}

.legislative-readonly__grid article p,
.legislative-readonly__enactment p {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  margin: 6px 0;
}

.legislative-readonly__grid article span,
.legislative-readonly__enactment span {
  color: #64748b;
}

.legislative-readonly__grid article strong,
.legislative-readonly__enactment strong {
  color: #1e293b;
  text-align: right;
}

.legislative-readonly__grid .legislative-readonly__evidence {
  display: block;
  margin-top: 12px;
  padding-top: 10px;
  border-top: 1px solid #f1f5f9;
}

.legislative-readonly__byline {
  color: #64748b;
  font-size: 10px;
}

.legislative-trail {
  display: grid;
  gap: 12px;
  color: #475569;
  font-size: 11px;
  line-height: 1.55;
}

.legislative-trail dl {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px 16px;
  margin: 0 0 12px;
}

.legislative-trail dl div {
  display: grid;
  gap: 3px;
}

.legislative-trail dt {
  color: #64748b;
  font-size: 9px;
}

.legislative-trail dd {
  margin: 0;
  color: #172033;
  font-weight: 650;
}

.legislative-trail section > p:last-child {
  margin-bottom: 0;
}

.legislative-trail__metrics {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.legislative-trail__metrics span {
  padding: 7px 9px;
  border: 1px solid #dbeafe;
  border-radius: 5px;
  color: #1e40af;
  background: #eff6ff;
}

.legislative-trail__metrics strong {
  margin-right: 3px;
  font-size: 14px;
}

.legislative-trail__files {
  display: flex;
  flex-wrap: wrap;
  gap: 7px;
  margin-top: 10px;
}

.legislative-trail__files button {
  padding: 7px 9px;
  border: 1px solid #bfdbfe;
  border-radius: 5px;
  color: #1d4ed8;
  background: #eff6ff;
  cursor: pointer;
  font-size: 10px;
}

.legislative-trail__files p {
  margin: 0;
  color: #64748b;
}

@media (max-width: 650px) {
  .legislative-modal-backdrop {
    padding: 0;
  }

  .legislative-modal {
    max-height: 100vh;
    height: 100vh;
    border-radius: 0;
  }

  .legislative-modal__header,
  .legislative-modal__body,
  .legislative-modal__tabs,
  .legislative-modal__footer {
    padding-right: 16px;
    padding-left: 16px;
  }

  .legislative-audit-form__grid,
  .legislative-readonly__grid,
  .legislative-audit-grid,
  .legislative-enactment-fields > div,
  .legislative-trail dl {
    grid-template-columns: 1fr;
  }
}
</style>
