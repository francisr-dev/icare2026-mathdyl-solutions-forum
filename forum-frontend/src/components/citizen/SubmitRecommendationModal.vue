<script setup>
import PortalModal from './PortalModal.vue'

defineProps({
  open: { type: Boolean, default: false },
  proposal: { type: Object, default: null },
  description: { type: String, default: '' },
  submitting: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['close', 'submit', 'update:description'])
</script>

<template>
  <PortalModal :open="open" labelledby="recommendation-title" size="narrow" @close="emit('close')">
    <header class="portal-modal__header">
      <div>
        <p class="portal-eyebrow">YOUR VOICE MATTERS</p>
        <h2 id="recommendation-title">Write a recommendation</h2>
        <p class="portal-modal__subtitle">{{ proposal?.title }}</p>
      </div>
      <button class="portal-icon-button" type="button" aria-label="Close recommendation form" @click="emit('close')">×</button>
    </header>

    <form class="recommendation-compose" @submit.prevent="emit('submit')">
      <div class="recommendation-compose__intro">
        <span class="recommendation-compose__icon" aria-hidden="true">✎</span>
        <p>Share a constructive, project-focused suggestion with the planning team and community.</p>
      </div>

      <label class="recommendation-compose__label" for="recommendation-description">Comments</label>
      <textarea
        id="recommendation-description"
        :value="description"
        rows="7"
        minlength="5"
        maxlength="5000"
        required
        placeholder="What would you like the planning team to consider?"
        @input="emit('update:description', $event.target.value)"
      ></textarea>
      <div class="recommendation-compose__count">{{ description.length }} / 5000 characters</div>

      <div class="recommendation-compose__notice">
        <strong>Before you submit</strong>
        <span>Keep your recommendation respectful and avoid including private information. Submissions are moderated before publication.</span>
      </div>
      <p class="recommendation-compose__identity">
        Your account display name is shown with a published recommendation. Email verification confirms email access, not city residency.
      </p>
      <p v-if="error" class="portal-error-text" role="alert">{{ error }}</p>

      <footer class="portal-modal__footer">
        <button class="portal-button portal-button--outline" type="button" :disabled="submitting" @click="emit('close')">Cancel</button>
        <button class="portal-button portal-button--primary" type="submit" :disabled="submitting || description.trim().length < 5">
          {{ submitting ? 'Submitting…' : 'Submit recommendation' }}
        </button>
      </footer>
    </form>
  </PortalModal>
</template>
