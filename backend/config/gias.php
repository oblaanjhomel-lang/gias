<?php

/*
| GIAS application settings.
*/

return [

    // Shown as the "DNSC" marker on every map.
    'campus' => [
        'name' => 'DNSC Main Campus',
        'lat' => (float) env('CAMPUS_LAT', 7.2790),
        'lng' => (float) env('CAMPUS_LNG', 125.6620),
    ],

    // Davao Region bounding box (WGS84 / SRID 4326). The single source for geocoding
    // (Nominatim viewbox), pin validation and the map's initial view.
    'region_bounds' => [
        'min_lat' => 5.5,
        'max_lat' => 8.0,
        'min_lng' => 125.0,
        'max_lng' => 126.6,
    ],

    // Sign-in attempts allowed per minute from one IP. Raised only for the Playwright runs,
    // which sign in every test account from the same machine.
    'login_attempts_per_minute' => (int) env('LOGIN_ATTEMPTS_PER_MINUTE', 5),

    // Self-registrations (student and partner together) allowed per minute from one IP. Raised
    // only for the Playwright runs, which register several accounts from the same machine.
    'registrations_per_minute' => (int) env('REGISTRATIONS_PER_MINUTE', 3),

    // Date-only rules (which weeks have started, overdue) use the local calendar day.
    // Timestamps stay in the app timezone (UTC).
    'local_timezone' => env('GIAS_LOCAL_TIMEZONE', 'Asia/Manila'),

    // Deployment monitoring: an active deployment is overdue when its latest submitted or
    // signed report (or, with none, its start date) is MORE than this many days old.
    'monitoring' => [
        'overdue_days' => 14,
    ],

    // Revision R5: Daily Time Record. Minutes above the cap answer 422. An entry logged more than
    // late_entry_days after its date is flagged "Late entry" (informational, never blocked).
    'dtr' => [
        'max_minutes_per_day' => 720,
        'late_entry_days' => 3,
    ],

    // Photo check-in: face enrolment. The template is the face descriptor computed in the browser
    // (@vladmandic/human, faceres model: 1024 numbers). consent_version names the consent text the
    // student agreed to (frontend FaceConsent.vue); change both together.
    'face' => [
        'embedding_length' => 1024,
        'consent_version' => '2026-12-15',
        'photo_max_kb' => 2048,
        // Similarity (0–1, Human's formula, see CheckInService::similarity) at or above which the
        // check-in face matches the enrolled one.
        'match_threshold' => 0.5,
    ],

    // Photo check-in (attendance). Retries are allowed for window_minutes from a slot's first
    // attempt; a liveness prompt token is valid for challenge_seconds.
    'check_in' => [
        'window_minutes' => 5,
        'challenge_seconds' => 120,
        // Check-in photos are deleted this many days after the deployment closes (or is
        // withdrawn); the times and statuses stay (gias:purge-check-in-photos, daily).
        'photo_retention_days' => 90,
    ],

    // Intern evaluations (Industry Partner rates, OJT Coordinator reviews).
    'evaluation' => [
        // Ordered. Keys are stored in evaluations.ratings; labels are snapshotted at submit.
        'criteria' => [
            'quality' => 'Quality of work',
            'technical' => 'Technical competence',
            'attendance' => 'Attendance & punctuality',
            'initiative' => 'Initiative',
            'communication' => 'Communication',
            'teamwork' => 'Teamwork & conduct',
        ],
        'scale' => [
            1 => 'Poor',
            2 => 'Fair',
            3 => 'Satisfactory',
            4 => 'Very satisfactory',
            5 => 'Outstanding',
        ],
        // Descriptor for an average: the first band whose minimum it reaches.
        'descriptor_bands' => [
            ['min' => 4.50, 'label' => 'Outstanding'],
            ['min' => 3.50, 'label' => 'Very satisfactory'],
            ['min' => 2.50, 'label' => 'Satisfactory'],
            ['min' => 1.50, 'label' => 'Fair'],
            ['min' => 0, 'label' => 'Poor'],
        ],
        // final_rating = round(partner × partner_mean + coordinator × coordinator_rating, 2)
        'weights' => [
            'partner' => 0.70,
            'coordinator' => 0.30,
        ],
        'coordinator_criterion' => 'OJT requirements, weekly reports and documentation',
        // A type opens once SIGNED hours reach this percent of the program's required_ojt_hours.
        'opens_at_percent' => [
            'midterm' => 50,
            'final' => 90,
        ],
        // Completing a deployment (without an admin force) needs a REVIEWED final evaluation.
        'require_final_for_completion' => true,
    ],

    // Academic terms (month-day, inclusive), in academic-year order. The AY starts with the
    // first term: Aug 2026 – Jul 2027 is "AY 2026–2027". A deployment belongs to the term of
    // its start_date.
    'terms' => [
        1 => ['label' => '1st Semester', 'start' => '08-01', 'end' => '12-31'],
        2 => ['label' => '2nd Semester', 'start' => '01-01', 'end' => '05-31'],
        3 => ['label' => 'Midyear', 'start' => '06-01', 'end' => '07-31'],
    ],

    // Default "service radius" for the coverage figure and map circles.
    'coverage_radius_km' => 25,

    /*
    | Fuzzy logic recommender (read-only in the UI). Triangles are [a, b, c] for tri(x, a, b, c):
    | a == b is a left shoulder (1 up to b), b == c is a right shoulder (1 from b on).
    | Mamdani: rule strength = min, clip each output set, aggregate with max,
    | centroid sampled at the integers 0..100, result ÷ 100.
    */
    'fuzzy' => [
        'inputs' => [
            'fit' => [
                'low' => [0, 0, 50],
                'medium' => [25, 50, 75],
                'high' => [50, 100, 100],
            ],
            'distance_km' => [
                'near' => [0, 0, 30],
                'mid' => [15, 40, 65],
                'far' => [50, 120, 120], // ≥ 120 km is fully "far"
            ],
        ],
        // Used when the home or partner location is missing (treated as far).
        'missing_distance_km' => 120,
        'output' => [
            'poor' => [0, 0, 40],
            'fair' => [20, 45, 70],
            'good' => [50, 70, 90],
            'excellent' => [75, 100, 100],
        ],
        'rules' => [
            ['fit' => 'high', 'distance' => 'near', 'then' => 'excellent'],
            ['fit' => 'high', 'distance' => 'mid', 'then' => 'good'],
            ['fit' => 'high', 'distance' => 'far', 'then' => 'fair'],
            ['fit' => 'medium', 'distance' => 'near', 'then' => 'good'],
            ['fit' => 'medium', 'distance' => 'mid', 'then' => 'fair'],
            ['fit' => 'medium', 'distance' => 'far', 'then' => 'poor'],
            ['fit' => 'low', 'distance' => 'any', 'then' => 'poor'],
        ],
    ],

    // Module 5R skills test defaults and limits.
    'assessments' => [
        'bands' => ['beginner_min' => 40, 'intermediate_min' => 60, 'advanced_min' => 80],
        'skills_min_items' => 10,
        'items_per_skill' => 2,
    ],

    // When true, a program's placement method (skills / random draw) can't change while the program
    // has active placements, so it only changes between terms. Off for now: coordinators can
    // switch at any time, and existing placements are kept as they are.
    'lock_placement_method' => (bool) env('GIAS_LOCK_PLACEMENT_METHOD', false),

    // Revision R2: a partner's "fit from assessed students" counts students whose WSM score for
    // that partner is at least this (0–1).
    'partner_fit_threshold' => (float) env('GIAS_PARTNER_FIT_THRESHOLD', 0.60),

    /*
    | Module 11: GIAS Assistant (read-only chatbot). The API key, version and model live in
    | config/services.php ('anthropic'); the key never leaves the backend.
    */
    'assistant' => [
        'enabled' => (bool) env('ASSISTANT_ENABLED', true),
        'max_tokens' => 1024,
        // Chat answers: low effort keeps adaptive thinking short within max_tokens.
        'effort' => 'low',
        'max_tool_rounds' => 4,
        'history_messages' => 10, // text turns only
        'max_input_chars' => 1000,
        'rate_per_minute' => 10,
        'daily_messages_per_user' => 100,
        'request_timeout' => 30, // seconds
        'retention_days' => 90,
        'max_rows' => 20, // per tool result
    ],

];
