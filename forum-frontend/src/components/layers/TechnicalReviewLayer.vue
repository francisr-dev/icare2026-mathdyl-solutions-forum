<script setup>
import { computed, reactive, ref } from 'vue'
import { apiRequest } from '../../lib/api'
import { saveAuthSession, useAuthSession } from '../../lib/authSession'
import TechnicalReviewWorkbench from '../technical/TechnicalReviewWorkbench.vue'

const emit = defineEmits(['public-portal'])
const session = useAuthSession()
const loginForm = reactive({ email: '', password: '' })
const loginError = ref('')
const loginLoading = ref(false)
const hasReviewerAccess = computed(() => session.user?.role === 'reviewer')

async function submitLogin() {
  loginError.value = ''
  loginLoading.value = true

  try {
    const result = await apiRequest('/auth/login', {
      method: 'POST',
      body: loginForm,
    })

    if (result.data.role !== 'reviewer') {
      loginError.value = 'This account does not have access to the technical review workbench.'
      try {
        await apiRequest('/auth/logout', {
          method: 'POST',
          token: result.token,
        })
      } catch (revokeError) {
        if (revokeError.status !== 401) {
          loginError.value += ' The temporary sign-in could not be revoked; contact an administrator.'
        }
      }
      return
    }

    saveAuthSession(result)
  } catch (error) {
    loginError.value = error.message
  } finally {
    loginLoading.value = false
  }
}
</script>

<template>
  <TechnicalReviewWorkbench
    v-if="hasReviewerAccess"
    @public-portal="emit('public-portal')"
  />
  <main v-else class="reviewer-login">
    <header class="reviewer-login__header">
      <a class="reviewer-login__brand" href="/" @click.prevent="emit('public-portal')">
        <span class="reviewer-login__mark" aria-hidden="true">F</span>
        <span><strong>FORUM</strong><small>TECHNICAL REVIEW</small></span>
      </a>
      <span class="reviewer-login__location">Cabuyao City, Laguna</span>
    </header>

    <section class="reviewer-login__content" aria-labelledby="reviewer-login-title">
      <div class="reviewer-login__card">
        <p class="reviewer-login__eyebrow">STAFF ACCESS</p>
        <h1 id="reviewer-login-title">Technical reviewer sign in</h1>
        <p class="reviewer-login__intro">
          Sign in with an account provisioned for technical proposal review.
        </p>

        <form class="reviewer-login__form" @submit.prevent="submitLogin">
          <label>
            <span>Email address</span>
            <input
              v-model="loginForm.email"
              type="email"
              autocomplete="username"
              maxlength="255"
              required
            />
          </label>
          <label>
            <span>Password</span>
            <input
              v-model="loginForm.password"
              type="password"
              autocomplete="current-password"
              required
            />
          </label>
          <p v-if="loginError" class="reviewer-login__error" role="alert">{{ loginError }}</p>
          <button type="submit" :disabled="loginLoading">
            {{ loginLoading ? 'Signing in…' : 'Sign in' }}
          </button>
        </form>

        <p class="reviewer-login__notice">
          Reviewer accounts are created by an authorized administrator. Public registration is not available here.
        </p>
        <button class="reviewer-login__public-link" type="button" @click="emit('public-portal')">
          Return to FORUM home
        </button>
      </div>
    </section>
  </main>
</template>

<style scoped>
.reviewer-login {
  min-height: 100vh;
  color: #0f172a;
  background: #f8fafc;
}

.reviewer-login__header {
  min-height: 76px;
  padding: 14px clamp(20px, 5vw, 64px);
  display: flex;
  align-items: center;
  justify-content: space-between;
  color: #fff;
  background: #1e40af;
}

.reviewer-login__brand {
  display: inline-flex;
  align-items: center;
  gap: 11px;
  color: inherit;
  text-decoration: none;
}

.reviewer-login__mark {
  width: 38px;
  height: 38px;
  display: grid;
  place-items: center;
  border: 1px solid rgba(255, 255, 255, .45);
  border-radius: 8px;
  font-family: "Libre Franklin", sans-serif;
  font-size: 19px;
  font-weight: 700;
}

.reviewer-login__brand strong,
.reviewer-login__brand small {
  display: block;
}

.reviewer-login__brand strong {
  font-family: "Libre Franklin", sans-serif;
  font-size: 14px;
  letter-spacing: .14em;
}

.reviewer-login__brand small {
  margin-top: 3px;
  color: #dbeafe;
  font-family: "Source Code Pro", monospace;
  font-size: 9px;
  letter-spacing: .08em;
}

.reviewer-login__location {
  color: #dbeafe;
  font-size: 13px;
}

.reviewer-login__content {
  min-height: calc(100vh - 76px);
  padding: 36px 20px;
  display: grid;
  place-items: center;
}

.reviewer-login__card {
  width: min(100%, 430px);
  padding: 32px;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 12px 36px rgba(15, 23, 42, .08);
}

.reviewer-login__eyebrow {
  margin: 0 0 7px;
  color: #1d4ed8;
  font-family: "Source Code Pro", monospace;
  font-size: 10px;
  font-weight: 600;
  letter-spacing: .12em;
}

.reviewer-login__card h1 {
  margin: 0;
  font-family: "Libre Franklin", sans-serif;
  font-size: 25px;
  font-weight: 700;
}

.reviewer-login__intro {
  margin: 9px 0 24px;
  color: #64748b;
  font-size: 14px;
  line-height: 1.55;
}

.reviewer-login__form {
  display: grid;
  gap: 16px;
}

.reviewer-login__form label {
  display: grid;
  gap: 6px;
  color: #334155;
  font-size: 13px;
  font-weight: 600;
}

.reviewer-login__form input {
  width: 100%;
  min-height: 43px;
  padding: 9px 11px;
  border: 1px solid #cbd5e1;
  border-radius: 6px;
  color: #0f172a;
  background: #fff;
  font-size: 14px;
}

.reviewer-login__form input:focus {
  border-color: #2563eb;
  outline: 3px solid rgba(37, 99, 235, .15);
}

.reviewer-login__form button {
  min-height: 44px;
  border: 0;
  border-radius: 6px;
  color: #fff;
  background: #2563eb;
  cursor: pointer;
  font-size: 14px;
  font-weight: 700;
}

.reviewer-login__form button:hover:not(:disabled) {
  background: #1d4ed8;
}

.reviewer-login__form button:disabled {
  cursor: wait;
  opacity: .65;
}

.reviewer-login__error {
  margin: 0;
  color: #b91c1c;
  font-size: 12px;
}

.reviewer-login__notice {
  margin: 18px 0 0;
  padding: 11px 12px;
  border: 1px solid #e2e8f0;
  border-radius: 6px;
  color: #64748b;
  background: #f8fafc;
  font-size: 11px;
  line-height: 1.5;
}

.reviewer-login__public-link {
  width: 100%;
  margin-top: 16px;
  border: 0;
  color: #1d4ed8;
  background: transparent;
  cursor: pointer;
  font-size: 12px;
  font-weight: 650;
}

@media (max-width: 520px) {
  .reviewer-login__location {
    display: none;
  }

  .reviewer-login__card {
    padding: 25px 20px;
  }
}
</style>
