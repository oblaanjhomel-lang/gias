<?php

use App\Http\Controllers\AdminAssistantUsageController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AssessmentAttemptReviewController;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\AssessmentItemController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\CheckInSettingsController;
use App\Http\Controllers\CoordinatorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeanController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\EvaluationExportController;
use App\Http\Controllers\FaceEnrolmentController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\IndustryPartnerController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\MonitoringDtrController;
use App\Http\Controllers\MonitoringReportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PartnerDetailController;
use App\Http\Controllers\PartnerDtrController;
use App\Http\Controllers\PartnerEvaluationController;
use App\Http\Controllers\PartnerHostingHistoryController;
use App\Http\Controllers\PartnerInternController;
use App\Http\Controllers\PartnerProfileController;
use App\Http\Controllers\PartnerReportController;
use App\Http\Controllers\PlacementController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\ProgramPlacementMethodController;
use App\Http\Controllers\ProgramSkillController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\RecommendationExportController;
use App\Http\Controllers\RecommendationSettingsController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SchoolYearController;
use App\Http\Controllers\StudentAssessmentController;
use App\Http\Controllers\StudentDeploymentController;
use App\Http\Controllers\StudentDtrController;
use App\Http\Controllers\StudentEvaluationController;
use App\Http\Controllers\StudentPlacementPreferenceController;
use App\Http\Controllers\StudentReportController;
use App\Http\Controllers\StudentSkillController;
use App\Http\Controllers\TermController;
use App\Models\Evaluation;
use Illuminate\Support\Facades\Route;

// Public
Route::get('/health', HealthController::class);
Route::get('/programs', ProgramController::class); // the registration form needs it

// Throttles: the third argument is a key prefix so each limit has its own counter.
// Laravel keys guest throttles by IP only, so without it every `throttle:X,1` route
// would share one counter (e.g. failed registrations would use up login attempts).

// Auth — Sanctum SPA cookie session
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware(['guest', 'throttle:'.config('gias.login_attempts_per_minute').',1,login']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware(['guest', 'throttle:5,1,reset-password']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
    });
});

// Self-registration (accounts start as pending)
Route::middleware(['guest', 'throttle:'.config('gias.registrations_per_minute').',1,register'])->prefix('register')->group(function () {
    Route::post('/student', [RegistrationController::class, 'student']);
    Route::post('/partner', [RegistrationController::class, 'partner']);
});

// `school-year`: pages about students and their OJT, which an admin, dean or coordinator can also
// view for a past school year (X-School-Year header, view only). See ApplySchoolYear.

// Approvals. {student} / {partner} resolve only users with that role (404 otherwise).
Route::middleware(['auth:sanctum', 'school-year'])->prefix('approvals')->controller(ApprovalController::class)->group(function () {
    Route::middleware('role:admin,dean,coordinator')->group(function () {
        Route::get('/counts', 'counts');
        Route::get('/students', 'students');
        // Coordinators: own program only (UserPolicy::reviewStudent → 403 otherwise).
        Route::post('/students/{student}/approve', 'approveStudent')->can('reviewStudent', 'student');
        Route::post('/students/{student}/return', 'returnStudent')->can('reviewStudent', 'student');
    });

    Route::middleware('role:admin,dean')->group(function () {
        Route::get('/partners', 'partners');
        Route::post('/partners/{partner}/approve', 'approvePartner');
        Route::post('/partners/{partner}/return', 'returnPartner');
        Route::get('/partners/{partner}/documents/{document}', 'document')->whereNumber('document');
    });
});

// GIS map
Route::middleware(['auth:sanctum', 'school-year'])->prefix('map')->controller(MapController::class)->group(function () {
    Route::get('/config', 'config');
    Route::get('/partners', 'partners')->middleware('role:admin,dean,coordinator,student,partner');
    Route::get('/unlocated', 'unlocated')->middleware('role:admin,dean');
    // Partners may only move their own pin (checked in MapService).
    Route::patch('/partners/{partner}/location', 'updateLocation')->middleware('role:admin,dean,partner');
    // "Yes, this is my site": a partner confirms their own pin as is (photo check-in).
    Route::post('/partners/{partner}/location/confirm', 'confirmLocation')->middleware('role:partner');
    Route::get('/nearby', 'nearby')->middleware('role:student');
    Route::get('/summary', 'summary')->middleware('role:admin,dean,coordinator');
});

// Partner details page, opened from the map. Who sees what: PartnerDetailService.
Route::get('/partners/{partner}', PartnerDetailController::class)
    ->middleware(['auth:sanctum', 'school-year', 'role:admin,dean,coordinator,student,partner']);

// Skills, recommendations (advisory) and placements
Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('role:admin,dean')->prefix('admin')->group(function () {
        Route::get('/recommendation-settings', [RecommendationSettingsController::class, 'show']);
        // System-wide weights: deans can see them, only the admin changes them.
        Route::put('/recommendation-settings', [RecommendationSettingsController::class, 'update'])->middleware('role:admin');
        // One radius for the whole system: admin only.
        Route::get('/check-in-settings', [CheckInSettingsController::class, 'show'])->middleware('role:admin');
        Route::put('/check-in-settings', [CheckInSettingsController::class, 'update'])->middleware('role:admin');
        Route::get('/recommendations/export', RecommendationExportController::class)->middleware('school-year');
    });

    // Partner matching profile (Module 5R): accepted programs and the skills needed per program.
    Route::middleware('role:partner')->prefix('partner')->group(function () {
        Route::get('/programs', [PartnerProfileController::class, 'programs']);
        Route::put('/programs', [PartnerProfileController::class, 'updatePrograms']);
        Route::get('/skills', [PartnerProfileController::class, 'skills'])->name('partner.skills.show');
        Route::put('/skills', [PartnerProfileController::class, 'updateSkills']);
        // Counts per accepted program only: no names, ids or any per-student data (Revision R2).
        Route::get('/matching-summary', [RecommendationController::class, 'partnerSummary']);
    });

    // Student: skill levels are read-only (they come from the skills assessment).
    Route::middleware('role:student')->prefix('student')->group(function () {
        Route::get('/skills', [StudentSkillController::class, 'show']);
        Route::get('/recommendations', [RecommendationController::class, 'forStudent']);
        // Student-preference programs: the student's ranked partner choices (up to 3).
        Route::get('/placement-preferences', [StudentPlacementPreferenceController::class, 'show']);
        Route::put('/placement-preferences', [StudentPlacementPreferenceController::class, 'update']);
    });

    // {student} = student user id; coordinators only for their own program (UserPolicy::manageStudent).
    Route::middleware(['school-year', 'role:admin,dean,coordinator'])->group(function () {
        Route::get('/recommendations/students', [RecommendationController::class, 'students']);
        Route::get('/recommendations/students/{student}', [RecommendationController::class, 'show'])
            ->can('manageStudent', 'student');
        Route::post('/recommendations/draft', [RecommendationController::class, 'draft']);
        Route::post('/recommendations/students/{student}/feedback', [RecommendationController::class, 'feedback'])
            ->can('manageStudent', 'student');

        // A school year's students and where they were placed (the page of a past year).
        Route::get('/placements/history', [PlacementController::class, 'history']);
        Route::post('/placements', [PlacementController::class, 'store']);
        Route::post('/placements/batch', [PlacementController::class, 'batch']);
        Route::patch('/placements/{deployment}/withdraw', [PlacementController::class, 'withdraw'])
            ->whereNumber('deployment');
    });
});

// Module 5R: per-program skills and the skills assessment (one published version per program).
// Coordinator: own program only (ProgramAccessService → 403); admin: any, with program_id.
Route::middleware(['auth:sanctum', 'school-year', 'role:admin,dean,coordinator'])->group(function () {
    Route::get('/program-skills', [ProgramSkillController::class, 'index']);
    // Placement method: skills test + recommendations, random draw, or student preference (no skills test).
    Route::get('/placement-method', [ProgramPlacementMethodController::class, 'show']);
    Route::put('/placement-method', [ProgramPlacementMethodController::class, 'update']);
    Route::post('/program-skills', [ProgramSkillController::class, 'store']);
    Route::put('/program-skills/{skill}', [ProgramSkillController::class, 'update'])->whereNumber('skill');
    Route::delete('/program-skills/{skill}', [ProgramSkillController::class, 'destroy'])->whereNumber('skill');

    Route::controller(AssessmentController::class)->group(function () {
        Route::get('/assessments', 'index');
        Route::post('/assessments', 'store');
        Route::get('/assessments/{assessment}', 'show')->whereNumber('assessment');
        Route::put('/assessments/{assessment}', 'update')->whereNumber('assessment');
        Route::post('/assessments/{assessment}/reorder', 'reorder')->whereNumber('assessment');
        Route::get('/assessments/{assessment}/publish-check', 'publishCheck')->whereNumber('assessment');
        Route::post('/assessments/{assessment}/publish', 'publish')->whereNumber('assessment');
        Route::post('/assessments/{assessment}/new-version', 'newVersion')->whereNumber('assessment');
        Route::get('/assessments/{assessment}/results', 'results')->whereNumber('assessment');
        Route::get('/programs/{program}/assessment-status', 'programStatus')->whereNumber('program');
    });

    Route::post('/assessments/{assessment}/items', [AssessmentItemController::class, 'store'])->whereNumber('assessment');
    Route::put('/assessment-items/{item}', [AssessmentItemController::class, 'update'])->whereNumber('item');
    Route::delete('/assessment-items/{item}', [AssessmentItemController::class, 'destroy'])->whereNumber('item');

    Route::get('/assessment-attempts/{attempt}', [AssessmentAttemptReviewController::class, 'show'])->whereNumber('attempt');
    Route::post('/assessment-attempts/{attempt}/reset', [AssessmentAttemptReviewController::class, 'reset'])->whereNumber('attempt');
});

Route::middleware(['auth:sanctum', 'role:student'])->prefix('student')->controller(StudentAssessmentController::class)->group(function () {
    Route::get('/assessment', 'index');
    Route::post('/assessment/start', 'start');
    Route::get('/attempts/{attempt}', 'show')->whereNumber('attempt');
    Route::put('/attempts/{attempt}/answers', 'answer')->whereNumber('attempt')->middleware('throttle:60,1,assessment-answers');
    Route::post('/attempts/{attempt}/submit', 'submit')->whereNumber('attempt');
    Route::get('/assessment-results', 'results');
});

// Deployment monitoring: weekly reports, hours, countersigning, completion
Route::middleware('auth:sanctum')->group(function () {
    // Student: own deployment and reports ({report}: own only, WeeklyReportPolicy::manage)
    Route::middleware('role:student')->prefix('student')->group(function () {
        Route::get('/deployment', [StudentDeploymentController::class, 'show']);
        Route::post('/reports', [StudentReportController::class, 'store']);
        Route::put('/reports/{report}', [StudentReportController::class, 'update'])->whereNumber('report')->can('manage', 'report');
        Route::post('/reports/{report}/submit', [StudentReportController::class, 'submit'])->whereNumber('report')->can('manage', 'report');
        Route::delete('/reports/{report}', [StudentReportController::class, 'destroy'])->whereNumber('report')->can('manage', 'report');

        // Revision R5: Daily Time Record on the student's own deployment ({date} = Y-m-d, upsert by date).
        $day = '\d{4}-\d{2}-\d{2}';
        Route::get('/dtr', [StudentDtrController::class, 'index'])->name('student.dtr.index');
        Route::get('/dtr/pdf', [StudentDtrController::class, 'pdf']);
        Route::put('/dtr/{date}', [StudentDtrController::class, 'update'])->where('date', $day);
        Route::delete('/dtr/{date}', [StudentDtrController::class, 'destroy'])->where('date', $day);
    });

    // Industry partner: interns at their site ({report}: own site only, WeeklyReportPolicy::review)
    Route::middleware('role:partner')->prefix('partner')->group(function () {
        Route::get('/interns', [PartnerInternController::class, 'index']);
        Route::get('/reports', [PartnerReportController::class, 'index']);
        Route::get('/reports/{report}', [PartnerReportController::class, 'show'])->whereNumber('report')->can('review', 'report');
        Route::get('/reports/{report}/close-impact', [PartnerReportController::class, 'closeImpact'])->whereNumber('report')->can('review', 'report');
        Route::post('/reports/{report}/sign', [PartnerReportController::class, 'sign'])->whereNumber('report')->can('review', 'report');
        Route::post('/reports/{report}/return', [PartnerReportController::class, 'return'])->whereNumber('report')->can('review', 'report');
        // Revision R3: counts per term and program only.
        Route::get('/hosting-history', PartnerHostingHistoryController::class);
        // Revision R5: monthly DTR (PDF). Own site only (403), active or completed only (closed → 404).
        Route::get('/interns/{deployment}/dtr/pdf', [PartnerDtrController::class, 'pdf'])->whereNumber('deployment');
        // Optional daily DTR verification (countersigned week → 409).
        Route::get('/dtr', [PartnerDtrController::class, 'index']);
        Route::post('/interns/{deployment}/dtr/verify', [PartnerDtrController::class, 'verify'])->whereNumber('deployment');
        Route::delete('/interns/{deployment}/dtr/{date}/verification', [PartnerDtrController::class, 'unverify'])
            ->whereNumber('deployment')->where('date', '\d{4}-\d{2}-\d{2}');
        Route::post('/interns/{deployment}/dtr/{date}/flag', [PartnerDtrController::class, 'flag'])
            ->whereNumber('deployment')->where('date', '\d{4}-\d{2}-\d{2}');
        // Photo check-in: the selfie behind a DTR time (own site only).
        Route::get('/check-ins/{checkIn}/photo', [CheckInController::class, 'photo'])->whereNumber('checkIn');
    });

    // Coordinator (own program) / admin (all). Withdraw: PATCH /api/placements/{deployment}/withdraw.
    Route::middleware(['school-year', 'role:admin,dean,coordinator'])->prefix('monitoring')->group(function () {
        Route::get('/summary', [MonitoringController::class, 'summary']);
        Route::get('/deployments', [MonitoringController::class, 'index']);
        Route::get('/deployments/{deployment}', [MonitoringController::class, 'show'])
            ->whereNumber('deployment')->can('view', 'deployment');
        Route::post('/deployments/{deployment}/complete', [MonitoringController::class, 'complete'])
            ->whereNumber('deployment')->can('complete', 'deployment');
        Route::get('/deployments/{deployment}/close-impact', [MonitoringController::class, 'closeImpact'])
            ->whereNumber('deployment')->can('complete', 'deployment');

        // Revision R3: reopen / close now / closing conditions; unlock a signed report.
        Route::get('/deployments/{deployment}/close-check', [MonitoringController::class, 'closeCheck'])
            ->whereNumber('deployment')->can('view', 'deployment');
        Route::post('/deployments/{deployment}/reopen', [MonitoringController::class, 'reopen'])
            ->whereNumber('deployment')->can('reopen', 'deployment');
        Route::post('/deployments/{deployment}/close-now', [MonitoringController::class, 'closeNow'])
            ->whereNumber('deployment')->can('reopen', 'deployment');
        Route::post('/reports/{report}/unlock', [MonitoringReportController::class, 'unlock'])
            ->whereNumber('report')->can('unlock', 'report');

        // Revision R5: monthly Daily Time Record (?month=YYYY-MM, default this month).
        Route::get('/deployments/{deployment}/dtr', [MonitoringDtrController::class, 'index'])
            ->whereNumber('deployment')->can('view', 'deployment');
        Route::get('/deployments/{deployment}/dtr/pdf', [MonitoringDtrController::class, 'pdf'])
            ->whereNumber('deployment')->can('view', 'deployment');
    });

    Route::put('/admin/programs/{program}/required-hours', [ProgramController::class, 'updateRequiredHours'])
        ->middleware(['school-year', 'role:admin,dean'])->whereNumber('program');
});

// Evaluations: partner rates, coordinator reviews (70/30), student sees reviewed results
Route::middleware('auth:sanctum')->group(function () {
    // Partner: interns at their own site ({deployment}: EvaluationPolicy::partnerEvaluate)
    Route::middleware('role:partner')->prefix('partner/evaluations')->controller(PartnerEvaluationController::class)->group(function () {
        $own = fn ($route) => $route->whereNumber('deployment')->whereIn('type', ['midterm', 'final'])
            ->can('partnerEvaluate', [Evaluation::class, 'deployment']);

        Route::get('/', 'index');
        $own(Route::get('/{deployment}/{type}', 'show'));
        $own(Route::put('/{deployment}/{type}', 'update'));
        $own(Route::post('/{deployment}/{type}/submit', 'submit'));
    });

    // Coordinator (own program) / admin ({evaluation}: EvaluationPolicy::review)
    Route::middleware(['school-year', 'role:admin,dean,coordinator'])->prefix('evaluations')->controller(EvaluationController::class)->group(function () {
        $scoped = fn ($route) => $route->whereNumber('evaluation')->can('review', 'evaluation');

        Route::get('/summary', 'summary');
        Route::get('/', 'index');
        $scoped(Route::get('/{evaluation}', 'show'));
        $scoped(Route::put('/{evaluation}/coordinator-rating', 'coordinatorRating'));
        $scoped(Route::get('/{evaluation}/close-impact', 'closeImpact'));
        $scoped(Route::post('/{evaluation}/review', 'review'));
        $scoped(Route::post('/{evaluation}/reopen', 'reopen'));
        $scoped(Route::post('/{evaluation}/return', 'return'));
    });

    Route::get('/admin/evaluations/export', EvaluationExportController::class)->middleware(['school-year', 'role:admin,dean']);
    Route::get('/student/evaluations', [StudentEvaluationController::class, 'index'])->middleware('role:student');
});

// The school years to choose from in the top bar.
Route::get('/school-year-options', [SchoolYearController::class, 'options'])
    ->middleware(['auth:sanctum', 'role:admin,dean,coordinator']);

// Admin, and deans for their own institute's programs (User::programScope()).
Route::middleware(['auth:sanctum', 'role:admin,dean'])->prefix('admin')->group(function () {
    // School years: the current one, past ones, and starting a new one (archives the previous year's students).
    Route::get('/school-years', [SchoolYearController::class, 'index']);
    // System-wide: deans can see the school years, only the admin starts one.
    Route::post('/school-years', [SchoolYearController::class, 'store'])->middleware('role:admin');

    Route::get('/programs', [ProgramController::class, 'managed']);

    // Temporary: only proves the role middleware works. Remove once real admin routes exist.
    Route::get('/ping', fn () => response()->json(['ok' => true]))->middleware('role:admin');

    // Institute Deans: accounts managed by the admin only.
    Route::middleware('role:admin')->controller(DeanController::class)->group(function () {
        Route::get('/institutes', 'institutes');
        Route::get('/deans', 'index');
        Route::post('/deans', 'store');
        Route::put('/deans/{dean}', 'update');
        Route::patch('/deans/{dean}/status', 'updateStatus');
        Route::delete('/deans/{dean}', 'destroy');
    });

    // {dean} / {coordinator} / {partner} resolve only users with that role (see AppServiceProvider).
    Route::controller(CoordinatorController::class)->prefix('coordinators')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/{coordinator}', 'update');
        Route::patch('/{coordinator}/status', 'updateStatus');
        Route::delete('/{coordinator}', 'destroy');
    });

    Route::controller(IndustryPartnerController::class)->prefix('partners')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/{partner}', 'update');
        Route::patch('/{partner}/status', 'updateStatus');
        Route::delete('/{partner}', 'destroy');
    });
});

// Notifications (Module 8): every role, own notifications only
Route::middleware(['auth:sanctum', 'role:admin,dean,coordinator,partner,student'])->controller(NotificationController::class)->group(function () {
    Route::get('/notifications', 'index');
    Route::get('/notifications/unread-count', 'unreadCount');
    Route::post('/notifications/read-all', 'markAllRead');
    Route::post('/notifications/{notification}/read', 'markRead')->whereUuid('notification');
    Route::get('/me/notification-preferences', 'preferences');
    Route::put('/me/notification-preferences', 'updatePreferences');
});

// Dashboards, analytics and reports (Module 9)
Route::middleware(['auth:sanctum', 'school-year', 'role:admin,dean,coordinator,partner,student'])->group(function () {
    Route::get('/terms', TermController::class);
    Route::get('/dashboard', DashboardController::class);
});
Route::middleware(['auth:sanctum', 'school-year', 'role:admin,dean,coordinator'])->group(function () {
    Route::get('/analytics/overview', [AnalyticsController::class, 'overview']);
    Route::get('/reports/{type}', ReportController::class)->whereIn('type', ['deployments', 'partners', 'programs', 'algorithms']);
});

// GIAS Assistant (Module 11): read-only chatbot, own conversations only. `assistant` limiter:
// gias.assistant.rate_per_minute messages per user (AppServiceProvider).
Route::middleware(['auth:sanctum', 'role:admin,dean,coordinator,partner,student'])->prefix('assistant')->controller(AssistantController::class)->group(function () {
    Route::post('/messages', 'send')->middleware('throttle:assistant');
    Route::get('/conversations', 'index');
    Route::get('/conversations/{conversation}', 'show')->whereNumber('conversation');
    Route::delete('/conversations/{conversation}', 'destroy')->whereNumber('conversation');
});
Route::get('/admin/assistant/usage', AdminAssistantUsageController::class)->middleware(['auth:sanctum', 'role:admin,dean']);

// Photo check-in: face enrolment (consent is optional). Reviewers are scoped in FaceEnrolmentService
// (UserPolicy::manageStudent): admin = any student, dean = own institute, coordinator = own program.
Route::middleware('auth:sanctum')->controller(FaceEnrolmentController::class)->group(function () {
    Route::middleware('role:student')->prefix('student/face-enrolment')->group(function () {
        Route::get('/', 'summary');
        Route::post('/', 'submit')->middleware('throttle:10,1,face-enrolment');
        Route::delete('/', 'withdraw');
    });

    Route::middleware('role:admin,dean,coordinator')->prefix('face-enrolments')->group(function () {
        Route::get('/', 'queue');
        Route::post('/{faceEnrolment}/approve', 'approve')->whereNumber('faceEnrolment');
        Route::post('/{faceEnrolment}/return', 'return')->whereNumber('faceEnrolment');
    });

    Route::get('/face-enrolments/{faceEnrolment}/photo', 'photo')
        ->whereNumber('faceEnrolment')
        ->middleware('role:admin,dean,coordinator,student');
});

// Photo check-in (attendance) for today's DTR slots. Students with an approved face enrolment only.
Route::middleware(['auth:sanctum', 'role:student'])->prefix('student/check-ins')->controller(CheckInController::class)->group(function () {
    Route::get('/today', 'today');
    Route::post('/challenge', 'challenge')->middleware('throttle:20,1,check-in-challenge');
    Route::post('/', 'attempt')->middleware('throttle:20,1,check-in');
});
