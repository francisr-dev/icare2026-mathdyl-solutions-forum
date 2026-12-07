<script setup>
import { ref, watch } from 'vue'
import { apiDownload } from '../../lib/api'
import PortalModal from '../citizen/PortalModal.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  proposal: { type: Object, default: null },
  saving: { type: Boolean, default: false },
  revision: { type: Boolean, default: false },
  token: { type: String, default: '' },
})

const emit = defineEmits(['close', 'save'])

const projectCategories = [
  'Flood Control & Drainage',
  'Health & Social Infrastructure',
  'Roads & Bridges',
  'Public Markets & Utilities',
  'Streetlighting & Safety',
]

const fundingSources = [
  '20% Local Development Fund (LDF)',
  'General Fund (Annual Appropriation)',
  '5% LDRRMF (Disaster Risk Reduction)',
  'Special Education Fund (SEF)',
  'National / Regional Grant (DPWH / LGSF)',
]

function localDate(date) {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

function defaultDeadline() {
  const deadline = new Date()
  deadline.setDate(deadline.getDate() + 30)
  return localDate(deadline)
}

function emptyForm() {
  return {
    title: '',
    target_barangay: '',
    project_type: projectCategories[0],
    funding_source: fundingSources[0],
    project_start_date: '',
    project_end_date: '',
    estimated_cost_php: '',
    justification: '',
    feedback_start: localDate(new Date()),
    feedback_deadline: defaultDeadline(),
  }
}

function dateValue(value) {
  return value ? String(value).slice(0, 10) : ''
}

function targetBarangay(proposal) {
  if (proposal?.target_barangay) return proposal.target_barangay
  return String(proposal?.location || '')
    .replace(/,\s*Cabuyao City,\s*Laguna$/i, '')
    .replace(/^Cabuyao City,\s*Laguna$/i, '')
}

const form = ref(emptyForm())
const selectedFiles = ref([])
const downloadError = ref('')
const downloadingId = ref(null)

watch(
  () => [props.open, props.proposal],
  ([open, proposal]) => {
    if (!open) return

    form.value = {
      ...emptyForm(),
      title: proposal?.title || '',
      target_barangay: targetBarangay(proposal),
      project_type: proposal?.project_type || projectCategories[0],
      funding_source: proposal?.funding_source || fundingSources[0],
      project_start_date: dateValue(proposal?.project_start_date),
      project_end_date: dateValue(proposal?.project_end_date),
      estimated_cost_php: proposal?.estimated_cost_php == null ? '' : String(proposal.estimated_cost_php),
      justification: proposal?.justification || '',
      feedback_start: dateValue(proposal?.feedback_start) || localDate(new Date()),
      feedback_deadline: dateValue(proposal?.feedback_deadline) || defaultDeadline(),
    }
    selectedFiles.value = []
    downloadError.value = ''
  },
  { immediate: true },
)

function handleFiles(event) {
  selectedFiles.value = Array.from(event.target.files || []).slice(0, 10)
  event.target.value = ''
}

function removeFile(index) {
  selectedFiles.value.splice(index, 1)
}

async function downloadAttachment(attachment) {
  if (!props.proposal?.id) return
  downloadingId.value = attachment.id
  downloadError.value = ''

  try {
    const result = await apiDownload(
      `/cpdo/proposals/${props.proposal.id}/attachments/${attachment.id}`,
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

function submit() {
  emit('save', {
    fields: {
      title: form.value.title.trim(),
      target_barangay: form.value.target_barangay.trim() || null,
      project_type: form.value.project_type,
      funding_source: form.value.funding_source,
      project_start_date: form.value.project_start_date || null,
      project_end_date: form.value.project_end_date || null,
      estimated_cost_php: form.value.estimated_cost_php === '' ? null : Number(form.value.estimated_cost_php),
      justification: form.value.justification.trim(),
      feedback_start: form.value.feedback_start || null,
      feedback_deadline: form.value.feedback_deadline || null,
    },
    attachments: [...selectedFiles.value],
  })
}
</script>

<template>
  <PortalModal :open="open" labelledby="cpdo-proposal-title" size="wide" @close="emit('close')">
    <header class="cpdo-modal__header">
      <div>
        <h2 id="cpdo-proposal-title">
          {{ proposal ? (revision ? 'Revise Infrastructure Proposal' : 'Edit Infrastructure Proposal') : 'New Infrastructure Proposal' }}
        </h2>
        <p>CPDO Planning Initiation · FY 2026–2027</p>
      </div>
      <button class="cpdo-icon-button" type="button" aria-label="Close dialog" @click="emit('close')">×</button>
    </header>

    <form class="cpdo-proposal-form" @submit.prevent="submit">
      <div class="cpdo-form-grid">
        <label class="cpdo-field cpdo-field--wide">
          <span>Project Title</span>
          <input v-model="form.title" type="text" maxlength="200" required />
        </label>

        <label class="cpdo-field">
          <span>City / LGU (Locked)</span>
          <input type="text" value="Cabuyao City, Laguna" readonly />
        </label>
        <label class="cpdo-field">
          <span>Target Barangay</span>
          <input v-model="form.target_barangay" type="text" maxlength="255" placeholder="Barangay name" />
        </label>

        <label class="cpdo-field">
          <span>Project Category</span>
          <select v-model="form.project_type">
            <option v-for="category in projectCategories" :key="category" :value="category">{{ category }}</option>
          </select>
        </label>
        <label class="cpdo-field">
          <span>Plan Start Date</span>
          <input v-model="form.project_start_date" type="date" />
        </label>
        <label class="cpdo-field">
          <span>Plan End Date</span>
          <input v-model="form.project_end_date" type="date" />
        </label>

        <div class="cpdo-cost-field cpdo-field--wide">
          <div>
            <span>Preliminary Conceptual Cost Estimate (PHP)</span>
          </div>
          <input
            v-model="form.estimated_cost_php"
            type="number"
            min="0"
            step="0.01"
            placeholder="0.00"
          />
        </div>

        <label class="cpdo-field cpdo-field--wide">
          <span>Comments</span>
          <textarea v-model="form.justification" rows="3" maxlength="10000" required />
        </label>

        <section class="cpdo-attachments cpdo-field--wide" aria-labelledby="cpdo-attachments-title">
          <div class="cpdo-attachments__heading">
            <h3 id="cpdo-attachments-title">File Attachments (AIP, CLUP &amp; Geotagged Survey)</h3>
            <label class="cpdo-attach-button">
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
              v-for="attachment in proposal?.attachments || []"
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
            <span v-if="!proposal?.attachments?.length && !selectedFiles.length" class="cpdo-no-files">
              No supporting files attached.
            </span>
          </div>
          <p>PDF, XLSX, CSV, JPG, or PNG · up to 10 files per save, 10 MB each.</p>
          <p v-if="downloadError" class="cpdo-download-error" role="alert">{{ downloadError }}</p>
        </section>

        <details class="cpdo-consultation cpdo-field--wide">
          <summary>Public consultation window <span>(required before publishing)</span></summary>
          <div class="cpdo-consultation__fields">
            <label class="cpdo-field">
              <span>Feedback Starts</span>
              <input v-model="form.feedback_start" type="date" />
            </label>
            <label class="cpdo-field">
              <span>Feedback Deadline</span>
              <input v-model="form.feedback_deadline" type="date" />
            </label>
          </div>
        </details>
      </div>

      <footer class="cpdo-modal__footer">
        <button class="cpdo-button cpdo-button--secondary" type="button" :disabled="saving" @click="emit('close')">
          Cancel
        </button>
        <button class="cpdo-button cpdo-button--primary" type="submit" :disabled="saving">
          {{ saving ? 'Saving…' : 'Save' }}
        </button>
      </footer>
    </form>
  </PortalModal>
</template>

<style scoped>
.cpdo-modal__header {
  display: flex;
  justify-content: space-between;
  gap: 20px;
  padding: 18px 22px 14px;
  border-bottom: 1px solid #e2e8f0;
}

.cpdo-modal__header h2 {
  margin: 0;
  color: #0f172a;
  font: 700 20px/1.35 "Libre Franklin", sans-serif;
}

.cpdo-modal__header p {
  margin: 5px 0 0;
  color: #64748b;
  font-size: 12px;
}

.cpdo-icon-button {
  flex: 0 0 32px;
  width: 32px;
  height: 32px;
  border: 0;
  border-radius: 6px;
  color: #64748b;
  background: transparent;
  cursor: pointer;
  font-size: 24px;
  line-height: 1;
}

.cpdo-icon-button:hover {
  background: #f1f5f9;
}

.cpdo-proposal-form {
  max-height: min(78vh, 790px);
  overflow: auto;
}

.cpdo-form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px 14px;
  padding: 16px 22px;
}

.cpdo-field {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: 5px;
  color: #334155;
  font-size: 11px;
  font-weight: 700;
}

.cpdo-field--wide {
  grid-column: 1 / -1;
}

.cpdo-field input,
.cpdo-field select,
.cpdo-field textarea,
.cpdo-cost-field > input {
  width: 100%;
  min-height: 38px;
  padding: 8px 10px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #0f172a;
  background: #fff;
  font: 400 13px/1.45 "Source Sans 3", sans-serif;
}

.cpdo-field textarea {
  min-height: 68px;
  resize: vertical;
}

.cpdo-field input:focus,
.cpdo-field select:focus,
.cpdo-field textarea:focus,
.cpdo-cost-field > input:focus {
  border-color: #2563eb;
  outline: 3px solid rgb(37 99 235 / 14%);
}

.cpdo-field input[readonly] {
  background: #f8fafc;
}

.cpdo-cost-field {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 10px;
  border: 1px solid #dbeafe;
  border-radius: 7px;
  background: #f8fbff;
}

.cpdo-cost-field span,
.cpdo-cost-field small {
  display: block;
}

.cpdo-cost-field span {
  color: #1e3a8a;
  font-size: 11px;
  font-weight: 700;
}

.cpdo-cost-field small {
  margin-top: 3px;
  color: #64748b;
  font-size: 10px;
  font-weight: 400;
}

.cpdo-cost-field > input {
  width: min(220px, 48%);
  flex: 0 0 auto;
  text-align: right;
  font-family: "Source Code Pro", monospace;
  font-variant-numeric: tabular-nums;
}

.cpdo-attachments {
  padding: 10px;
  border: 1px solid #e2e8f0;
  border-radius: 7px;
  background: #f8fafc;
}

.cpdo-attachments__heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.cpdo-attachments__heading h3 {
  margin: 0;
  color: #334155;
  font-size: 11px;
  font-weight: 700;
}

.cpdo-attach-button {
  position: relative;
  flex: 0 0 auto;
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

.cpdo-attach-button:hover {
  background: #eff6ff;
}

.cpdo-attach-button input {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  opacity: 0;
  cursor: pointer;
}

.cpdo-attach-button input:disabled {
  cursor: not-allowed;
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

.cpdo-file-chip:hover:not(:disabled) {
  border-color: #93c5fd;
  color: #1d4ed8;
}

.cpdo-file-chip:disabled {
  cursor: wait;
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
  line-height: 1;
}

.cpdo-no-files,
.cpdo-attachments > p {
  color: #64748b;
  font-size: 10px;
  font-weight: 400;
}

.cpdo-no-files {
  padding: 4px 2px;
}

.cpdo-attachments > p {
  margin: 7px 0 0;
}

.cpdo-download-error {
  color: #b91c1c !important;
}

.cpdo-consultation {
  padding: 9px 10px;
  border: 1px solid #dbeafe;
  border-radius: 7px;
  color: #1e40af;
  background: #eff6ff;
}

.cpdo-consultation summary {
  cursor: pointer;
  font-size: 11px;
  font-weight: 700;
}

.cpdo-consultation summary span {
  color: #64748b;
  font-weight: 400;
}

.cpdo-consultation__fields {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin-top: 12px;
}

.cpdo-modal__footer {
  display: flex;
  justify-content: flex-end;
  gap: 9px;
  padding: 12px 22px;
  border-top: 1px solid #e2e8f0;
  background: #f8fafc;
}

.cpdo-button {
  min-height: 36px;
  padding: 7px 13px;
  border: 1px solid transparent;
  border-radius: 6px;
  cursor: pointer;
  font-size: 12px;
  font-weight: 700;
}

.cpdo-button:disabled {
  cursor: wait;
  opacity: .62;
}

.cpdo-button--secondary {
  border-color: #e2e8f0;
  color: #334155;
  background: #f1f5f9;
}

.cpdo-button--primary {
  color: #fff;
  background: #2563eb;
}

.cpdo-button--primary:hover:not(:disabled) {
  background: #1d4ed8;
}

@media (max-width: 600px) {
  .cpdo-form-grid {
    grid-template-columns: 1fr;
    padding: 14px;
  }

  .cpdo-field--wide {
    grid-column: auto;
  }

  .cpdo-modal__header,
  .cpdo-modal__footer {
    padding-right: 14px;
    padding-left: 14px;
  }

  .cpdo-cost-field {
    align-items: stretch;
    flex-direction: column;
  }

  .cpdo-cost-field > input {
    width: 100%;
  }

  .cpdo-consultation__fields {
    grid-template-columns: 1fr;
  }
}
</style>
