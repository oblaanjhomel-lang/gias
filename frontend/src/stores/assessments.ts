import { defineStore } from 'pinia'
import * as api from '@/api/assessments'
import { errorMessage } from '@/lib/apiErrors'
import type {
  Assessment,
  AssessmentKind,
  AssessmentSettings,
  PersonalityItemInput,
  ProgramSkill,
  PublishCheck,
  ResultRow,
  SkillsItemInput,
} from '@/types/assessments'

/**
 * Coordinator / admin "Assessments" page (Module 5R): program skills, the two test builders
 * and results. A coordinator works on their own program (programId stays null); an admin
 * picks one.
 */
export const useAssessmentsStore = defineStore('assessments', {
  state: () => ({
    programId: null as number | null,

    skills: [] as ProgramSkill[],
    loadingSkills: false,

    versions: { skills: [], personality: [] } as Record<AssessmentKind, Assessment[]>,
    current: { skills: null, personality: null } as Record<AssessmentKind, Assessment | null>,
    loadingKind: null as AssessmentKind | null,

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
      this.versions = { skills: [], personality: [] }
      this.current = { skills: null, personality: null }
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
    async loadKind(kind: AssessmentKind, showId?: number): Promise<void> {
      this.loadingKind = kind
      try {
        const versions = await api.listVersions(kind, this.programId)
        this.versions[kind] = versions
        const pick =
          versions.find((v) => v.id === showId) ??
          versions.find((v) => v.status === 'draft') ??
          versions.find((v) => v.status === 'published') ??
          versions[0]
        this.current[kind] = pick ? await api.getAssessment(pick.id) : null
      } catch (e) {
        this.fail(e)
      } finally {
        this.loadingKind = null
      }
    },

    async show(kind: AssessmentKind, id: number): Promise<void> {
      try {
        this.current[kind] = await api.getAssessment(id)
      } catch (e) {
        this.fail(e)
      }
    },

    /** Runs a change that returns the updated assessment; refreshes the versions list. */
    async change(
      kind: AssessmentKind,
      run: () => Promise<Assessment>,
      message: string,
    ): Promise<boolean> {
      this.working = true
      try {
        const updated = await run()
        this.current[kind] = updated
        this.versions[kind] = await api.listVersions(kind, this.programId)
        this.say(message)
        return true
      } catch (e) {
        this.fail(e)
        return false
      } finally {
        this.working = false
      }
    },

    createDraft(kind: AssessmentKind): Promise<boolean> {
      return this.change(kind, () => api.createDraft(kind, this.programId), 'Draft created.')
    },

    newVersion(kind: AssessmentKind): Promise<boolean> {
      const id = this.current[kind]?.id
      if (!id) return Promise.resolve(false)
      return this.change(
        kind,
        () => api.newVersion(id),
        'New draft version created from this one. Edit it, then publish.',
      )
    },

    saveSettings(kind: AssessmentKind, settings: AssessmentSettings): Promise<boolean> {
      const id = this.current[kind]?.id
      if (!id) return Promise.resolve(false)
      return this.change(kind, () => api.updateSettings(id, settings), 'Settings saved.')
    },

    /** Throws on validation errors so the item dialog can show them. */
    async saveItem(
      kind: AssessmentKind,
      itemId: number | null,
      item: SkillsItemInput | PersonalityItemInput,
    ): Promise<void> {
      const id = this.current[kind]?.id
      if (!id) return
      const updated =
        itemId === null ? await api.addItem(id, item) : await api.updateItem(itemId, item)
      this.current[kind] = updated
      this.say(itemId === null ? 'Question added.' : 'Question saved.')
    },

    deleteItem(kind: AssessmentKind, itemId: number): Promise<boolean> {
      return this.change(kind, () => api.deleteItem(itemId), 'Question deleted.')
    },

    move(kind: AssessmentKind, itemId: number, direction: -1 | 1): Promise<boolean> {
      const current = this.current[kind]
      const ids = (current?.items ?? []).map((i) => i.id)
      const index = ids.indexOf(itemId)
      const target = index + direction
      if (!current || index < 0 || target < 0 || target >= ids.length) return Promise.resolve(false)
      ;[ids[index], ids[target]] = [ids[target]!, ids[index]!]
      return this.change(
        kind,
        () => api.reorder(current.id, ids),
        `Moved to position ${target + 1}.`,
      )
    },

    async publishCheck(kind: AssessmentKind): Promise<PublishCheck | null> {
      const id = this.current[kind]?.id
      if (!id) return null
      return api.publishCheck(id)
    },

    publish(kind: AssessmentKind): Promise<boolean> {
      const id = this.current[kind]?.id
      if (!id) return Promise.resolve(false)
      return this.change(
        kind,
        () => api.publish(id),
        'Published. Students who haven’t taken it yet were notified.',
      )
    },

    // ---- Results ----

    async loadResults(kind: AssessmentKind): Promise<void> {
      this.loadingResults = true
      try {
        const versions = this.versions[kind].length
          ? this.versions[kind]
          : await api.listVersions(kind, this.programId)
        this.versions[kind] = versions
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
