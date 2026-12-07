<script setup>
import PortalModal from './PortalModal.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  proposal: { type: Object, default: null },
  comments: { type: Array, default: () => [] },
  total: { type: Number, default: 0 },
  page: { type: Number, default: 1 },
  lastPage: { type: Number, default: 1 },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  sort: { type: String, default: 'top' },
  actionErrors: { type: Object, default: () => ({}) },
  canParticipate: { type: Boolean, default: false },
  userIsStaff: { type: Boolean, default: false },
  statusLabel: { type: String, default: '' },
  statusClass: { type: String, default: '' },
  consultationOpen: { type: Boolean, default: false },
  formatDate: { type: Function, required: true },
})

const emit = defineEmits(['close', 'sort-change', 'support', 'delete', 'write', 'page', 'retry', 'login', 'logout'])

function supportDisabled(comment) {
  return !props.consultationOpen || comment.has_voted === true || (props.userIsStaff && !props.canParticipate)
}
</script>

<template>
  <PortalModal :open="open" labelledby="feedback-thread-title" size="wide" @close="emit('close')">
    <header class="portal-modal__header">
      <div>
        <p class="portal-eyebrow">COMMUNITY DISCUSSION</p>
        <h2 id="feedback-thread-title">Public feedback</h2>
        <p class="portal-modal__subtitle">{{ proposal?.title }}</p>
      </div>
      <button class="portal-icon-button" type="button" aria-label="Close discussion" @click="emit('close')">×</button>
    </header>

    <div v-if="proposal" class="feedback-thread__summary">
      <div>
        <span class="portal-status" :class="statusClass">{{ statusLabel }}</span>
        <strong>{{ total }} {{ total === 1 ? 'recommendation' : 'recommendations' }}</strong>
      </div>
      <div class="feedback-thread__controls">
        <label>
          <span class="sr-only">Sort recommendations</span>
          <select :value="sort" @change="emit('sort-change', $event.target.value)">
            <option value="top">Most supported</option>
            <option value="newest">Newest first</option>
            <option value="oldest">Oldest first</option>
          </select>
        </label>
        <button
          class="portal-button portal-button--primary"
          type="button"
          :disabled="!consultationOpen"
          :title="consultationOpen ? 'Write a recommendation' : 'This consultation is closed'"
          @click="emit('write')"
        >
          + Write a recommendation
        </button>
      </div>
    </div>

    <div class="portal-modal__body feedback-thread__body">
      <div v-if="loading" class="portal-modal__state" role="status">Loading recommendations…</div>
      <div v-else-if="error" class="portal-modal__state portal-error" role="alert">
        <span>{{ error }}</span>
        <button class="portal-button portal-button--outline" type="button" @click="emit('retry')">Try again</button>
      </div>
      <div v-else-if="comments.length === 0" class="feedback-thread__empty">
        <span class="feedback-thread__empty-icon" aria-hidden="true">↗</span>
        <strong>No public recommendations yet</strong>
        <p>Share a constructive suggestion to start the conversation. Submissions appear after moderation.</p>
        <button class="portal-button portal-button--outline" type="button" :disabled="!consultationOpen" @click="emit('write')">Write a recommendation</button>
      </div>
      <div v-else class="feedback-thread__list">
        <article v-for="comment in comments" :key="comment.id" class="feedback-item">
          <span class="feedback-item__avatar" aria-hidden="true">{{ (comment.author_name || 'C').trim().charAt(0).toUpperCase() }}</span>
          <div class="feedback-item__main">
            <div class="feedback-item__byline">
              <strong>{{ comment.author_name || 'Citizen' }}</strong>
              <span v-if="comment.is_mine" class="feedback-item__you">YOU</span>
              <time>{{ formatDate(comment.created_at, { month: 'short', day: 'numeric', year: 'numeric' }) }}</time>
            </div>
            <p>{{ comment.description }}</p>
            <p v-if="actionErrors[comment.id]" class="portal-error-text" role="alert">{{ actionErrors[comment.id] }}</p>
            <div class="feedback-item__actions">
              <button
                type="button"
                class="feedback-support"
                :class="{ 'is-supported': comment.has_voted }"
                :disabled="supportDisabled(comment)"
                :aria-pressed="comment.has_voted === true"
                @click="emit('support', comment)"
              >
                <span aria-hidden="true">▲</span>
                {{ comment.has_voted ? 'Supported' : 'Support' }}
                <strong>{{ comment.votes_count ?? 0 }}</strong>
              </button>
              <button
                v-if="comment.is_mine && consultationOpen"
                type="button"
                class="feedback-delete"
                @click="emit('delete', comment)"
              >Delete</button>
            </div>
          </div>
        </article>
      </div>

      <nav v-if="lastPage > 1" class="portal-pagination" aria-label="Recommendation pages">
        <button type="button" :disabled="page <= 1" @click="emit('page', page - 1)">Previous</button>
        <span>Page {{ page }} of {{ lastPage }}</span>
        <button type="button" :disabled="page >= lastPage" @click="emit('page', page + 1)">Next</button>
      </nav>

      <div v-if="!consultationOpen" class="feedback-thread__closed">
        <strong>This consultation is not accepting new recommendations.</strong>
        <span>Feedback was accepted from {{ formatDate(proposal?.feedback_start) }} to {{ formatDate(proposal?.feedback_deadline) }}.</span>
      </div>
    </div>

    <footer class="portal-modal__footer feedback-thread__footer">
      <span>Recommendations are moderated before publication. Email addresses are never shown publicly.</span>
      <button class="portal-button portal-button--outline" type="button" @click="emit('close')">Close</button>
    </footer>
  </PortalModal>
</template>
