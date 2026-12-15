import { existsSync, readFileSync } from 'node:fs'
import { BACKEND_DIR } from './env'
import { escapeRegExp } from './fixtures'

/**
 * Emails are not sent in e2e: MAIL_MAILER=log writes them to backend/storage/logs/laravel.log
 * (LOG_STACK=single). The newest set-password link for an address is the one from this run;
 * older ones are from earlier runs, whose tokens the fresh database no longer has.
 */
export function latestSetPasswordLink(email: string): string | null {
  const log = `${BACKEND_DIR}storage/logs/laravel.log`
  if (!existsSync(log)) return null
  const pattern = new RegExp(
    `https?://[^\\s"\\]()]+/reset-password\\?token=[0-9a-f]+&email=${encodeURIComponent(email).replace(/\./g, '\\.')}`,
    'g',
  )
  const links = readFileSync(log, 'utf8').match(pattern)
  return links?.at(-1) ?? null
}

/** How many emails with this subject the log holds for this address (earlier runs included). */
export function emailCount(to: string, subject: string): number {
  const log = `${BACKEND_DIR}storage/logs/laravel.log`
  if (!existsSync(log)) return 0
  const pattern = new RegExp(
    `^To: ${escapeRegExp(to)}\r?\nSubject: ${escapeRegExp(subject)}\r?$`,
    'gm',
  )
  return readFileSync(log, 'utf8').match(pattern)?.length ?? 0
}
