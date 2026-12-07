<script setup>
import { nextTick, onBeforeUnmount, watch } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  labelledby: { type: String, required: true },
  size: { type: String, default: 'wide' },
})

const emit = defineEmits(['close'])
let previousFocus = null

function focusFirstElement() {
  const dialog = document.querySelector(`[aria-labelledby="${props.labelledby}"]`)
  dialog?.querySelector('button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled])')?.focus()
}

function onKeydown(event) {
  if (event.key === 'Escape') {
    event.preventDefault()
    emit('close')
    return
  }
  if (event.key !== 'Tab') return

  const dialog = event.currentTarget
  const focusable = [...dialog.querySelectorAll(
    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
  )].filter((element) => element.offsetParent !== null)
  if (!focusable.length) return

  const first = focusable[0]
  const last = focusable[focusable.length - 1]
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}

watch(
  () => props.open,
  async (open) => {
    if (open) {
      previousFocus = document.activeElement
      await nextTick()
      focusFirstElement()
    } else {
      await nextTick()
      previousFocus?.focus?.()
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => previousFocus?.focus?.())
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="portal-modal-backdrop" @click.self="emit('close')">
      <section
        class="portal-modal"
        :class="`portal-modal--${size}`"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="labelledby"
        tabindex="-1"
        @keydown="onKeydown"
      >
        <slot />
      </section>
    </div>
  </Teleport>
</template>
