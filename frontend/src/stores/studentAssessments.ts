import axios from 'axios'
import { defineStore } from 'pinia'
import * as api from '@/api/assessments'
import { errorMessage } from '@/lib/apiErrors'
import type { CurrentAttempt, StudentAssessmentOverview, StudentResults } from '@/types/assessments'

/** The signed-in student's skills assessment (Module 5R). Never holds correct answers. */
export const useStudentAssessmentsStore = defineStore('studentAssessments', {
  state: () => ({
    overview: null as StudentAssessmentOverview | null,
    attempt: null as CurrentAttempt | null,
    results: null as StudentResults | null,
    /** item id → chosen option id. */
    answers: {} as Record<number, number>,
    savingItem: null as number | null,
    savedAt: null as Date | null,
    /** Set when the server finalized the attempt because time ran out. */
    timeUp: false,
    loading: false,
    error: null as string | null,
  }),

  getters: {
    ready: (state): boolean =>
      state.overview?.required === false || state.overview?.attempt?.status === 'submitted',
    answeredCount: (state): number => Object.keys(state.answers).length,
  },

  actions: {
    async loadOverview(): Promise<void> {
      this.loading = true
      this.error = null
      try {
        this.overview = await api.myAssessment()
      } catch (e) {
        this.error = errorMessage(e)
      } finally {
        this.loading = false
      }
    },

    /** Returns the new attempt id, or null on failure (error set). */
    async start(): Promise<number | null> {
      this.error = null
      try {
        this.useAttempt(await api.start())
        return this.attempt!.attempt.id
      } catch (e) {
        this.error = errorMessage(e)
        return null
      }
    },

    async loadAttempt(id: number): Promise<void> {
      this.loading = true
      this.error = null
      this.timeUp = false
      try {
        this.useAttempt(await api.currentAttempt(id))
      } catch (e) {
        this.error = errorMessage(e)
      } finally {
        this.loading = false
      }
    },

    useAttempt(current: CurrentAttempt): void {
      this.attempt = current
      this.answers = {}
      for (const item of current.items) {
        const value = item.answer?.option_id
        if (value != null) this.answers[item.id] = value
      }
      this.savedAt = null
    },

    /** Autosave one answer. A 409 means the attempt was closed (time up / submitted). */
    async answer(itemId: number, optionId: number): Promise<void> {
      const current = this.attempt
      if (!current) return
      this.answers = { ...this.answers, [itemId]: optionId }
      this.savingItem = itemId
      this.error = null
      try {
        const saved = await api.saveAnswer(current.attempt.id, {
          item_id: itemId,
          option_id: optionId,
        })
        if (saved.remaining_seconds !== null)
          current.attempt.remaining_seconds = saved.remaining_seconds
        this.savedAt = new Date()
      } catch (e) {
        if (axios.isAxiosError(e) && e.response?.status === 409) this.timeUp = true
        else
          this.error = errorMessage(
            e,
            'Your answer wasn’t saved. Check your connection and try again.',
          )
      } finally {
        this.savingItem = null
      }
    },

    async submit(): Promise<boolean> {
      const current = this.attempt
      if (!current) return false
      this.error = null
      try {
        await api.submit(current.attempt.id)
        return true
      } catch (e) {
        if (axios.isAxiosError(e) && e.response?.status === 409) {
          this.timeUp = true
          return true
        }
        this.error = errorMessage(e)
        return false
      }
    },

    async loadResults(): Promise<void> {
      this.loading = true
      this.error = null
      try {
        this.results = await api.myResults()
      } catch (e) {
        this.error = errorMessage(e)
      } finally {
        this.loading = false
      }
    },
  },
})
