import type { PlacementMethod, Role } from '@/types/auth'

export interface NavItem {
  label: string
  to: string
  /** Show a count badge next to the label. */
  badge?: 'pendingApprovals'
  /** Show only when the user's program places students this way. */
  placementMethod?: PlacementMethod
}

/** Sidebar items per role. Modules add their entries here. */
export const navByRole: Record<Role, NavItem[]> = {
  admin: [
    { label: 'Dashboard', to: '/admin' },
    { label: 'User accounts', to: '/admin/accounts' },
    { label: 'Approvals', to: '/admin/approvals', badge: 'pendingApprovals' },
    { label: 'GIS map', to: '/admin/map' },
    { label: 'Recommendations', to: '/admin/recommendations' },
    { label: 'Assessments', to: '/admin/assessments' },
    { label: 'Matching settings', to: '/admin/skills' },
    { label: 'School year', to: '/admin/school-year' },
    { label: 'All deployments', to: '/admin/monitoring' },
    { label: 'Evaluations', to: '/admin/evaluations' },
    { label: 'Analytics', to: '/admin/analytics' },
  ],
  // Same pages as the Admin, limited to the dean’s institute.
  dean: [
    { label: 'Dashboard', to: '/dean' },
    { label: 'User accounts', to: '/dean/accounts' },
    { label: 'Approvals', to: '/dean/approvals', badge: 'pendingApprovals' },
    { label: 'GIS map', to: '/dean/map' },
    { label: 'Recommendations', to: '/dean/recommendations' },
    { label: 'Assessments', to: '/dean/assessments' },
    { label: 'Matching settings', to: '/dean/skills' },
    { label: 'School year', to: '/dean/school-year' },
    { label: 'All deployments', to: '/dean/monitoring' },
    { label: 'Evaluations', to: '/dean/evaluations' },
    { label: 'Analytics', to: '/dean/analytics' },
  ],
  coordinator: [
    { label: 'Dashboard', to: '/coordinator' },
    { label: 'Student approvals', to: '/coordinator/approvals', badge: 'pendingApprovals' },
    { label: 'GIS map', to: '/coordinator/map' },
    { label: 'Recommendations', to: '/coordinator/recommendations' },
    { label: 'Assessments', to: '/coordinator/assessments' },
    { label: 'Intern monitoring', to: '/coordinator/monitoring' },
    { label: 'Evaluations', to: '/coordinator/evaluations' },
    { label: 'Analytics', to: '/coordinator/analytics' },
  ],
  partner: [
    { label: 'Dashboard', to: '/partner' },
    { label: 'Our site on map', to: '/partner/map' },
    { label: 'Programs & skills', to: '/partner/skills' },
    { label: 'Our interns', to: '/partner/interns' },
    { label: 'Evaluate interns', to: '/partner/evaluations' },
  ],
  student: [
    { label: 'Dashboard', to: '/student' },
    { label: 'Find a partner', to: '/student/map' },
    { label: 'Assessments', to: '/student/assessments' },
    { label: 'My partner choices', to: '/student/choices', placementMethod: 'student_preference' },
    { label: 'My deployment', to: '/student/deployment' },
    { label: 'Photo check-in', to: '/student/photo-check-in' },
    { label: 'My evaluation', to: '/student/evaluation' },
  ],
}
