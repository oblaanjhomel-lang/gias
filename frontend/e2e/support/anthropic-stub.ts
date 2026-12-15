import { createServer, type IncomingMessage } from 'node:http'

/**
 * A stand-in for the Claude Messages API, so the assistant test never calls the real API.
 * Playwright starts it on 127.0.0.1:8002, and backend/.env.e2e points ANTHROPIC_BASE_URL here.
 * The backend, the role's tools and the database all run for real; only the model's replies
 * are scripted, from the latest user message:
 *
 * - mentions "hours": asks for the get_my_deployment tool, then answers from its result.
 * - mentions "fail": the API returns 500.
 * - anything else: "Answer N: …", where N counts the user's text turns the backend sent (so
 *   the reply shows the conversation history arrived), plus a little markdown.
 *
 * Every successful reply reports 100 input and 20 output tokens.
 */

const PORT = 8002
const KEY = 'e2e-stub'

interface Block {
  type: string
  text?: string
  id?: string
  name?: string
  input?: unknown
  tool_use_id?: string
  content?: string
}

interface Message {
  role: 'user' | 'assistant'
  content: string | Block[]
}

const USAGE = {
  input_tokens: 100,
  output_tokens: 20,
  cache_creation_input_tokens: 0,
  cache_read_input_tokens: 0,
}

const message = (content: Block[], stopReason: string) => ({
  id: 'msg_e2e',
  type: 'message',
  role: 'assistant',
  model: 'e2e-stub',
  content,
  stop_reason: stopReason,
  usage: USAGE,
})

const text = (value: string) => message([{ type: 'text', text: value }], 'end_turn')

const hours = (value: number) => (Number.isInteger(value) ? String(value) : value.toFixed(1))

/** The reply to a request, or an HTTP status for a failure. */
function reply(messages: Message[]): object | number {
  const last = messages.at(-1)
  if (!last) return 400

  // A tool result: answer from it.
  if (Array.isArray(last.content)) {
    const result = last.content.find((b) => b.type === 'tool_result')
    const deployment = JSON.parse(result?.content ?? '{}') as {
      hours?: { signed: number; required: number; still_needed: number }
    }
    if (!deployment.hours) return text('I couldn’t find your deployment.')
    const h = deployment.hours
    return text(
      `You have signed **${hours(h.signed)}** of ${h.required} hours; ` +
        `${hours(h.still_needed)} still needed. Open [your deployment](/student/deployment).`,
    )
  }

  const question = last.content
  if (/fail/i.test(question)) return 500
  if (/hours/i.test(question)) {
    return message(
      [{ type: 'tool_use', id: 'toolu_e2e', name: 'get_my_deployment', input: {} }],
      'tool_use',
    )
  }

  const turns = messages.filter((m) => m.role === 'user' && typeof m.content === 'string').length
  return text(
    `Answer ${turns}: you asked “${question}”.\n\n` +
      '- **Bold point**\n' +
      '- See [your deployment](/student/deployment) or [an outside site](https://example.com).',
  )
}

async function body(request: IncomingMessage): Promise<string> {
  let data = ''
  for await (const chunk of request) data += chunk
  return data
}

createServer(async (request, response) => {
  const send = (status: number, payload: object) => {
    response.writeHead(status, { 'content-type': 'application/json' })
    response.end(JSON.stringify(payload))
  }

  if (request.method === 'GET' && request.url === '/health') return send(200, { ok: true })
  if (request.method !== 'POST' || request.url !== '/v1/messages') {
    return send(404, { error: 'not found' })
  }
  if (request.headers['x-api-key'] !== KEY) {
    return send(401, { error: { type: 'authentication_error' } })
  }

  const payload = JSON.parse(await body(request)) as { messages: Message[] }
  const result = reply(payload.messages)
  if (typeof result === 'number') send(result, { error: { type: 'api_error' } })
  else send(200, result)
}).listen(PORT, '127.0.0.1')
