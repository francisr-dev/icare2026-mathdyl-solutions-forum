<script setup>
import PortalModal from './PortalModal.vue'

defineProps({
  open: { type: Boolean, default: false },
  proposal: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  statusLabel: { type: String, default: '' },
  statusClass: { type: String, default: '' },
  formatCurrency: { type: Function, required: true },
  formatDate: { type: Function, required: true },
  formatNumber: { type: Function, required: true },
  budgetBenchmark: { type: Object, default: null },
  budgetBenchmarkLoading: { type: Boolean, default: false },
  budgetBenchmarkError: { type: String, default: '' },
  consultationOpen: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'discuss', 'write', 'retry-benchmark', 'retry'])

function assessmentLabel(assessment) {
  return {
    below_reference: 'Below historical reference',
    within_reference: 'Within historical reference',
    above_reference: 'Above historical reference',
    not_comparable: 'Not comparable',
  }[assessment] || 'AI assessment'
}

function varianceLabel(value) {
  const variance = Number(value)
  return `${variance > 0 ? '+' : ''}${variance.toFixed(1)}% from median`
}
</script>

<template>
  <PortalModal :open="open" labelledby="project-details-title" size="wide" @close="emit('close')">
    <header class="portal-modal__header">
      <div>
        <p class="portal-eyebrow">PROJECT DETAILS</p>
        <h2 id="project-details-title">Proposal overview</h2>
      </div>
      <button class="portal-icon-button" type="button" aria-label="Close project details" @click="emit('close')">×</button>
    </header>

    <div v-if="loading" class="portal-modal__state" role="status">Loading project details…</div>
    <div v-else-if="error" class="portal-modal__state portal-error" role="alert">
      <strong>Project details unavailable</strong>
      <span>{{ error }}</span>
      <button class="portal-button portal-button--outline" type="button" @click="emit('retry')">Try again</button>
    </div>
    <template v-else-if="proposal">
      <div class="project-details__hero">
        <span class="portal-status" :class="statusClass">{{ statusLabel }}</span>
        <span>{{ proposal.project_type || 'Infrastructure project' }}</span>
        <h3>{{ proposal.title }}</h3>
        <p>
          <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 18s6-5.3 6-9a6 6 0 1 0-12 0c0 3.7 6 9 6 9Z" /><circle cx="10" cy="9" r="2" /></svg>
          {{ proposal.location || proposal.region || 'Location not provided' }}
        </p>
      </div>

      <div class="portal-modal__body project-details__body">
        <section>
          <p class="portal-eyebrow">PROJECT SCOPE</p>
          <h3>About this project</h3>
          <p>{{ proposal.justification || 'No project justification has been published.' }}</p>
          <p v-if="proposal.objectives">{{ proposal.objectives }}</p>
        </section>

        <div class="project-details__metrics">
          <article>
            <span>Published</span>
            <strong>{{ formatDate(proposal.published_at) }}</strong>
          </article>
        </div>

        <div v-if="proposal.corridor_length_m || proposal.latitude != null || proposal.longitude != null" class="project-details__corridor">
          <strong>
            Geotagged location<span v-if="proposal.corridor_length_m"> · {{ formatNumber(proposal.corridor_length_m) }} m corridor</span>
          </strong>
          <span>
            <template v-if="proposal.corridor_start_latitude != null && proposal.corridor_start_longitude != null">
              Start {{ proposal.corridor_start_latitude }}, {{ proposal.corridor_start_longitude }}
              <template v-if="proposal.corridor_end_latitude != null && proposal.corridor_end_longitude != null">
                · End {{ proposal.corridor_end_latitude }}, {{ proposal.corridor_end_longitude }}
              </template>
            </template>
            <template v-else>{{ proposal.latitude }}, {{ proposal.longitude }}</template>
          </span>
        </div>

        <section class="project-details__cost-comparison" aria-labelledby="project-budget-title">
          <h3 id="project-budget-title">Proposed cost and DPWH baseline</h3>
          <div class="project-details__budget-grid">
            <article class="project-details__budget-card project-details__budget-card--proposed">
              <span>Proposed Cost (Allocated Fund)</span>
              <strong>{{ formatCurrency(proposal.estimated_cost_php) }}</strong>
              <span v-if="proposal.unit_cost_php != null">
                {{ formatCurrency(proposal.unit_cost_php) }} / meter
              </span>
            </article>

            <article class="project-details__budget-card project-details__budget-card--baseline">
              <span>DPWH Cabuyao baseline · CSV</span>
              <div v-if="budgetBenchmarkLoading" class="project-details__benchmark-state" role="status">
                Loading comparable contract data…
              </div>
              <div v-else-if="budgetBenchmarkError" class="project-details__benchmark-state portal-error" role="alert">
                <span>{{ budgetBenchmarkError }}</span>
                <button class="portal-button portal-button--outline" type="button" @click="emit('retry-benchmark')">Retry</button>
              </div>
              <template v-else-if="budgetBenchmark?.status === 'available'">
                <strong>
                  {{ formatCurrency(budgetBenchmark.approved_budget_range_php?.[0]) }}
                  – {{ formatCurrency(budgetBenchmark.approved_budget_range_php?.[1]) }}
                </strong>
                <span>
                  Approved budget range · {{ formatNumber(budgetBenchmark.source_record_count) }} same-type contracts
                </span>
                <small>
                  Median approved budget: {{ formatCurrency(budgetBenchmark.median_approved_budget_php) }}
                  <template v-if="budgetBenchmark.variance_from_median_pct != null">
                    · {{ varianceLabel(budgetBenchmark.variance_from_median_pct) }}
                  </template>
                </small>
                <small v-if="budgetBenchmark.contract_cost_range_php">
                  Observed contract costs:
                  {{ formatCurrency(budgetBenchmark.contract_cost_range_php[0]) }}
                  – {{ formatCurrency(budgetBenchmark.contract_cost_range_php[1]) }}
                </small>
                <small v-if="budgetBenchmark.year_range">
                  Source years: {{ budgetBenchmark.year_range[0] }}–{{ budgetBenchmark.year_range[1] }}
                </small>
                <small v-if="budgetBenchmark.unit_cost_comparison_available === false">
                  The CSV has no comparable project lengths, so a DPWH cost-per-meter baseline is unavailable.
                </small>
                <div v-if="budgetBenchmark.ai_summary" class="project-details__ai-summary">
                  <span
                    class="project-details__assessment"
                    :class="`project-details__assessment--${budgetBenchmark.ai_summary.assessment}`"
                  >
                    {{ assessmentLabel(budgetBenchmark.ai_summary.assessment) }}
                  </span>
                  <p>{{ budgetBenchmark.ai_summary.remarks }}</p>
                  <ul v-if="budgetBenchmark.ai_summary.caveats?.length">
                    <li v-for="caveat in budgetBenchmark.ai_summary.caveats" :key="caveat">{{ caveat }}</li>
                  </ul>
                </div>
                <small v-else-if="budgetBenchmark.ai_summary_status === 'unavailable'">
                  {{ budgetBenchmark.ai_error || 'The AI interpretation is unavailable; the CSV comparison above remains available.' }}
                </small>
                <small v-else-if="budgetBenchmark.ai_summary_status === 'outdated'">
                  The proposal changed after the AI interpretation was generated. The CSV comparison above reflects current data.
                </small>
                <small v-else-if="budgetBenchmark.ai_summary_status === 'generating'">
                  The AI interpretation is being prepared. Reopen this proposal shortly to view it.
                </small>
                <small v-else>
                  AI interpretation is not yet available. The comparison above uses DPWH CSV statistics only.
                </small>
              </template>
              <div v-else class="project-details__benchmark-state">
                <strong>Not enough comparable contracts</strong>
                <span>
                  {{ formatNumber(budgetBenchmark?.source_record_count ?? 0) }} of
                  {{ formatNumber(budgetBenchmark?.minimum_comparable_count ?? 3) }}
                  required same-type Cabuyao contracts are available.
                </span>
              </div>
            </article>
          </div>
        </section>

        <p v-if="proposal.is_for_revision" class="project-details__notice">
          This proposal has been returned for revision. Its details may be updated by the planning office.
        </p>
      </div>

      <footer class="portal-modal__footer project-details__footer">
        <button class="portal-button portal-button--outline" type="button" @click="emit('close')">Close</button>
        <button class="portal-button portal-button--outline" type="button" @click="emit('discuss')">
          View recommendations
        </button>
        <button
          class="portal-button portal-button--primary"
          type="button"
          :disabled="!consultationOpen"
          :title="consultationOpen ? 'Write a recommendation' : 'This consultation is closed'"
          @click="emit('write')"
        >
          Write a recommendation <span aria-hidden="true">→</span>
        </button>
      </footer>
    </template>
  </PortalModal>
</template>
