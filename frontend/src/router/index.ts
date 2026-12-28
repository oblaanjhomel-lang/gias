import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import type { Role } from '@/types/auth'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    guestOnly?: boolean
    roles?: Role[]
    /** Last breadcrumb segment. */
    title?: string
    /** Page fills the content area: no padding, fixed viewport height (the map). */
    fullBleed?: boolean
    /** Not about one school year's students: the same whichever year is being viewed. */
    everyYear?: boolean
  }
}

const DashboardPage = () => import('@/views/DashboardPage.vue')
const AnalyticsPage = () => import('@/views/AnalyticsPage.vue')
const ApprovalsPage = () => import('@/views/ApprovalsPage.vue')
const MapPage = () => import('@/views/MapPage.vue')
const PartnerDetailPage = () => import('@/views/PartnerDetailPage.vue')
const RecommendationsPage = () => import('@/views/RecommendationsPage.vue')
const MonitoringPage = () => import('@/views/MonitoringPage.vue')
const EvaluationsPage = () => import('@/views/EvaluationsPage.vue')
const AssessmentsPage = () => import('@/views/AssessmentsPage.vue')

const ROLES: Role[] = ['admin', 'dean', 'coordinator', 'partner', 'student']

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/LoginPage.vue'),
      meta: { guestOnly: true, title: 'Sign in' },
    },
    {
      // Opened from the set-password / reset email: ?token=…&email=…
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('@/views/ResetPasswordPage.vue'),
      meta: { guestOnly: true, title: 'Set password' },
    },
    {
      path: '/register/student',
      name: 'register-student',
      component: () => import('@/views/StudentRegisterPage.vue'),
      meta: { guestOnly: true, title: 'Register as a student' },
    },
    {
      path: '/register/partner',
      name: 'register-partner',
      component: () => import('@/views/PartnerRegisterPage.vue'),
      meta: { guestOnly: true, title: 'Register your company' },
    },
    {
      path: '/',
      component: () => import('@/layouts/AppLayout.vue'),
      meta: { requiresAuth: true },
      children: [
        {
          path: 'admin',
          name: 'admin',
          component: DashboardPage,
          meta: { roles: ['admin'], title: 'Dashboard' },
        },
        {
          path: 'admin/accounts',
          name: 'admin-accounts',
          component: () => import('@/views/AccountsPage.vue'),
          meta: { roles: ['admin'], title: 'User accounts', everyYear: true },
        },
        {
          path: 'admin/approvals',
          name: 'admin-approvals',
          component: ApprovalsPage,
          meta: { roles: ['admin'], title: 'Approvals' },
        },
        {
          path: 'coordinator',
          name: 'coordinator',
          component: DashboardPage,
          meta: { roles: ['coordinator'], title: 'Dashboard' },
        },
        {
          path: 'coordinator/approvals',
          name: 'coordinator-approvals',
          component: ApprovalsPage,
          meta: { roles: ['coordinator'], title: 'Student approvals' },
        },
        {
          path: 'partner',
          name: 'partner',
          component: DashboardPage,
          meta: { roles: ['partner'], title: 'Dashboard' },
        },
        {
          path: 'student',
          name: 'student',
          component: DashboardPage,
          meta: { roles: ['student'], title: 'Dashboard' },
        },
        {
          path: 'admin/map',
          name: 'admin-map',
          component: MapPage,
          meta: { roles: ['admin'], title: 'GIS map', fullBleed: true },
        },
        {
          path: 'coordinator/map',
          name: 'coordinator-map',
          component: MapPage,
          meta: { roles: ['coordinator'], title: 'GIS map', fullBleed: true },
        },
        {
          path: 'partner/map',
          name: 'partner-map',
          component: MapPage,
          meta: { roles: ['partner'], title: 'Our site on map', fullBleed: true },
        },
        {
          path: 'student/map',
          name: 'student-map',
          component: MapPage,
          meta: { roles: ['student'], title: 'Find a partner', fullBleed: true },
        },
        // A partner's details, opened from a company name on the map
        ...ROLES.map((role) => ({
          path: `${role}/partners/:partnerId(\\d+)`,
          name: `${role}-partner-detail`,
          component: PartnerDetailPage,
          props: (route: RouteLocationNormalized) => ({
            partnerId: Number(route.params.partnerId),
          }),
          meta: { roles: [role], title: 'Industry Partner' },
        })),
        {
          path: 'admin/recommendations',
          name: 'admin-recommendations',
          component: RecommendationsPage,
          meta: { roles: ['admin'], title: 'Placement recommendations' },
        },
        {
          path: 'coordinator/recommendations',
          name: 'coordinator-recommendations',
          component: RecommendationsPage,
          meta: { roles: ['coordinator'], title: 'Placement recommendations' },
        },
        {
          path: 'admin/skills',
          name: 'admin-skills',
          component: () => import('@/views/SkillsAdminPage.vue'),
          meta: { roles: ['admin'], title: 'Matching settings', everyYear: true },
        },
        {
          path: 'admin/school-year',
          name: 'admin-school-year',
          component: () => import('@/views/SchoolYearPage.vue'),
          meta: { roles: ['admin'], title: 'School year', everyYear: true },
        },
        {
          path: 'partner/skills',
          name: 'partner-skills',
          component: () => import('@/views/PartnerSkillsPage.vue'),
          meta: { roles: ['partner'], title: 'Programs & skills' },
        },
        // Module 5R: program skills and the skills test
        {
          path: 'coordinator/assessments',
          name: 'coordinator-assessments',
          component: AssessmentsPage,
          meta: { roles: ['coordinator'], title: 'Assessments' },
        },
        {
          path: 'admin/assessments',
          name: 'admin-assessments',
          component: AssessmentsPage,
          meta: { roles: ['admin'], title: 'Assessments' },
        },
        {
          path: 'student/assessments',
          name: 'student-assessments',
          component: () => import('@/views/StudentAssessmentsPage.vue'),
          meta: { roles: ['student'], title: 'Assessments' },
        },
        {
          path: 'student/assessments/results',
          name: 'student-assessment-results',
          component: () => import('@/views/StudentAssessmentResultsPage.vue'),
          meta: { roles: ['student'], title: 'My results' },
        },
        {
          path: 'student/assessments/attempts/:attemptId(\\d+)',
          name: 'student-attempt',
          component: () => import('@/views/StudentTestPage.vue'),
          props: (route) => ({ attemptId: Number(route.params.attemptId) }),
          meta: { roles: ['student'], title: 'Assessment' },
        },
        {
          path: 'student/choices',
          name: 'student-choices',
          component: () => import('@/views/StudentChoicesPage.vue'),
          meta: { roles: ['student'], title: 'My partner choices' },
        },
        {
          path: 'student/deployment',
          name: 'student-deployment',
          component: () => import('@/views/StudentDeploymentPage.vue'),
          meta: { roles: ['student'], title: 'My deployment' },
        },
        {
          path: 'student/photo-check-in',
          name: 'student-photo-check-in',
          component: () => import('@/views/StudentPhotoCheckInPage.vue'),
          meta: { roles: ['student'], title: 'Photo check-in' },
        },
        {
          path: 'partner/interns',
          name: 'partner-interns',
          component: () => import('@/views/PartnerInternsPage.vue'),
          meta: { roles: ['partner'], title: 'Our interns' },
        },
        {
          path: 'coordinator/monitoring',
          name: 'coordinator-monitoring',
          component: MonitoringPage,
          meta: { roles: ['coordinator'], title: 'Intern monitoring' },
        },
        {
          path: 'admin/monitoring',
          name: 'admin-monitoring',
          component: MonitoringPage,
          meta: { roles: ['admin'], title: 'All deployments' },
        },
        {
          path: 'partner/evaluations',
          name: 'partner-evaluations',
          component: () => import('@/views/PartnerEvaluationsPage.vue'),
          meta: { roles: ['partner'], title: 'Evaluate interns' },
        },
        {
          path: 'coordinator/evaluations',
          name: 'coordinator-evaluations',
          component: EvaluationsPage,
          meta: { roles: ['coordinator'], title: 'Evaluations' },
        },
        {
          path: 'admin/evaluations',
          name: 'admin-evaluations',
          component: EvaluationsPage,
          meta: { roles: ['admin'], title: 'Evaluations' },
        },
        {
          path: 'admin/analytics',
          name: 'admin-analytics',
          component: AnalyticsPage,
          meta: { roles: ['admin'], title: 'Analytics' },
        },
        {
          path: 'coordinator/analytics',
          name: 'coordinator-analytics',
          component: AnalyticsPage,
          meta: { roles: ['coordinator'], title: 'Analytics' },
        },
        // Institute Dean: the Admin's pages, limited to their institute by the API
        {
          path: 'dean',
          name: 'dean',
          component: DashboardPage,
          meta: { roles: ['dean'], title: 'Dashboard' },
        },
        {
          path: 'dean/accounts',
          name: 'dean-accounts',
          component: () => import('@/views/AccountsPage.vue'),
          meta: { roles: ['dean'], title: 'User accounts', everyYear: true },
        },
        {
          path: 'dean/approvals',
          name: 'dean-approvals',
          component: ApprovalsPage,
          meta: { roles: ['dean'], title: 'Approvals' },
        },
        {
          path: 'dean/map',
          name: 'dean-map',
          component: MapPage,
          meta: { roles: ['dean'], title: 'GIS map', fullBleed: true },
        },
        {
          path: 'dean/recommendations',
          name: 'dean-recommendations',
          component: RecommendationsPage,
          meta: { roles: ['dean'], title: 'Placement recommendations' },
        },
        {
          path: 'dean/skills',
          name: 'dean-skills',
          component: () => import('@/views/SkillsAdminPage.vue'),
          meta: { roles: ['dean'], title: 'Matching settings', everyYear: true },
        },
        {
          path: 'dean/school-year',
          name: 'dean-school-year',
          component: () => import('@/views/SchoolYearPage.vue'),
          meta: { roles: ['dean'], title: 'School year', everyYear: true },
        },
        {
          path: 'dean/assessments',
          name: 'dean-assessments',
          component: AssessmentsPage,
          meta: { roles: ['dean'], title: 'Assessments' },
        },
        {
          path: 'dean/monitoring',
          name: 'dean-monitoring',
          component: MonitoringPage,
          meta: { roles: ['dean'], title: 'All deployments' },
        },
        {
          path: 'dean/evaluations',
          name: 'dean-evaluations',
          component: EvaluationsPage,
          meta: { roles: ['dean'], title: 'Evaluations' },
        },
        {
          path: 'dean/analytics',
          name: 'dean-analytics',
          component: AnalyticsPage,
          meta: { roles: ['dean'], title: 'Analytics' },
        },
        {
          // Every role; reached from the bell panel (not in the side nav).
          path: 'notifications',
          name: 'notifications',
          component: () => import('@/views/NotificationsPage.vue'),
          meta: { title: 'Notifications', everyYear: true },
        },
        {
          path: 'student/evaluation',
          name: 'student-evaluation',
          component: () => import('@/views/StudentEvaluationPage.vue'),
          meta: { roles: ['student'], title: 'My evaluation' },
        },
      ],
    },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  await auth.init()

  if (to.path === '/') {
    return auth.isAuthenticated ? auth.homeRoute : { name: 'login' }
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return auth.homeRoute
  }

  if (to.matched.some((record) => record.meta.requiresAuth) && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.roles && auth.role && !to.meta.roles.includes(auth.role)) {
    return auth.homeRoute
  }
})

export default router
