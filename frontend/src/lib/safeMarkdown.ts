/**
 * A deliberately tiny markdown subset for GIAS Assistant answers (Module 11).
 * It returns a token tree, never HTML: the component renders text with interpolation (escaped by
 * Vue), so nothing the model writes can become markup. Supported: paragraphs, line breaks,
 * **bold**, "- " / "* " bullet lists, "1. " numbered lists, "#" headings (shown as bold lines),
 * and [text](/path) links to INTERNAL paths only. Any other link keeps just its text.
 */

export interface InlineToken {
  text: string
  bold?: boolean
  /** Internal path starting with "/" (never "//"); opened with the router. */
  to?: string
}

export type Block =
  { kind: 'p'; lines: InlineToken[][] } | { kind: 'ul' | 'ol'; items: InlineToken[][] }

const INLINE = /\*\*(.+?)\*\*|\[([^\]\n]+)\]\(([^)\s]+)\)/g

/** Only same-site paths such as /student/deployment (no protocol, no "//host"). */
export function isInternalPath(href: string): boolean {
  return /^\/(?!\/)[A-Za-z0-9/_\-?=&.#%]*$/.test(href) && !href.includes('\\')
}

export function parseInline(text: string): InlineToken[] {
  const tokens: InlineToken[] = []
  let last = 0
  for (const match of text.matchAll(INLINE)) {
    const index = match.index ?? 0
    if (index > last) tokens.push({ text: text.slice(last, index) })
    if (match[1] !== undefined) {
      tokens.push({ text: match[1], bold: true })
    } else {
      const label = match[2] ?? ''
      const href = match[3] ?? ''
      tokens.push(isInternalPath(href) ? { text: label, to: href } : { text: label })
    }
    last = index + match[0].length
  }
  if (last < text.length) tokens.push({ text: text.slice(last) })
  return tokens
}

export function parseMarkdown(source: string): Block[] {
  const blocks: Block[] = []
  let paragraph: InlineToken[][] | null = null
  let list: { kind: 'ul' | 'ol'; items: InlineToken[][] } | null = null

  const flush = (): void => {
    if (paragraph) blocks.push({ kind: 'p', lines: paragraph })
    if (list) blocks.push(list)
    paragraph = null
    list = null
  }

  for (const raw of source.replace(/\r\n?/g, '\n').split('\n')) {
    const line = raw.trimEnd()
    const bullet = /^\s*[-*•]\s+(.*)$/.exec(line)
    const numbered = /^\s*\d+[.)]\s+(.*)$/.exec(line)
    const heading = /^\s*#{1,6}\s+(.*)$/.exec(line)

    if (line.trim() === '') {
      flush()
    } else if (bullet || numbered) {
      const kind = bullet ? 'ul' : 'ol'
      if (paragraph || (list && list.kind !== kind)) flush()
      list ??= { kind, items: [] }
      list.items.push(parseInline((bullet ?? numbered)![1] ?? ''))
    } else if (heading) {
      flush()
      blocks.push({ kind: 'p', lines: [[{ text: heading[1] ?? '', bold: true }]] })
    } else {
      if (list) flush()
      paragraph ??= []
      paragraph.push(parseInline(line.trim()))
    }
  }
  flush()

  return blocks
}
