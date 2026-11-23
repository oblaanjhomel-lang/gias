// Mirrors backend AssistantReplyResource, AssistantConversationResource,
// AssistantMessageResource and AssistantUsageResource (Module 11).

export interface AssistantMessage {
  id: number
  role: 'user' | 'assistant'
  content: string
  created_at: string | null
}

export interface AssistantConversation {
  id: number
  title: string | null
  updated_at: string | null
  messages_count?: number
  messages?: AssistantMessage[]
}

export interface AssistantReply {
  conversation_id: number
  message: { id: number; content: string; created_at: string | null }
}

export interface AssistantUsageNumbers {
  messages: number
  input_tokens: number
  output_tokens: number
  cache_creation_tokens: number
  cache_read_tokens: number
  denied_tool_calls: number
}

export interface AssistantUsage {
  from: string
  to: string
  days: (AssistantUsageNumbers & { date: string; role: string })[]
  by_role: (AssistantUsageNumbers & { role: string })[]
}

/** Must match config gias.assistant.max_input_chars. */
export const ASSISTANT_MAX_CHARS = 1000
