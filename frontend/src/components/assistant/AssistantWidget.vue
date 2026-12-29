<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'
import AssistantMarkdown from '@/components/assistant/AssistantMarkdown.vue'
import { useAssistantStore } from '@/stores/assistant'
import { useAuthStore } from '@/stores/auth'
import { ASSISTANT_MAX_CHARS } from '@/types/assistant'
import type { Role } from '@/types/auth'

/**
 * GIAS Assistant (Module 11): a floating button that opens a small chat panel. Read-only help
 * about the signed-in user's own role and records. Answers are rendered by a safe minimal
 * markdown renderer (no HTML; internal links only, opened with the router).
 */
const store = useAssistantStore()
const auth = useAuthStore()
const uid = useId()

const launcher = ref<HTMLButtonElement | null>(null)
const panel = ref<HTMLElement | null>(null)
const input = ref<HTMLTextAreaElement | null>(null)
const log = ref<HTMLElement | null>(null)
const view = ref<'chat' | 'history'>('chat')
const draft = ref('')

const SUGGESTIONS: Record<Role, string[]> = {
  student: [
    'How many hours do I still need?',
    'Which of my weekly reports were returned?',
    'How do I write a weekly report?',
  ],
  coordinator: [
    'Who hasn’t taken the skills assessment?',
    'Which interns are overdue on weekly reports?',
    'How do I reopen a closed deployment?',
  ],
  partner: [
    'Which reports are waiting for my signature?',
    'How many open intern slots do we have?',
    'How do I evaluate an intern?',
  ],
  admin: [
    'Which programs have no active coordinator?',
    'Which partners are waiting for approval?',
    'How do I add an OJT Coordinator?',
  ],
  dean: [
    'Which of our programs have no active coordinator?',
    'Which partners are waiting for approval?',
    'How do I add an OJT Coordinator?',
  ],
}
const suggestions = computed(() => (auth.role ? SUGGESTIONS[auth.role] : []))
const nearLimit = computed(() => draft.value.length >= ASSISTANT_MAX_CHARS - 200)
const tooLong = computed(() => draft.value.length > ASSISTANT_MAX_CHARS)

async function openPanel(): Promise<void> {
  store.open = true
  view.value = 'chat'
  await nextTick()
  input.value?.focus()
}

async function closePanel(): Promise<void> {
  store.open = false
  await nextTick()
  launcher.value?.focus()
}

function onPanelKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    event.preventDefault()
    void closePanel()
  }
}

async function send(text = draft.value): Promise<void> {
  if (!text.trim() || tooLong.value || store.sending) return
  const sentFromDraft = text === draft.value
  const ok = store.send(text)
  if (sentFromDraft) draft.value = ''
  await scrollToEnd()
  if (!(await ok) && sentFromDraft && !draft.value) draft.value = text
  await scrollToEnd()
  input.value?.focus()
}

function onInputKeydown(event: KeyboardEvent): void {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault()
    void send()
  }
}

async function scrollToEnd(): Promise<void> {
  await nextTick()
  log.value?.scrollTo({ top: log.value.scrollHeight })
}

function newChat(): void {
  store.newChat()
  view.value = 'chat'
  void nextTick(() => input.value?.focus())
}

async function showHistory(): Promise<void> {
  view.value = 'history'
  await store.loadHistory()
}

async function openConversation(id: number): Promise<void> {
  await store.openConversation(id)
  view.value = 'chat'
  await scrollToEnd()
  input.value?.focus()
}

/** A question with no answer after it (the assistant was unavailable), unless it is being answered. */
function isUnanswered(index: number): boolean {
  const message = store.messages[index]
  if (message?.role !== 'user') return false
  const next = store.messages[index + 1]
  if (next) return next.role !== 'assistant'
  return !store.sending
}

function formatWhen(iso: string | null): string {
  if (!iso) return ''
  return new Date(iso).toLocaleString('en-PH', {
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  })
}

// Sign-out clears the chat.
watch(
  () => auth.user,
  (user) => {
    if (!user) store.clear()
  },
)
onBeforeUnmount(() => {
  store.open = false
})

const iconButton =
  'rounded-md px-2 py-1 text-xs font-medium whitespace-nowrap text-white/90 max-sm:py-2 hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-white'
</script>

<template>
  <div class="fixed right-5 bottom-5 z-40 flex flex-col items-end gap-3 print:hidden">
    <section
      v-if="store.open"
      ref="panel"
      role="dialog"
      aria-label="GIAS Assistant"
      class="flex h-[min(560px,calc(100dvh-6.5rem))] w-[min(380px,calc(100vw-2.5rem))] flex-col overflow-hidden rounded-xl border border-ink/10 bg-white shadow-2xl"
      @keydown="onPanelKeydown"
    >
      <header class="flex items-center justify-between gap-2 bg-brand px-4 py-3 text-white">
        <h2 class="font-serif text-[17px] font-semibold whitespace-nowrap max-sm:text-[15px]">
          GIAS Assistant
        </h2>
        <div class="flex items-center gap-1">
          <button type="button" :class="iconButton" @click="newChat">New chat</button>
          <button
            type="button"
            :class="iconButton"
            :aria-pressed="view === 'history'"
            @click="view === 'history' ? (view = 'chat') : showHistory()"
          >
            History
          </button>
          <button
            type="button"
            aria-label="Close GIAS Assistant"
            class="grid size-8 place-items-center rounded-md text-xl leading-none text-white/90 hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-white"
            @click="closePanel"
          >
            <span aria-hidden="true">×</span>
          </button>
        </div>
      </header>

      <p class="border-b border-ink/10 bg-canvas px-4 py-2 text-[11.5px] leading-snug text-ink/70">
        Answers come from your GIAS records and can be wrong. The assistant can’t change anything.
      </p>

      <!-- History -->
      <div v-if="view === 'history'" class="min-h-0 flex-1 overflow-y-auto px-3 py-3">
        <p v-if="store.loadingHistory" class="px-1 text-sm text-ink/70">Loading…</p>
        <p v-else-if="!store.history.length" class="px-1 text-sm text-ink/70">
          No conversations yet.
        </p>
        <ul v-else class="space-y-1">
          <li
            v-for="conversation in store.history"
            :key="conversation.id"
            class="flex items-center gap-2 rounded-md hover:bg-canvas"
          >
            <button
              type="button"
              class="min-w-0 flex-1 px-2 py-2 text-left focus-visible:outline-2 focus-visible:outline-brand"
              @click="openConversation(conversation.id)"
            >
              <span class="block truncate text-sm font-medium text-ink">{{
                conversation.title || 'Untitled chat'
              }}</span>
              <span class="block text-xs text-ink/60">{{
                formatWhen(conversation.updated_at)
              }}</span>
            </button>
            <button
              type="button"
              :aria-label="`Delete chat: ${conversation.title || 'Untitled chat'}`"
              class="mr-1 rounded px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-red-700"
              @click="store.deleteConversation(conversation.id)"
            >
              Delete
            </button>
          </li>
        </ul>
      </div>

      <!-- Chat -->
      <template v-else>
        <div
          ref="log"
          role="log"
          aria-live="polite"
          :aria-busy="store.sending"
          class="min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-3"
        >
          <div v-if="!store.messages.length" class="space-y-2">
            <p class="text-sm text-ink/75">
              Hi {{ auth.user?.name?.split(' ')[0] }}! Ask about your GIAS pages or your records.
            </p>
            <ul class="flex flex-col items-start gap-2" aria-label="Suggested questions">
              <li v-for="question in suggestions" :key="question">
                <button
                  type="button"
                  :disabled="store.sending"
                  class="rounded-full border border-brand/40 bg-brand/5 px-3 py-1.5 text-left text-[13px] text-brand hover:bg-brand/10 focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-60"
                  @click="send(question)"
                >
                  {{ question }}
                </button>
              </li>
            </ul>
          </div>

          <div
            v-for="(message, index) in store.messages"
            :key="message.id"
            class="flex flex-col"
            :class="message.role === 'user' ? 'items-end' : 'items-start'"
          >
            <div
              class="max-w-[85%] rounded-2xl px-3 py-2 text-sm"
              :class="
                message.role === 'user'
                  ? 'rounded-br-sm bg-brand text-white whitespace-pre-wrap'
                  : 'rounded-bl-sm bg-canvas text-ink'
              "
            >
              <span class="sr-only">{{ message.role === 'user' ? 'You:' : 'Assistant:' }}</span>
              <template v-if="message.role === 'user'">{{ message.content }}</template>
              <AssistantMarkdown v-else :source="message.content" />
            </div>
            <p v-if="isUnanswered(index)" class="mt-1 text-xs text-ink/60">Not answered</p>
          </div>

          <div v-if="store.sending" class="flex justify-start" aria-label="The assistant is typing">
            <div
              class="flex gap-1 rounded-2xl rounded-bl-sm bg-canvas px-3 py-3"
              aria-hidden="true"
            >
              <span class="size-1.5 animate-bounce rounded-full bg-ink/50" />
              <span
                class="size-1.5 animate-bounce rounded-full bg-ink/50 [animation-delay:150ms]"
              />
              <span
                class="size-1.5 animate-bounce rounded-full bg-ink/50 [animation-delay:300ms]"
              />
            </div>
            <span class="sr-only">The assistant is typing…</span>
          </div>
        </div>

        <div role="alert" class="px-4">
          <p
            v-if="store.error"
            class="mb-2 rounded-md border border-red-700/30 bg-red-50 px-3 py-2 text-[13px] text-red-800"
          >
            {{ store.error }}
          </p>
        </div>

        <form class="border-t border-ink/10 px-3 py-3" @submit.prevent="send()">
          <label :for="`${uid}-input`" class="sr-only">Message GIAS Assistant</label>
          <div class="flex items-end gap-2">
            <textarea
              :id="`${uid}-input`"
              ref="input"
              v-model="draft"
              rows="2"
              :disabled="store.sending"
              :aria-invalid="tooLong ? 'true' : undefined"
              :aria-describedby="nearLimit ? `${uid}-count` : undefined"
              placeholder="Ask a question…"
              class="block max-h-28 min-h-11 flex-1 resize-none rounded-md border border-ink/25 px-3 py-2 text-sm text-ink focus-visible:border-brand focus-visible:outline-2 focus-visible:outline-brand disabled:bg-canvas"
              @keydown="onInputKeydown"
            />
            <button
              type="submit"
              :disabled="store.sending || !draft.trim() || tooLong"
              class="h-11 rounded-md bg-brand px-4 text-sm font-medium text-white hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-50"
            >
              Send
            </button>
          </div>
          <p
            v-if="nearLimit"
            :id="`${uid}-count`"
            class="mt-1 text-right font-mono text-xs"
            :class="tooLong ? 'text-red-700' : 'text-ink/60'"
          >
            {{ draft.length }}/{{ ASSISTANT_MAX_CHARS }}<span v-if="tooLong"> · too long</span>
          </p>
        </form>
      </template>
    </section>

    <button
      ref="launcher"
      type="button"
      :aria-label="store.open ? 'Close GIAS Assistant' : 'Open GIAS Assistant'"
      :aria-expanded="store.open"
      class="grid size-[52px] place-items-center rounded-full bg-brand text-white shadow-lg hover:bg-brand-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
      @click="store.open ? closePanel() : openPanel()"
    >
      <svg
        aria-hidden="true"
        viewBox="0 0 24 24"
        class="size-6"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.4A8 8 0 1 1 21 12Z" />
        <path d="M8.5 10.5h7M8.5 13.5h4.5" />
      </svg>
    </button>
  </div>
</template>
