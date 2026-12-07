<script setup>
import { reactive, watch } from 'vue'

const props = defineProps({
  review: { type: Object, default: null },
  decisionReason: { type: String, default: '' },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['cancel', 'confirm'])
const form = reactive({
  ordinance_number: '',
  implementation_budget_php: '',
  implementation_start_date: '',
  implementation_end_date: '',
})

watch(() => props.review, (review) => {
  Object.assign(form, {
    ordinance_number: review?.enactment_details?.ordinance_number || '',
    implementation_budget_php: review?.enactment_details?.implementation_budget_php ?? '',
    implementation_start_date: review?.enactment_details?.implementation_start_date || '',
    implementation_end_date: review?.enactment_details?.implementation_end_date || '',
  })
}, { immediate: true })

function submit() {
  emit('confirm', { ...form })
}
</script>

<template>
  <div class="legislative-enactment-backdrop" @click.self="emit('cancel')">
    <section
      class="legislative-enactment-modal"
      role="dialog"
      aria-modal="true"
      aria-labelledby="legislative-enactment-title"
    >
      <header>
        <div>
          <p>COUNCIL DECISION · ENACTMENT</p>
          <h2 id="legislative-enactment-title">Enact Ordinance</h2>
          <span>{{ review?.proposal?.title || 'Selected proposal' }}</span>
        </div>
        <button type="button" aria-label="Cancel enactment" @click="emit('cancel')">×</button>
      </header>

      <form @submit.prevent="submit">
        <p class="legislative-enactment-modal__intro">
          Enter the ordinance and implementation details to finalize this council decision.
        </p>
        <div class="legislative-enactment-modal__compliance">
          <span>LGU Fund Ceiling <strong>PASS</strong></span>
          <span>CLUP <strong>PASS</strong></span>
        </div>
        <label>
          Ordinance number
          <input v-model.trim="form.ordinance_number" maxlength="64" required autocomplete="off" />
        </label>
        <label>
          Implementation budget (PHP)
          <input v-model="form.implementation_budget_php" type="number" min="0" step="0.01" required />
        </label>
        <div class="legislative-enactment-modal__dates">
          <label>
            Implementation start
            <input v-model="form.implementation_start_date" type="date" required />
          </label>
          <label>
            Implementation end
            <input
              v-model="form.implementation_end_date"
              type="date"
              :min="form.implementation_start_date || undefined"
              required
            />
          </label>
        </div>
        <div class="legislative-enactment-modal__comment">
          <strong>Comments</strong>
          <p>{{ decisionReason }}</p>
        </div>
        <p v-if="error" class="legislative-enactment-modal__error" role="alert">{{ error }}</p>
        <footer>
          <button type="button" class="is-secondary" :disabled="busy" @click="emit('cancel')">Cancel</button>
          <button type="submit" class="is-primary" :disabled="busy">
            {{ busy ? 'Enacting…' : 'Confirm Enactment' }}
          </button>
        </footer>
      </form>
    </section>
  </div>
</template>

<style scoped>
.legislative-enactment-backdrop {
  position: fixed;
  z-index: 120;
  inset: 0;
  padding: 18px;
  display: grid;
  place-items: center;
  background: rgb(15 23 42 / 65%);
}

.legislative-enactment-modal {
  width: min(100%, 520px);
  max-height: 92vh;
  overflow: auto;
  border: 1px solid #dbe3ee;
  border-radius: 10px;
  color: #172033;
  background: #fff;
  box-shadow: 0 24px 70px rgb(15 23 42 / 28%);
}

.legislative-enactment-modal > header {
  padding: 18px 20px;
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  border-bottom: 1px solid #e2e8f0;
}

.legislative-enactment-modal > header p {
  margin: 0 0 5px;
  color: #1d4ed8;
  font: 600 9px "Source Code Pro", monospace;
  letter-spacing: .08em;
}

.legislative-enactment-modal > header h2 {
  margin: 0;
  color: #0f172a;
  font: 700 18px "Libre Franklin", sans-serif;
}

.legislative-enactment-modal > header span {
  display: block;
  margin-top: 5px;
  color: #64748b;
  font-size: 11px;
}

.legislative-enactment-modal > header button {
  width: 30px;
  height: 30px;
  border: 0;
  border-radius: 5px;
  color: #64748b;
  background: #f1f5f9;
  cursor: pointer;
  font-size: 21px;
}

.legislative-enactment-modal form {
  padding: 18px 20px 20px;
  display: grid;
  gap: 12px;
}

.legislative-enactment-modal__intro {
  margin: 0;
  color: #64748b;
  font-size: 11px;
  line-height: 1.5;
}

.legislative-enactment-modal__compliance {
  padding: 10px;
  display: flex;
  justify-content: space-between;
  gap: 10px;
  border: 1px solid #a7f3d0;
  border-radius: 6px;
  color: #065f46;
  background: #ecfdf5;
  font-size: 10px;
}

.legislative-enactment-modal__compliance strong {
  margin-left: 6px;
  font: 650 9px "Source Code Pro", monospace;
}

.legislative-enactment-modal label {
  display: grid;
  gap: 5px;
  color: #475569;
  font-size: 10px;
  font-weight: 650;
}

.legislative-enactment-modal input {
  width: 100%;
  min-height: 36px;
  padding: 7px 9px;
  border: 1px solid #cbd5e1;
  border-radius: 5px;
  color: #172033;
  background: #fff;
  font: 400 12px "Source Sans 3", sans-serif;
}

.legislative-enactment-modal input:focus {
  border-color: #2563eb;
  outline: 3px solid rgb(37 99 235 / 13%);
}

.legislative-enactment-modal__dates {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.legislative-enactment-modal__comment {
  padding: 10px;
  border: 1px solid #e2e8f0;
  border-radius: 6px;
  background: #f8fafc;
}

.legislative-enactment-modal__comment strong {
  color: #475569;
  font-size: 10px;
}

.legislative-enactment-modal__comment p {
  margin: 5px 0 0;
  color: #334155;
  font-size: 11px;
  line-height: 1.5;
}

.legislative-enactment-modal__error {
  margin: 0;
  color: #b91c1c;
  font-size: 11px;
}

.legislative-enactment-modal footer {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 2px;
}

.legislative-enactment-modal footer button {
  min-height: 36px;
  padding: 7px 11px;
  border: 1px solid transparent;
  border-radius: 5px;
  cursor: pointer;
  font: 650 10px "Source Sans 3", sans-serif;
}

.legislative-enactment-modal footer button:disabled {
  cursor: wait;
  opacity: .6;
}

.legislative-enactment-modal footer .is-secondary {
  border-color: #cbd5e1;
  color: #334155;
  background: #fff;
}

.legislative-enactment-modal footer .is-primary {
  color: #fff;
  background: #2563eb;
}

@media (max-width: 520px) {
  .legislative-enactment-backdrop {
    padding: 0;
  }

  .legislative-enactment-modal {
    max-height: 100vh;
    min-height: 100vh;
    border-radius: 0;
  }

  .legislative-enactment-modal__dates {
    grid-template-columns: 1fr;
  }
}
</style>
