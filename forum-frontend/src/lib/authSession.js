import { reactive } from 'vue'

function readUser() {
  try {
    return JSON.parse(localStorage.getItem('forum_user') || 'null')
  } catch {
    return null
  }
}

const session = reactive({
  token: localStorage.getItem('forum_token') || '',
  user: readUser(),
})

export function useAuthSession() {
  return session
}

export function saveAuthSession(result) {
  session.token = result.token
  session.user = result.data
  localStorage.setItem('forum_token', result.token)
  localStorage.setItem('forum_user', JSON.stringify(result.data))
}

export function clearAuthSession() {
  session.token = ''
  session.user = null
  localStorage.removeItem('forum_token')
  localStorage.removeItem('forum_user')
}
