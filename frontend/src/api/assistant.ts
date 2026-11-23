import http from '@/lib/http'
import type { AssistantConversation, AssistantReply, AssistantUsage } from '@/types/assistant'

/** Send one message; omit conversationId to start a new chat. */
export async function sendMessage(
  message: string,
  conversationId: number | null,
): Promise<AssistantReply> {
  const { data } = await http.post<AssistantReply>('/api/assistant/messages', {
    message,
    conversation_id: conversationId ?? undefined,
  })
  return data
}

/** The signed-in user's latest 20 conversations. */
export async function listConversations(): Promise<AssistantConversation[]> {
  const { data } = await http.get<{ data: AssistantConversation[] }>('/api/assistant/conversations')
  return data.data
}

export async function getConversation(id: number): Promise<AssistantConversation> {
  const { data } = await http.get<{ data: AssistantConversation }>(
    `/api/assistant/conversations/${id}`,
  )
  return data.data
}

export async function deleteConversation(id: number): Promise<void> {
  await http.delete(`/api/assistant/conversations/${id}`)
}

/** Admin: messages, tokens and denied tool calls per role per day (no message content). */
export async function usage(from?: string, to?: string): Promise<AssistantUsage> {
  const { data } = await http.get<{ data: AssistantUsage }>('/api/admin/assistant/usage', {
    params: { from, to },
  })
  return data.data
}
