<script setup>
import { computed, onMounted, ref, useId } from 'vue'
import { apiRequest, queryString } from '../../lib/api'

const props = defineProps({
  token: { type: String, required: true },
  endpointPrefix: { type: String, required: true },
  region: { type: String, default: 'Region IV-A' },
})

const componentId = useId()
const summary = ref(null)
const metrics = ref([])
const loading = ref(false)
const error = ref('')
const selectedCategory = ref('all')

const categories = [
  { key: 'budget_roads_php', label: 'Roads', color: '#2563eb' },
  { key: 'budget_buildings_php', label: 'Buildings', color: '#0f766e' },
  { key: 'budget_flood_php', label: 'Flood Control', color: '#7c3aed' },
  { key: 'budget_bridges_php', label: 'Bridges', color: '#d97706' },
  { key: 'budget_water_php', label: 'Water', color: '#0891b2' },
]

const annualBudgets = computed(() => [2022, 2023, 2024, 2025, 2026].map((year) => {
  const yearRows = metrics.value.filter((row) => Number(row.fiscal_year) === year)
  const values = Object.fromEntries(categories.map(({ key }) => [
    key,
    yearRows.reduce((total, row) => total + Number(row[key] || 0), 0),
  ]))

  return {
    year,
    values,
    total: Object.values(values).reduce((total, value) => total + value, 0),
  }
}))

const chartMaximum = computed(() => Math.max(
  1,
  ...annualBudgets.value.map((row) =>
    selectedCategory.value === 'all' ? row.total : row.values[selectedCategory.value],
  ),
))

const chartTitleId = `budget-chart-title-${componentId}`

async function loadStatistics() {
  loading.value = true
  error.value = ''

  try {
    const [summaryResult, metricsResult] = await Promise.all([
      apiRequest(`${props.endpointPrefix}/summary${queryString({
        region: props.region,
        start_year: 2016,
        end_year: 2026,
      })}`, { token: props.token }),
      apiRequest(`${props.endpointPrefix}/region-year${queryString({
        region: props.region,
        start_year: 2022,
        end_year: 2026,
      })}`, { token: props.token }),
    ])
    summary.value = summaryResult.data
    metrics.value = metricsResult.data || []
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    loading.value = false
  }
}

function categoryValue(row) {
  return selectedCategory.value === 'all' ? row.total : row.values[selectedCategory.value]
}

function barHeight(row) {
  return `${Math.max(3, (categoryValue(row) / chartMaximum.value) * 100)}%`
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

function compactCurrency(value) {
  return new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP',
    notation: 'compact',
    maximumFractionDigits: 1,
  }).format(value || 0)
}

onMounted(loadStatistics)
</script>

<template>
  <section class="budget-statistics" aria-labelledby="budget-statistics-title">
    <header class="budget-statistics__heading">
      <div>
        <p class="budget-statistics__eyebrow">DPWH DATASET ANALYTICS</p>
        <h1 id="budget-statistics-title">Budget Statistics</h1>
        <p>Historical regional spending trends from imported DPWH records.</p>
      </div>
      <span>{{ region }} · FY 2016–2026</span>
    </header>

    <div v-if="error" class="budget-statistics__alert" role="alert">
      Budget statistics could not be loaded: {{ error }}
      <button type="button" @click="loadStatistics">Retry</button>
    </div>
    <p v-else-if="loading" class="budget-statistics__state" role="status">Loading DPWH aggregates…</p>
    <template v-else-if="summary">
      <div class="budget-statistics__cards">
        <article>
          <span>Total Historical Budget</span>
          <strong>{{ formatCurrency(summary.total_budget_php) }}</strong>
          <small>{{ region }}, FY 2016–2026</small>
        </article>
        <article>
          <span>Projects Recorded</span>
          <strong>{{ new Intl.NumberFormat('en-PH').format(summary.contract_count || 0) }}</strong>
          <small>Aggregated contract records</small>
        </article>
        <article>
          <span>Completed Projects</span>
          <strong>{{ new Intl.NumberFormat('en-PH').format(summary.completed_count || 0) }}</strong>
          <small>{{ summary.completion_rate_pct == null ? 'Rate unavailable' : `${summary.completion_rate_pct}% completion rate` }}</small>
        </article>
        <article>
          <span>Mean Progress</span>
          <strong>{{ summary.mean_progress_pct == null ? '—' : `${summary.mean_progress_pct}%` }}</strong>
          <small>Contract-weighted dataset value</small>
        </article>
        <article class="budget-statistics__card--unavailable">
          <span>Cost vs. DPWH Standard</span>
          <strong>Unavailable</strong>
          <small>No project-level unit-cost standard is present in the dataset.</small>
        </article>
      </div>

      <section class="budget-statistics__chart-card" :aria-labelledby="chartTitleId">
        <header>
          <div>
            <h2 :id="chartTitleId">Annual Budget Trend by Category</h2>
            <p>Regional allocation totals by fiscal year (2022–2026).</p>
          </div>
          <label>
            <span class="budget-statistics__sr-only">Budget category</span>
            <select v-model="selectedCategory">
              <option value="all">All Categories</option>
              <option v-for="category in categories" :key="category.key" :value="category.key">
                {{ category.label }}
              </option>
            </select>
          </label>
        </header>

        <p v-if="metrics.length === 0" class="budget-statistics__state">
          No DPWH region/year records are available for this period.
        </p>
        <div v-else class="budget-statistics__chart">
          <div class="budget-statistics__axis" aria-hidden="true">
            <span>{{ compactCurrency(chartMaximum) }}</span>
            <span>{{ compactCurrency(chartMaximum / 2) }}</span>
            <span>₱0</span>
          </div>
          <div class="budget-statistics__plot">
            <div v-for="row in annualBudgets" :key="row.year" class="budget-statistics__year">
              <div class="budget-statistics__bar-wrap">
                <div class="budget-statistics__bar" :style="{ height: barHeight(row) }">
                  <template v-if="selectedCategory === 'all'">
                    <span
                      v-for="category in categories"
                      :key="category.key"
                      :style="{
                        height: `${row.total ? (row.values[category.key] / row.total) * 100 : 0}%`,
                        backgroundColor: category.color,
                      }"
                    />
                  </template>
                  <span
                    v-else
                    class="budget-statistics__bar-single"
                    :style="{ backgroundColor: categories.find((item) => item.key === selectedCategory)?.color }"
                  />
                </div>
              </div>
              <strong>{{ row.year }}</strong>
              <small>{{ compactCurrency(categoryValue(row)) }}</small>
            </div>
          </div>
        </div>

        <div v-if="selectedCategory === 'all' && metrics.length" class="budget-statistics__legend">
          <span v-for="category in categories" :key="category.key">
            <i :style="{ backgroundColor: category.color }" />{{ category.label }}
          </span>
        </div>
        <p class="budget-statistics__note">
          Regional/yearly aggregates are not municipal project-level cost benchmarks. FY2026 may include pre-award records with zero budget; amount-paid values are not used.
        </p>
      </section>
    </template>
  </section>
</template>

<style scoped>
.budget-statistics {
  display: grid;
  gap: 20px;
}

.budget-statistics__heading {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 18px;
}

.budget-statistics__eyebrow {
  margin: 0 0 6px;
  color: #1d4ed8;
  font: 600 10px/1.4 "Source Code Pro", monospace;
  letter-spacing: .1em;
}

.budget-statistics__heading h1 {
  margin: 0;
  color: #0f172a;
  font: 700 clamp(23px, 3vw, 28px)/1.25 "Libre Franklin", sans-serif;
}

.budget-statistics__heading p:not(.budget-statistics__eyebrow) {
  margin: 7px 0 0;
  color: #64748b;
  font-size: 13px;
}

.budget-statistics__heading > span {
  color: #64748b;
  font-size: 11px;
}

.budget-statistics__cards {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 12px;
}

.budget-statistics__cards article {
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

.budget-statistics__cards article span {
  color: #64748b;
  font-size: 11px;
  font-weight: 600;
}

.budget-statistics__cards article strong {
  color: #0f172a;
  font: 700 18px "Libre Franklin", sans-serif;
  font-variant-numeric: tabular-nums;
}

.budget-statistics__cards article small {
  color: #64748b;
  font-size: 9px;
  line-height: 1.4;
}

.budget-statistics__cards .budget-statistics__card--unavailable strong {
  color: #64748b;
  font-size: 16px;
}

.budget-statistics__chart-card {
  padding: 18px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #fff;
}

.budget-statistics__chart-card header {
  display: flex;
  justify-content: space-between;
  gap: 12px;
}

.budget-statistics__chart-card h2 {
  margin: 0;
  color: #0f172a;
  font: 600 15px "Libre Franklin", sans-serif;
}

.budget-statistics__chart-card header p {
  margin: 5px 0 0;
  color: #64748b;
  font-size: 11px;
}

.budget-statistics__chart-card select {
  min-height: 36px;
  padding: 6px 9px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #334155;
  background: #fff;
  font: 500 11px "Source Sans 3", sans-serif;
}

.budget-statistics__chart {
  height: 270px;
  display: grid;
  grid-template-columns: 58px 1fr;
  gap: 10px;
  margin-top: 20px;
}

.budget-statistics__axis {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding-bottom: 30px;
  color: #94a3b8;
  font: 9px "Source Code Pro", monospace;
  text-align: right;
}

.budget-statistics__plot {
  display: flex;
  align-items: stretch;
  justify-content: space-around;
  gap: 10px;
  border-bottom: 1px solid #cbd5e1;
  background: repeating-linear-gradient(to bottom, transparent 0, transparent 32%, #f1f5f9 32.5%, transparent 33%);
}

.budget-statistics__year {
  min-width: 40px;
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-end;
  gap: 5px;
}

.budget-statistics__bar-wrap {
  width: min(42px, 68%);
  height: calc(100% - 42px);
  display: flex;
  align-items: flex-end;
}

.budget-statistics__bar {
  width: 100%;
  display: flex;
  flex-direction: column-reverse;
  overflow: hidden;
  border-radius: 4px 4px 0 0;
  background: #dbeafe;
  transition: height 180ms ease-out;
}

.budget-statistics__bar span {
  width: 100%;
  display: block;
}

.budget-statistics__bar span.budget-statistics__bar-single {
  height: 100%;
}

.budget-statistics__year strong {
  color: #475569;
  font: 600 10px "Source Code Pro", monospace;
}

.budget-statistics__year small {
  color: #64748b;
  font-size: 9px;
}

.budget-statistics__legend {
  display: flex;
  flex-wrap: wrap;
  gap: 10px 15px;
  margin: 15px 0 0 68px;
}

.budget-statistics__legend span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: #475569;
  font-size: 9px;
}

.budget-statistics__legend i {
  width: 9px;
  height: 9px;
  border-radius: 2px;
}

.budget-statistics__note {
  margin: 13px 0 0;
  padding-top: 10px;
  border-top: 1px solid #f1f5f9;
  color: #64748b;
  font-size: 9px;
  line-height: 1.5;
}

.budget-statistics__alert,
.budget-statistics__state {
  padding: 12px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  color: #64748b;
  background: #fff;
  font-size: 12px;
}

.budget-statistics__alert {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  border-color: #fecaca;
  color: #991b1b;
  background: #fef2f2;
}

.budget-statistics__alert button {
  padding: 5px 9px;
  border: 0;
  border-radius: 4px;
  color: inherit;
  background: rgb(255 255 255 / 65%);
  cursor: pointer;
  font-size: 10px;
}

.budget-statistics__sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  clip-path: inset(50%);
}

@media (max-width: 1050px) {
  .budget-statistics__cards {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 680px) {
  .budget-statistics__heading,
  .budget-statistics__chart-card header {
    align-items: flex-start;
    flex-direction: column;
  }

  .budget-statistics__cards {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .budget-statistics__chart-card {
    padding: 14px;
  }

  .budget-statistics__chart {
    grid-template-columns: 44px 1fr;
  }

  .budget-statistics__legend {
    margin-left: 0;
  }
}

@media (max-width: 420px) {
  .budget-statistics__cards {
    grid-template-columns: 1fr;
  }
}
</style>
