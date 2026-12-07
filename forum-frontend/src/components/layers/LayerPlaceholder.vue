<script setup>
import { ref } from 'vue'
import { apiRequest } from '../../lib/api'
import { clearAuthSession, useAuthSession } from '../../lib/authSession'

defineProps({
  layerName: { type: String, required: true },
  title: { type: String, required: true },
  description: { type: String, required: true },
  availableWorkflows: { type: Array, default: () => [] },
})

const emit = defineEmits(['public-portal'])
const session = useAuthSession()
const logoutError = ref('')
const signingOut = ref(false)

async function logout() {
  signingOut.value = true
  logoutError.value = ''
  try {
    await apiRequest('/auth/logout', { method: 'POST', token: session.token })
  } catch (error) {
    if (error.status !== 401) {
      logoutError.value = 'Your local session was cleared, but the API could not revoke the token.'
    }
  } finally {
    clearAuthSession()
    signingOut.value = false
  }
}
</script>

<template>
  <div class="layer-shell">
    <header class="layer-header">
      <a class="layer-brand" href="#" @click.prevent="emit('public-portal')">
        <span class="layer-brand__mark" aria-hidden="true">F</span>
        <span><strong>FORUM</strong><small>City of Cabuyao</small></span>
      </a>
      <nav class="layer-nav" aria-label="Layer navigation">
        <span class="layer-nav__active">{{ layerName }}</span>
        <button type="button" @click="emit('public-portal')">Public portal</button>
      </nav>
      <div class="layer-user">
        <span>{{ session.user?.name }} <small>{{ session.user?.role }}</small></span>
        <button type="button" :disabled="signingOut" @click="logout">
          {{ signingOut ? 'Signing out...' : 'Sign out' }}
        </button>
      </div>
    </header>

    <main class="layer-main">
      <p class="layer-eyebrow">{{ layerName }} workspace</p>
      <h1>{{ title }}</h1>
      <p class="layer-description">{{ description }}</p>
      <p v-if="logoutError" class="layer-error" role="alert">{{ logoutError }}</p>

      <section class="layer-notice" aria-labelledby="layer-notice-title">
        <span class="layer-notice__icon" aria-hidden="true">i</span>
        <div>
          <h2 id="layer-notice-title">Layer-specific frontend is not included yet</h2>
          <p>
            This role-based entry point is ready. The current implementation includes the citizen portal;
            this workspace does not yet load or change proposal data.
          </p>
        </div>
      </section>

      <section v-if="availableWorkflows.length" class="layer-scope">
        <h2>Planned workflow areas</h2>
        <ul>
          <li v-for="workflow in availableWorkflows" :key="workflow">{{ workflow }}</li>
        </ul>
      </section>

      <button class="layer-public-link" type="button" @click="emit('public-portal')">
        Go to public proposals <span aria-hidden="true">→</span>
      </button>
    </main>
  </div>
</template>

<style scoped>
.layer-shell {
  min-height: 100vh;
  color: #233d4b;
  background: #f5f8f9;
}

.layer-header {
  min-height: 76px;
  padding: 14px max(24px, calc((100% - 1180px) / 2));
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
  border-bottom: 1px solid #e4eaed;
  background: #fff;
}

.layer-brand {
  display: flex;
  align-items: center;
  gap: 9px;
  color: #165f78;
  text-decoration: none;
}

.layer-brand__mark {
  width: 35px;
  height: 35px;
  display: grid;
  place-items: center;
  border: 1px solid #d5e4e9;
  border-radius: 50%;
  font-family: Georgia, serif;
  font-size: 19px;
  font-weight: 700;
}

.layer-brand strong,
.layer-brand small,
.layer-user small {
  display: block;
}

.layer-brand strong {
  font-size: 12px;
  letter-spacing: .14em;
}

.layer-brand small {
  color: #829096;
  font-size: 8px;
}

.layer-nav,
.layer-user {
  display: flex;
  align-items: center;
  gap: 17px;
}

.layer-nav__active {
  color: #315d6c;
  font-size: 11px;
  font-weight: 750;
}

.layer-nav button,
.layer-user button {
  padding: 8px 11px;
  border: 1px solid #dce5e8;
  border-radius: 5px;
  color: #536d78;
  background: white;
  font-size: 10px;
  cursor: pointer;
}

.layer-nav button:hover,
.layer-user button:hover:not(:disabled) {
  border-color: #9ebbc3;
  background: #f4f9fa;
}

.layer-user > span {
  color: #526a75;
  font-size: 10px;
  text-align: right;
}

.layer-user small {
  margin-top: 2px;
  color: #8a979c;
  font-size: 8px;
}

.layer-main {
  width: min(100% - 48px, 920px);
  margin: 0 auto;
  padding: 86px 0;
}

.layer-eyebrow {
  margin: 0 0 8px;
  color: #54808b;
  font-size: 10px;
  font-weight: 750;
  letter-spacing: .12em;
  text-transform: uppercase;
}

.layer-main h1 {
  margin: 0;
  color: #1d4051;
  font-family: Georgia, "Times New Roman", serif;
  font-size: clamp(32px, 5vw, 48px);
  font-weight: 500;
}

.layer-description {
  max-width: 650px;
  margin: 13px 0 32px;
  color: #6f8088;
  font-size: 13px;
  line-height: 1.8;
}

.layer-notice {
  padding: 21px;
  display: flex;
  align-items: flex-start;
  gap: 14px;
  border: 1px solid #dfe9eb;
  border-radius: 7px;
  background: #fff;
  box-shadow: 0 5px 16px rgba(30, 54, 65, .025);
}

.layer-notice__icon {
  width: 26px;
  height: 26px;
  flex: 0 0 auto;
  display: grid;
  place-items: center;
  border-radius: 50%;
  color: #31758a;
  background: #eaf3f6;
  font-family: Georgia, serif;
  font-style: italic;
  font-weight: 700;
}

.layer-notice h2,
.layer-scope h2 {
  margin: 0;
  color: #345564;
  font-size: 14px;
}

.layer-notice p {
  margin: 5px 0 0;
  color: #7d8b91;
  font-size: 11px;
  line-height: 1.65;
}

.layer-scope {
  margin-top: 24px;
  padding: 20px 21px;
  border: 1px solid #e1e9eb;
  border-radius: 7px;
  background: #fff;
}

.layer-scope ul {
  margin: 12px 0 0;
  padding-left: 18px;
  color: #71838a;
  font-size: 11px;
  line-height: 2;
}

.layer-public-link {
  margin-top: 23px;
  padding: 10px 0;
  border: 0;
  color: #165f78;
  background: transparent;
  font-size: 11px;
  font-weight: 750;
  cursor: pointer;
}

.layer-public-link:hover {
  text-decoration: underline;
}

.layer-public-link span {
  margin-left: 5px;
}

.layer-error {
  color: #a14646;
  font-size: 11px;
}

@media (max-width: 650px) {
  .layer-header {
    padding: 12px 16px;
    flex-wrap: wrap;
    gap: 10px;
  }

  .layer-nav {
    order: 3;
    width: 100%;
    justify-content: space-between;
  }

  .layer-user {
    gap: 8px;
  }

  .layer-user > span {
    display: none;
  }

  .layer-main {
    width: calc(100% - 36px);
    padding: 55px 0;
  }
}
</style>
