import { fileURLToPath } from 'node:url'
import { e2eEnv } from './env'

const env = e2eEnv()

/**
 * The accounts the tests sign in as. Admin comes from backend/.env.e2e (AdminSeeder); the others
 * are DemoSeeder accounts (password "password"). Both students are placed at partner02 with
 * nothing logged in the current week, and each test uses its own student so they never touch
 * the same rows.
 */
export const ACCOUNTS = {
  admin: { email: env.ADMIN_EMAIL ?? '', password: env.ADMIN_PASSWORD ?? '', home: '/admin' },
  /** Victor Alinsug, Dean of the Institute of Computing (BSIS, BSIT). */
  dean: { email: 'demo.dean.ic@dnsc.edu.ph', password: 'password', home: '/dean' },
  coordinator: {
    email: 'demo.coordinator.bsedeng@dnsc.edu.ph',
    password: 'password',
    home: '/coordinator',
  },
  partner: { email: 'partner02@demo.gias.test', password: 'password', home: '/partner' },
  /** Harold Dela Cruz (student08): the daily DTR verification test. */
  student: { email: 'student08@demo.gias.test', password: 'password', home: '/student' },
  /** Ivy Dela Cruz (student09): the weekly report test. */
  reportStudent: { email: 'student09@demo.gias.test', password: 'password', home: '/student' },
  /**
   * Camille Bautista (student48): the assessment test. BSEd English like the coordinator, not
   * placed, and has already submitted the seeded skills test.
   */
  assessmentStudent: {
    email: 'student48@demo.gias.test',
    password: 'password',
    home: '/student',
  },
  /**
   * Kristine Bautista (student56): the first-attempt test. BSIT (a timed, 24-question test), not
   * placed, and has never started the skills test.
   */
  firstAttemptStudent: {
    email: 'student56@demo.gias.test',
    password: 'password',
    home: '/student',
  },
  /**
   * Jerome Bautista (student55): the time-up test. BSIS (a timed, 24-question test), not placed,
   * and has never started the skills test.
   */
  timeUpStudent: {
    email: 'student55@demo.gias.test',
    password: 'password',
    home: '/student',
  },
  /** Ramil Dagohoy, BSCRIM coordinator: the recommendations and placement test. */
  placementCoordinator: {
    email: 'demo.coordinator.bscrim@dnsc.edu.ph',
    password: 'password',
    home: '/coordinator',
  },
  /** Andrea Bautista (student46): BSCRIM, has submitted the skills test, not placed. */
  placementStudent: {
    email: 'student46@demo.gias.test',
    password: 'password',
    home: '/student',
  },
  /** Northern Davao Water District: the evaluation test. */
  evaluationPartner: { email: 'partner03@demo.gias.test', password: 'password', home: '/partner' },
  /** BSSW coordinator: the evaluation test. */
  evaluationCoordinator: {
    email: 'demo.coordinator.bssw@dnsc.edu.ph',
    password: 'password',
    home: '/coordinator',
  },
  /**
   * Camille Reyes (student18): BSSW intern at partner03 with enough signed hours for the final
   * evaluation, and no evaluation started.
   */
  evaluationStudent: {
    email: 'student18@demo.gias.test',
    password: 'password',
    home: '/student',
  },
  /** BSENTREPSPA coordinator: the deployment closing test. */
  closingCoordinator: {
    email: 'demo.coordinator.bsentrepspa@dnsc.edu.ph',
    password: 'password',
    home: '/coordinator',
  },
  /**
   * Lorenzo Dela Cruz (student12): BSENTREPSPA intern at partner02 with every hour signed, no
   * report pending and a submitted (not yet reviewed) final evaluation.
   */
  closingStudent: { email: 'student12@demo.gias.test', password: 'password', home: '/student' },
  /** Samal Island Resort & Hospitality Group (BSTM, BSENTREP): the program skills test. */
  skillsPartner: { email: 'partner05@demo.gias.test', password: 'password', home: '/partner' },
  /**
   * BPED coordinator and Daniel Dela Cruz (student04), a deployed BPED intern: the required hours
   * test. The assistant test also signs in as Daniel (read-only: it only asks about his hours).
   */
  hoursCoordinator: {
    email: 'demo.coordinator.bped@dnsc.edu.ph',
    password: 'password',
    home: '/coordinator',
  },
  hoursStudent: { email: 'student04@demo.gias.test', password: 'password', home: '/student' },
  /** Mati Coastal Resource Center (no interns): the maps test moves its pin. */
  mapPartner: { email: 'partner13@demo.gias.test', password: 'password', home: '/partner' },
  /** Student with a home location (Tagum City): the maps test's nearby list. */
  mapStudent: { email: 'student01@demo.gias.test', password: 'password', home: '/student' },
  /** Student whose home address could not be geocoded: the maps test. */
  noHomeStudent: { email: 'student60@demo.gias.test', password: 'password', home: '/student' },
  /**
   * Andrea Santos (student31): BSENTREP intern at partner06 (Mindanao Food Processing, Panabo),
   * which no other test uses: the photo check-in test.
   */
  checkInStudent: { email: 'student31@demo.gias.test', password: 'password', home: '/student' },
  /** Bryan Santos (student32), also at partner06: the photo check-in partner test. */
  flaggedCheckInStudent: {
    email: 'student32@demo.gias.test',
    password: 'password',
    home: '/student',
  },
  /** Mindanao Food Processing Corp. (partner06): the photo check-in tests. */
  checkInPartner: { email: 'partner06@demo.gias.test', password: 'password', home: '/partner' },
  /** Cherry Mae Ocampo, BSMB coordinator: the notifications test. No other test uses BSMB. */
  notificationsCoordinator: {
    email: 'demo.coordinator.bsmb@dnsc.edu.ph',
    password: 'password',
    home: '/coordinator',
  },
  /** BTLED coordinator: the random-draw test. No other test uses BTLED. */
  drawCoordinator: {
    email: 'demo.coordinator.btled@dnsc.edu.ph',
    password: 'password',
    home: '/coordinator',
  },
  /** Jerome Santos (student40): BTLED intern at Kapalong, BTLED's only active placement. */
  drawStudent: { email: 'student40@demo.gias.test', password: 'password', home: '/student' },
  /** BSDRM coordinator: the student-preference test. No other test uses BSDRM. */
  preferenceCoordinator: {
    email: 'demo.coordinator.bsdrm@dnsc.edu.ph',
    password: 'password',
    home: '/coordinator',
  },
  /** Bryan Bautista (student47): BSDRM, not placed. */
  preferenceStudent: { email: 'student47@demo.gias.test', password: 'password', home: '/student' },
} as const

export type Account = keyof typeof ACCOUNTS

export const ACCOUNT_NAMES = Object.keys(ACCOUNTS) as Account[]

/** Saved session (cookies) for an account, written by auth.setup.ts. */
export const storageStatePath = (account: Account) =>
  fileURLToPath(new URL(`../.auth/${account}.json`, import.meta.url))
