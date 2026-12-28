import { defineStore } from 'pinia'
import * as checkInApi from '@/api/checkIn'
import * as mapApi from '@/api/map'
import * as programsApi from '@/api/programs'
import { errorMessage } from '@/lib/apiErrors'
import { useViewedYearStore } from '@/stores/viewedYear'
import type { Program } from '@/types/accounts'
import type { Role } from '@/types/auth'
import type { CheckInSettings } from '@/types/checkIn'
import type {
  HeatMetric,
  HeatPoint,
  LatLng,
  MapConfig,
  MapFilters,
  MapSummary,
  MapView,
  NearbyPartner,
  PartnerFeature,
  Saturation,
  UnlocatedPartner,
} from '@/types/map'
import { SATURATIONS } from '@/types/map'

/** Drops responses from superseded feature requests (fast filter clicks). */
let latestFeatures = 0
let latestSummary = 0

export const useMapStore = defineStore('map', {
  state: () => ({
    role: null as Role | null,
    config: null as MapConfig | null,
    programs: [] as Program[],

    features: [] as PartnerFeature[],
    summary: null as MapSummary | null,
    unlocated: [] as UnlocatedPartner[],
    nearby: [] as NearbyPartner[],
    homeMissing: false,
    home: null as LatLng | null,

    filters: { programId: null, province: '', saturation: [...SATURATIONS] } as MapFilters,
    view: 'pins' as MapView,
    heatMetric: 'partners' as HeatMetric,
    showCoverage: false,
    radiusKm: 25,

    loading: false,
    error: null as string | null,

    // Editing pins
    /** Admin "Edit pins" / partner "Fix my pin": markers become draggable. */
    editMode: false,
    /** Waiting for a click on the map to place this partner. */
    placing: null as { id: number; company: string } | null,
    /** Where the placed (still draggable) marker is. */
    draft: null as LatLng | null,
    /** A dragged marker waiting for Save / Undo. */
    pendingMove: null as { id: number; company: string; lat: number; lng: number } | null,
    saving: false,
    saveError: null as string | null,

    // "Yes, this is my site" (partner)
    confirming: false,
    confirmError: null as string | null,

    // Photo check-in radius (admin)
    checkIn: null as CheckInSettings | null,
    checkInSaving: false,
    checkInError: null as string | null,
  }),

  getters: {
    /** Located partners, most interns first (the panel's keyboard-friendly list). */
    partnerList: (state): PartnerFeature[] =>
      state.features
        .filter((f) => f.geometry !== null)
        .slice()
        .sort(
          (a, b) =>
            b.properties.filled - a.properties.filled ||
            a.properties.company_name.localeCompare(b.properties.company_name),
        ),

    /**
     * Heat of each approved partner that matches the filters. Pending partners add none:
     * they can't host interns yet. In a past school year: every partner that hosted interns.
     */
    heatPoints: (state): HeatPoint[] =>
      state.features.flatMap(({ geometry, properties: p }) => {
        const weight = { partners: 1, interns: p.filled, open_slots: p.open }[state.heatMetric]
        const counts = p.status === 'active' || p.saturation === 'past'
        if (!geometry || !counts || weight <= 0) return []
        const [lng, lat] = geometry.coordinates
        return [{ lat, lng, weight }]
      }),
  },

  actions: {
    /** Load everything the page needs for this role. Also used by "Retry". */
    async load(role: Role, defaultProgramId: number | null = null): Promise<void> {
      this.role = role
      this.loading = true
      this.error = null

      try {
        if (!this.config) {
          this.config = await mapApi.getConfig()
          this.radiusKm = this.config.coverage_radius_km
        }

        if (role === 'coordinator' && this.filters.programId === null) {
          this.filters.programId = defaultProgramId
        }

        const tasks: Promise<unknown>[] = [this.fetchFeatures(true)]
        const adminLevel = role === 'admin' || role === 'dean'
        if (adminLevel || role === 'coordinator') {
          tasks.push(this.fetchSummary(true), this.loadPrograms())
        }
        if (!useViewedYearStore().isPast) {
          if (adminLevel) tasks.push(this.fetchUnlocated(true))
          if (role === 'admin') tasks.push(this.fetchCheckInSettings())
        }
        if (role === 'student') tasks.push(this.fetchNearby(true))
        await Promise.all(tasks)
      } catch (e) {
        this.error = errorMessage(e, 'Could not load the map data.')
      } finally {
        this.loading = false
      }
    },

    /** `rethrow` lets load() report the first failure as a page error. */
    async fetchFeatures(rethrow = false): Promise<void> {
      const request = ++latestFeatures

      if (this.filters.saturation.length === 0) {
        this.features = [] // nothing ticked in the legend
        return
      }

      try {
        const collection = await mapApi.getPartners(this.filters)
        if (request === latestFeatures) this.features = collection.features
      } catch (e) {
        if (rethrow) throw e
        this.error = errorMessage(e, 'Could not load partners.')
      }
    },

    async fetchSummary(rethrow = false): Promise<void> {
      const request = ++latestSummary
      try {
        const summary = await mapApi.getSummary(this.radiusKm)
        if (request === latestSummary) this.summary = summary
      } catch (e) {
        if (rethrow) throw e
      }
    },

    async fetchUnlocated(rethrow = false): Promise<void> {
      try {
        this.unlocated = await mapApi.getUnlocated()
      } catch (e) {
        if (rethrow) throw e
      }
    },

    async fetchNearby(rethrow = false): Promise<void> {
      try {
        const result = await mapApi.getNearby()
        this.nearby = result.partners
        this.homeMissing = result.homeMissing
        this.home = result.home
      } catch (e) {
        if (rethrow) throw e
      }
    },

    async loadPrograms(): Promise<void> {
      if (this.programs.length > 0) return
      this.programs = await (this.role === 'coordinator'
        ? programsApi.list()
        : programsApi.listManaged())
    },

    // Filters

    setProgram(programId: number | null): Promise<void> {
      this.filters.programId = programId
      return this.fetchFeatures()
    },

    setProvince(province: MapFilters['province']): Promise<void> {
      this.filters.province = province
      return this.fetchFeatures()
    },

    toggleSaturation(saturation: Saturation): Promise<void> {
      const set = new Set(this.filters.saturation)
      if (set.has(saturation)) set.delete(saturation)
      else set.add(saturation)
      this.filters.saturation = SATURATIONS.filter((s) => set.has(s))
      return this.fetchFeatures()
    },

    setRadius(radiusKm: number): Promise<void> {
      this.radiusKm = radiusKm
      return this.fetchSummary()
    },

    // Editing pins

    startPlacing(id: number, company: string): void {
      this.cancelMove()
      this.placing = { id, company }
      this.draft = null
      this.saveError = null
    },

    placeDraft(at: LatLng): void {
      if (this.placing) this.draft = at
    },

    cancelPlacing(): void {
      this.placing = null
      this.draft = null
      this.saveError = null
    },

    proposeMove(id: number, company: string, at: LatLng): void {
      this.pendingMove = { id, company, lat: at.lat, lng: at.lng }
      this.saveError = null
    },

    cancelMove(): void {
      this.pendingMove = null
      this.saveError = null
    },

    async saveLocation(id: number, at: LatLng): Promise<boolean> {
      this.saving = true
      this.saveError = null
      try {
        this.replaceFeature(await mapApi.updateLocation(id, at.lat, at.lng))

        this.placing = null
        this.draft = null
        this.pendingMove = null

        // A new location changes the "needs location" list and coverage.
        const adminLevel = this.role === 'admin' || this.role === 'dean'
        if (adminLevel) void this.fetchUnlocated()
        if (adminLevel || this.role === 'coordinator') void this.fetchSummary()
        return true
      } catch (e) {
        this.saveError = errorMessage(e, 'Could not save the location.')
        return false
      } finally {
        this.saving = false
      }
    },

    /** A new array, not splice/push: the map redraws its markers when `features` is replaced. */
    replaceFeature(feature: PartnerFeature): void {
      this.features = this.features.some((f) => f.id === feature.id)
        ? this.features.map((f) => (f.id === feature.id ? feature : f))
        : [...this.features, feature]
    },

    /** Partner: "Yes, this is my site". */
    async confirmLocation(id: number): Promise<void> {
      this.confirming = true
      this.confirmError = null
      try {
        this.replaceFeature(await mapApi.confirmLocation(id))
      } catch (e) {
        this.confirmError = errorMessage(e, 'Could not confirm your site.')
      } finally {
        this.confirming = false
      }
    },

    // Photo check-in radius (admin)

    async fetchCheckInSettings(): Promise<void> {
      this.checkInError = null
      try {
        this.checkIn = await checkInApi.getSettings()
      } catch (e) {
        this.checkInError = errorMessage(e, 'Could not load the check-in radius.')
      }
    },

    async saveCheckInRadius(radiusM: number): Promise<boolean> {
      this.checkInSaving = true
      this.checkInError = null
      try {
        this.checkIn = await checkInApi.updateSettings(radiusM)
        return true
      } catch (e) {
        this.checkInError = errorMessage(e, 'Could not save the check-in radius.')
        return false
      } finally {
        this.checkInSaving = false
      }
    },
  },
})
