import { defineStore } from 'pinia'
import * as api from '@/api/assessments'
import { errorMessage } from '@/lib/apiErrors'
import type {
  Assessment,
  AssessmentSettings,
  ItemInput,
  ProgramSkill,
  PublishCheck,
  ResultRow,
} from '@/types/assessments'

/**
 * Coordinator / admin "Assessments" page (Module 5R): program skills, the skills test builder
 * and results. A coordinator works on their own program (programId stays null); an admin
 * picks one.
 */
export const useAssessmentsStore = defineStore('assessments', {
  state: () => ({
    programId: null as number | null,

    skills: [] as ProgramSkill[],
    loadingSkills: false,

    versions: [] as Assessment[],
    current: null as Assessment | null,
    loadingTest: false,

    results: [] as ResultRow[],
    loadingResults: false,

    working: false,
    notice: null as string | null,
    error: null as string | null,
  }),

  actions: {
    say(message: string): void {
      this.error = null
      this.notice = message
    },

    fail(e: unknown): void {
      this.notice = null
      this.error = errorMessage(e)
    },

    reset(): void {
      this.skills = []
      this.versions = []
      this.current = null
      this.results = []
      this.notice = null
      this.error = null
    },

    // ---- Program skills ----

    async loadSkills(): Promise<void> {
      this.loadingSkills = true
      try {
        this.skills = await api.listProgramSkills(this.programId)
      } catch (e) {
        this.fail(e)
      } finally {
        this.loadingSkills = false
      }
    },

    replaceSkill(skill: ProgramSkill): void {
      this.skills = this.skills.map((s) => (s.id === skill.id ? skill : s))
    },

    // ---- Builder ----

    /** All versions; shows the draft if there is one, else the published, else the newest. */
    async loadTest(showId?: number): Promise<void> {
      this.loadingTest = true
      try {
        const versions = await api.listVersions(this.programId)
        this.versions = versions
        const pick =
          versions.find((v) => v.id === showId) ??
          versions.find((v) => v.status === 'draft') ??
          versions.find((v) => v.status === 'published') ??
          versions[0]
        this.current = pick ? await api.getAssessment(pick.id) : null
      } catch (e) {
        this.fail(e)
      } finally {
        this.loadingTest = false
      }
    },

    async show(id: number): Promise<void> {
      try {
        this.current = await api.getAssessment(id)
      } catch (e) {
        this.fail(e)
      }
    },

    /** Runs a change that returns the updated assessment; refreshes the versions list. */
    async change(run: () => Promise<Assessment>, message: string): Promise<boolean> {
      this.working = true
      try {
        this.current = await run()
        this.versions = await api.listVersions(this.programId)
        this.say(message)
        return true
      } catch (e) {
        this.fail(e)
        return false
      } finally {
        this.working = false
      }
    },

    createDraft(): Promise<boolean> {
      return this.change(() => api.createDraft(this.programId), 'Draft created.')
    },

    newVersion(): Promise<boolean> {
      const id = this.current?.id
      if (!id) return Promise.resolve(false)
      return this.change(
        () => api.newVersion(id),
        'New draft version created from this one. Edit it, then publish.',
      )
    },

    saveSettings(settings: AssessmentSettings): Promise<boolean> {
      const id = this.current?.id
      if (!id) return Promise.resolve(false)
      return this.change(() => api.updateSettings(id, settings), 'Settings saved.')
    },

    /** Throws on validation errors so the item dialog can show them. */
    async saveItem(itemId: number | null, item: ItemInput): Promise<void> {
      const id = this.current?.id
      if (!id) return
      this.current =
        itemId === null ? await api.addItem(id, item) : await api.updateItem(itemId, item)
      this.say(itemId === null ? 'Question added.' : 'Question saved.')
    },

    deleteItem(itemId: number): Promise<boolean> {
      return this.change(() => api.deleteItem(itemId), 'Question deleted.')
    },

    move(itemId: number, direction: -1 | 1): Promise<boolean> {
      const current = this.current
      const ids = (current?.items ?? []).map((i) => i.id)
      const index = ids.indexOf(itemId)
      const target = index + direction
      if (!current || index < 0 || target < 0 || target >= ids.length) return Promise.resolve(false)
      ;[ids[index], ids[target]] = [ids[target]!, ids[index]!]
      return this.change(() => api.reorder(current.id, ids), `Moved to position ${target + 1}.`)
    },

    async publishCheck(): Promise<PublishCheck | null> {
      const id = this.current?.id
      if (!id) return null
      return api.publishCheck(id)
    },

    publish(): Promise<boolean> {
      const id = this.current?.id
      if (!id) return Promise.resolve(false)
      return this.change(
        () => api.publish(id),
        'Published. Students who haven’t taken it yet were notified.',
      )
    },

    // ---- Results ----

    async loadResults(): Promise<void> {
      this.loadingResults = true
      try {
        const versions = this.versions.length
          ? this.versions
          : await api.listVersions(this.programId)
        this.versions = versions
        const any = versions.find((v) => v.status === 'published') ?? versions[0]
        this.results = any ? await api.results(any.id) : []
      } catch (e) {
        this.fail(e)
      } finally {
        this.loadingResults = false
      }
    },
  },
})
