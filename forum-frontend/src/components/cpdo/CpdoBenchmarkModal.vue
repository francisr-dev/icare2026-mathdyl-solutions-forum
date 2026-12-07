<script setup>
import { computed } from 'vue'
import PortalModal from '../citizen/PortalModal.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  proposal: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  budgetAnalysis: { type: Object, default: null },
  budgetLoading: { type: Boolean, default: false },
  budgetError: { type: String, default: '' },
})

const emit = defineEmits(['close', 'edit', 'proceed', 'refresh-budget'])

const amount = computed(() => {
  if (props.proposal?.estimated_cost_php === null || props.proposal?.estimated_cost_php === undefined || props.proposal?.estimated_cost_php === '') {
    return 'Not provided'
  }
  const value = Number(props.proposal?.estimated_cost_php)
  return Number.isFinite(value)
    ? new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 0 }).format(value)
    : 'Not provided'
})

const alreadySubmitted = computed(() =>
  ['pending', 'under_review', 'validated'].includes(props.proposal?.technical_review_status),
)

const sourceSnapshot = computed(() => props.budgetAnalysis?.source_snapshot || {})

function formatCurrency(value) {
  const amount = Number(value)
  return Number.isFinite(amount)
    ? new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 0 }).format(amount)
    : 'Not available'
}

function formatVariance(value) {
  const amount = Number(value)
  if (!Number.isFinite(amount)) return 'Not available'

  return `${amount > 0 ? '+' : ''}${amount.toFixed(1)}%`
}
</script>

<template>
  <PortalModal :open="open" labelledby="cpdo-benchmark-title" size="wide" @close="emit('close')">
    <header class="cpdo-modal__header">
      <div>
        <p class="cpdo-eyebrow">CABUYAO DPWH CONTRACT REFERENCES</p>
        <h2 id="cpdo-benchmark-title">Historical Budget Remarks</h2>
        <p>{{ proposal?.title || 'Infrastructure proposal' }}</p>
      </div>
      <button class="cpdo-icon-button" type="button" aria-label="Close dialog" @click="emit('close')">×</button>
    </header>

    <div class="cpdo-benchmark-body">
      <div class="cpdo-budget-card">
        <span>Proposed Project Budget</span>
        <strong>{{ amount }}</strong>
        <small>Proposal estimate · {{ proposal?.region || 'Region not specified' }}</small>
      </div>

      <section class="cpdo-budget-analysis" aria-live="polite">
        <header class="cpdo-budget-analysis__heading">
          <div>
            <strong>AI planning note</strong>
            <span v-if="budgetAnalysis?.source_record_count != null">
              {{ budgetAnalysis.source_record_count }} comparable contract{{ budgetAnalysis.source_record_count === 1 ? '' : 's' }}
            </span>
          </div>
          <button type="button" :disabled="budgetLoading" @click="emit('refresh-budget')">
            {{ budgetLoading ? 'Analyzing…' : budgetAnalysis ? 'Refresh analysis' : 'Generate analysis' }}
          </button>
        </header>

        <p v-if="budgetLoading" class="cpdo-budget-analysis__message" role="status">
          Comparing this estimate with same-type Cabuyao DPWH contract records…
        </p>
        <p v-else-if="budgetError" class="cpdo-action-error" role="alert">{{ budgetError }}</p>
        <template v-else-if="budgetAnalysis">
          <p class="cpdo-budget-analysis__assessment">
            <strong>{{ budgetAnalysis.status === 'insufficient_data' ? 'Insufficient comparable data' : (budgetAnalysis.assessment || 'Advisory') }}</strong>
            <span v-if="budgetAnalysis.remarks">{{ budgetAnalysis.remarks }}</span>
          </p>
          <dl v-if="sourceSnapshot.source_record_count" class="cpdo-budget-reference-grid">
            <div>
              <dt>Median approved budget</dt>
              <dd>{{ formatCurrency(sourceSnapshot.median_approved_budget_php) }}</dd>
            </div>
            <div>
              <dt>Median contract cost</dt>
              <dd>{{ formatCurrency(sourceSnapshot.median_contract_cost_php) }}</dd>
            </div>
            <div>
              <dt>Median cost variance</dt>
              <dd>{{ formatVariance(sourceSnapshot.median_contract_variance_pct) }}</dd>
            </div>
            <div>
              <dt>Contract years</dt>
              <dd>{{ sourceSnapshot.year_range?.join('–') || 'Not available' }}</dd>
            </div>
          </dl>
          <ul v-if="budgetAnalysis.caveats?.length" class="cpdo-budget-caveats">
            <li v-for="(caveat, index) in budgetAnalysis.caveats" :key="`${index}-${caveat}`">{{ caveat }}</li>
          </ul>
          <small v-if="budgetAnalysis.provider_model">Generated with {{ budgetAnalysis.provider_model }}</small>
        </template>
        <p v-else class="cpdo-budget-analysis__message">
          Historical remarks use same-type contracts from the configured Cabuyao CSV and require at least three eligible examples.
        </p>
      </section>

      <p class="cpdo-benchmark-note">
        Historical contract amounts are planning references, not cost standards. Differences in scope, site conditions,
        and procurement context require professional review by the technical office.
      </p>
      <p v-if="error" class="cpdo-action-error" role="alert">{{ error }}</p>
    </div>

    <footer class="cpdo-modal__footer">
      <button class="cpdo-button cpdo-button--secondary" type="button" :disabled="loading" @click="emit('edit')">
        Edit
      </button>
      <button
        class="cpdo-button cpdo-button--primary"
        type="button"
        :disabled="loading || alreadySubmitted"
        @click="emit('proceed')"
      >
        {{
          loading
            ? 'Submitting…'
            : alreadySubmitted
              ? 'Technical review already submitted'
              : 'Proceed'
        }}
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
  font-size: 14px;
}

.cpdo-eyebrow {
  margin: 0 0 6px;
  color: #1d4ed8;
  font: 600 10px/1.4 "Source Code Pro", monospace;
  letter-spacing: .1em;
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
.cpdo-benchmark-body {
  display: grid;
  gap: 16px;
  padding: 24px 26px;
  overflow-y: auto;
  min-height: 0;
}

.cpdo-budget-card {
  padding: 17px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #f8fafc;
}

.cpdo-budget-card span,
.cpdo-budget-card small {
  display: block;
  color: #64748b;
  font-size: 12px;
}

.cpdo-budget-card strong {
  display: block;
  margin: 6px 0;
  color: #0f172a;
  font: 700 24px/1.3 "Libre Franklin", sans-serif;
  font-variant-numeric: tabular-nums;
}

.cpdo-budget-analysis {
  display: grid;
  gap: 12px;
  padding: 16px;
  border: 1px solid #bfdbfe;
  border-radius: 9px;
  background: #eff6ff;
}

.cpdo-budget-analysis__heading {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.cpdo-budget-analysis__heading > div {
  display: grid;
  gap: 4px;
}

.cpdo-budget-analysis__heading strong {
  color: #1e3a8a;
  font-size: 14px;
}

.cpdo-budget-analysis__heading span,
.cpdo-budget-analysis small {
  color: #64748b;
  font-size: 11px;
}

.cpdo-budget-analysis__heading button {
  min-height: 30px;
  padding: 5px 9px;
  border: 1px solid #93c5fd;
  border-radius: 5px;
  color: #1d4ed8;
  background: #fff;
  cursor: pointer;
  font-size: 11px;
  font-weight: 700;
}

.cpdo-budget-analysis__heading button:disabled {
  cursor: wait;
  opacity: .65;
}

.cpdo-budget-analysis__message,
.cpdo-budget-analysis__assessment {
  margin: 0;
  color: #334155;
  font-size: 13px;
  line-height: 1.55;
}

.cpdo-budget-analysis__assessment {
  display: grid;
  gap: 5px;
}

.cpdo-budget-analysis__assessment strong {
  color: #1e3a8a;
  text-transform: capitalize;
}

.cpdo-budget-reference-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 9px;
  margin: 0;
}

.cpdo-budget-reference-grid div {
  padding: 9px;
  border: 1px solid #dbeafe;
  border-radius: 6px;
  background: #fff;
}

.cpdo-budget-reference-grid dt {
  color: #64748b;
  font-size: 10px;
}

.cpdo-budget-reference-grid dd {
  margin: 4px 0 0;
  color: #0f172a;
  font-size: 12px;
  font-weight: 700;
}

.cpdo-budget-caveats {
  margin: 0;
  padding-left: 18px;
  color: #475569;
  font-size: 11px;
  line-height: 1.5;
}

.cpdo-benchmark-note {
  margin: 5px 0 0;
  color: #475569;
  font-size: 13px;
  line-height: 1.55;
}

.cpdo-benchmark-note {
  padding: 12px 14px;
  border-radius: 7px;
  background: #f8fafc;
}

.cpdo-action-error {
  margin: 0;
  color: #b91c1c;
  font-size: 13px;
}

.cpdo-modal__footer {
  display: flex;
  justify-content: flex-end;
  gap: 9px;
  padding: 15px 26px;
  border-top: 1px solid #e2e8f0;
  background: #f8fafc;
}

.cpdo-button {
  min-height: 38px;
  padding: 8px 14px;
  border: 1px solid transparent;
  border-radius: 6px;
  cursor: pointer;
  font-size: 13px;
  font-weight: 700;
}

.cpdo-button:disabled {
  cursor: not-allowed;
  opacity: .62;
}

.cpdo-button--secondary {
  border-color: #e2e8f0;
  color: #334155;
  background: #fff;
}

.cpdo-button--primary {
  color: #fff;
  background: #2563eb;
}

.cpdo-button--primary:hover:not(:disabled) {
  background: #1d4ed8;
}

@media (max-width: 640px) {
  .cpdo-modal__header,
  .cpdo-benchmark-body,
  .cpdo-modal__footer {
    padding-right: 18px;
    padding-left: 18px;
  }
}
</style>
