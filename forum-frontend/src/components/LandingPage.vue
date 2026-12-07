<script setup>
import { onMounted, ref } from 'vue'
import { apiRequest } from '../lib/api'
import { clearAuthSession, useAuthSession } from '../lib/authSession'

const emit = defineEmits(['explore-proposals', 'auth'])
const session = useAuthSession()
const proposalTotal = ref(null)
const loadError = ref('')

function exploreProposals() {
  if (session.user?.role === 'citizen') {
    emit('explore-proposals')
    return
  }
  emit('auth', 'login')
}

onMounted(async () => {
  try {
    const result = await apiRequest('/proposals?per_page=1')
    proposalTotal.value = result.total
  } catch (error) {
    loadError.value = error.message
  }
})

async function logout() {
  try {
    await apiRequest('/auth/logout', { method: 'POST', token: session.token })
  } catch (error) {
    if (error.status !== 401) {
      loadError.value = 'Signed out here, but the server could not revoke the session.'
    }
  } finally {
    clearAuthSession()
  }
}
</script>

<template>
  <div id="top" class="site-shell landing-page">
    <header class="site-header">
      <a class="brand" href="#top" aria-label="FORUM home">
        <span class="brand-mark" aria-hidden="true">
          <svg viewBox="0 0 36 36" fill="none">
            <path d="M5 26.5 18 5l13 21.5H5Z" fill="currentColor" opacity=".16" />
            <path d="M10 26.5V18h16v8.5M7 30h22M15 18v8.5m6-8.5v8.5M13 13h10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </span>
        <span class="brand-copy"><strong>FORUM</strong><small>City of Cabuyao</small></span>
      </a>

      <nav class="main-nav" aria-label="Main navigation">
        <button class="main-nav__link" type="button" @click="exploreProposals">Explore proposals</button>
        <a class="main-nav__link" href="#how-it-works">How it works</a>
        <a class="main-nav__link" href="#about">About the platform</a>
      </nav>

      <div class="header-actions">
        <template v-if="session.user">
          <span class="signed-in-name" :title="session.user.email">Hi, {{ session.user.name }}</span>
          <button class="button button--quiet button--small" type="button" @click="logout">Sign out</button>
        </template>
        <template v-else>
          <button class="button button--quiet button--small" type="button" @click="emit('auth', 'login')">Sign in</button>
          <button class="button button--primary button--small" type="button" @click="emit('auth', 'register')">Create account</button>
        </template>
      </div>
    </header>

    <main>
      <section class="hero">
        <div class="hero__content">
          <p class="eyebrow"><span class="eyebrow-dot"></span> Your voice in local development</p>
          <h1>Better projects.<br /><span>Built together.</span></h1>
          <p class="hero__intro">
            Explore proposed city projects, understand the details, and help shape the places we all call home.
          </p>
          <button class="button button--light" type="button" @click="exploreProposals">
            Explore proposals
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10h12m-5-5 5 5-5 5" /></svg>
          </button>
          <div class="hero__trust">
            <span class="trust-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24"><path d="M12 3 4.5 6v5.3c0 4.4 3.2 8.4 7.5 9.7 4.3-1.3 7.5-5.3 7.5-9.7V6L12 3Z" /><path d="m9 12 2 2 4-4" /></svg>
            </span>
            <span>Transparent planning, open to everyone</span>
          </div>
        </div>
        <div class="hero__art" aria-hidden="true">
          <div class="hero-sun"></div>
          <div class="hero-ring hero-ring--one"></div>
          <div class="hero-ring hero-ring--two"></div>
          <div class="hero-building hero-building--back"><i></i><i></i><i></i></div>
          <div class="hero-building hero-building--front"><i></i><i></i><i></i><i></i></div>
          <div class="hero-road"></div>
          <div class="hero-art-label"><span></span> CABUYAO, LAGUNA</div>
        </div>
      </section>

      <section class="landing-impact" aria-label="Proposal overview">
        <div class="impact-item">
          <span class="impact-icon impact-icon--blue" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M4 19V5m0 14h16M8 16v-5m4 5V7m4 9v-8m4 8v-4" /></svg>
          </span>
          <span>
            <strong v-if="proposalTotal !== null">{{ proposalTotal }}</strong>
            <strong v-else-if="loadError">—</strong>
            <strong v-else>…</strong>
            <small :title="loadError || undefined">{{ loadError ? 'Proposal count unavailable' : 'Published proposals' }}</small>
          </span>
        </div>
        <span class="impact-divider"></span>
        <div class="impact-message">
          <span aria-hidden="true">“</span>
          <p>Every great city project starts with a conversation.</p>
        </div>
      </section>

      <section id="how-it-works" class="participation-section">
        <div class="participation-intro">
          <p class="eyebrow eyebrow--light">Your part matters</p>
          <h2>Good planning listens.</h2>
          <p>Every proposal goes through a public consultation. Your feedback helps decision-makers see the needs behind the numbers.</p>
          <button type="button" class="participation-link" @click="exploreProposals">
            Find a proposal to review <span aria-hidden="true">→</span>
          </button>
        </div>
        <div class="participation-steps">
          <article class="step-card">
            <span class="step-number">01</span>
            <span class="step-icon" aria-hidden="true"><svg viewBox="0 0 28 28"><circle cx="12" cy="12" r="7" /><path d="m17 17 6 6M9 12h6m-3-3v6" /></svg></span>
            <h3>Explore</h3>
            <p>Read the project scope, budget, location, and timeline.</p>
          </article>
          <article class="step-card">
            <span class="step-number">02</span>
            <span class="step-icon" aria-hidden="true"><svg viewBox="0 0 28 28"><path d="M23 13.5a9 9 0 0 1-13.2 7.9L5 23l1.2-4.8A9 9 0 1 1 23 13.5Z" /><path d="M10 13.5h8m-4-4v8" /></svg></span>
            <h3>Share</h3>
            <p>Leave a recommendation or support a useful idea.</p>
          </article>
          <article class="step-card">
            <span class="step-number">03</span>
            <span class="step-icon" aria-hidden="true"><svg viewBox="0 0 28 28"><path d="M14 3 5 6.5v6.3c0 5.2 3.9 9.8 9 11.2 5.1-1.4 9-6 9-11.2V6.5L14 3Z" /><path d="m10 14 2.5 2.5L18 11" /></svg></span>
            <h3>Follow through</h3>
            <p>See how community input contributes to the public record.</p>
          </article>
        </div>
      </section>
    </main>

    <footer id="about" class="site-footer">
      <a class="brand brand--footer" href="#top">
        <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 36 36" fill="none"><path d="M5 26.5 18 5l13 21.5H5Z" fill="currentColor" opacity=".16" /><path d="M10 26.5V18h16v8.5M7 30h22M15 18v8.5m6-8.5v8.5M13 13h10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg></span>
        <span class="brand-copy"><strong>FORUM</strong><small>City of Cabuyao</small></span>
      </a>
      <p>A public space for better local planning.</p>
      <span class="footer-note">Public proposals are visible without an account. A verified citizen account is required to participate.</span>
    </footer>
  </div>
</template>
