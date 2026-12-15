import axios from 'axios'
import { defineStore } from 'pinia'
import * as assistantApi from '@/api/assistant'
import { errorMessage } from '@/lib/apiErrors'
import type { AssistantConversation, AssistantMessage } from '@/types/assistant'

/** A message shown in the panel; `pending` while the assistant is answering. */
export interface ChatMessage extends AssistantMessage {
  pending?: boolean
}

let localId = -1

/** GIAS Assistant widget (Module 11): the open chat and the user's history. */
export const useAssistantStore = defineStore('assistant', {
  state: () => ({
    open: false,
    conversationId: null as number | null,
    messages: [] as ChatMessage[],
    sending: false,
    error: null as string | null,
    history: [] as AssistantConversation[],
    loadingHistory: false,
  }),

  actions: {
    newChat(): void {
      this.conversationId = null
      this.messages = []
      this.error = null
    },

    /** Returns true when the assistant answered. */
    async send(text: string): Promise<boolean> {
      const message = text.trim()
      if (!message || this.sending) return false

      this.error = null
      this.sending = true
      this.messages.push({ id: localId--, role: 'user', content: message, created_at: null })
      try {
        const reply = await assistantApi.sendMessage(message, this.conversationId)
        this.conversationId = reply.conversation_id
        this.messages.push({ role: 'assistant', ...reply.message })
        return true
      } catch (e) {
        // The server keeps an unanswered question in the chat (shown as "Not answered", as
        // when the chat is reopened) and says which chat, so a retry continues it. The widget
        // also puts the text back in the input to try again.
        this.error = friendlyError(e)
        const savedIn = axios.isAxiosError(e) ? e.response?.data?.conversation_id : undefined
        if (typeof savedIn === 'number') this.conversationId = savedIn
        else this.messages.pop() // not saved (e.g. too long, or the assistant is turned off)
        return false
      } finally {
        this.sending = false
      }
    },

    async loadHistory(): Promise<void> {
      this.loadingHistory = true
      try {
        this.history = await assistantApi.listConversations()
      } catch (e) {
        this.error = errorMessage(e)
      } finally {
        this.loadingHistory = false
      }
    },

    async openConversation(id: number): Promise<void> {
      this.error = null
      try {
        const conversation = await assistantApi.getConversation(id)
        this.conversationId = conversation.id
        this.messages = conversation.messages ?? []
      } catch (e) {
        this.error = errorMessage(e)
      }
    },

    async deleteConversation(id: number): Promise<void> {
      try {
        await assistantApi.deleteConversation(id)
        this.history = this.history.filter((c) => c.id !== id)
        if (this.conversationId === id) this.newChat()
      } catch (e) {
        this.error = errorMessage(e)
      }
    },

    /** Sign-out: forget everything. */
    clear(): void {
      this.$reset()
    },
  },
})

function friendlyError(e: unknown): string {
  if (axios.isAxiosError(e) && e.response) {
    if (e.response.status === 429) {
      const message = (e.response.data as { message?: string } | undefined)?.message
      return message?.includes('today')
        ? message
        : 'Too many messages. Wait a minute and try again.'
    }
    if (e.response.status === 503) {
      return 'The assistant is unavailable right now. Please try again later.'
    }
  }
  return errorMessage(e)
}
