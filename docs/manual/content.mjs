/**
 * The text of the four GIAS user manuals. Block types:
 *   { h1 } section · { h2 } subsection · { p } paragraph · { steps: [] } numbered list
 *   { bullets: [] } · { note, label? } call-out · { fig, caption } screenshot (screenshots/<fig>.png)
 * **text** is bold (button and field names).
 */

const EDITION = 'December 2026 edition'

/** Shared: signing in and the parts of the screen every role has. */
const signIn = (homeName) => [
  { h2: 'Signing in' },
  {
    steps: [
      'Open GIAS in your web browser.',
      'Enter your **Email** and **Password**.',
      'Tick **Keep me signed in** only on a computer or phone that is yours.',
      `Choose **Sign in**. GIAS opens your ${homeName}.`,
    ],
  },
  { fig: 'common/sign-in', caption: 'The sign-in page.' },
]

const screenLayout = (sidebar) => [
  { h2: 'Finding your way around' },
  { p: 'Every page has the same frame:' },
  {
    bullets: [
      `**The green side bar** on the left lists your pages: ${sidebar}. The page you are on is highlighted.`,
      '**The top bar** shows the current academic year and semester, the page name, the notification bell, your name and role, and **Sign out**.',
      '**The round green button** at the bottom right opens the GIAS Assistant.',
    ],
  },
]

const notifications = (examples) => [
  { p: `The bell in the top bar shows a red number when you have unread notifications, for example ${examples}.` },
  {
    bullets: [
      'Choose the bell to open the list. **All** shows everything; **Unread** shows only what you haven’t opened.',
      'Choose a notification’s link (for example **Open my deployment →**) to go straight to the page it is about.',
      '**Mark all as read** clears the red number. **View all** opens the full list.',
      'Tick **Also email these to …** to receive the same notifications by email.',
    ],
  },
]

const assistant = (examples) => [
  {
    p: 'The GIAS Assistant answers questions about your own GIAS records and about how GIAS works. Choose the round green button at the bottom right of any page, type a question and choose **Send**.',
  },
  { p: `Questions it can help with: ${examples}` },
  {
    bullets: [
      'Answers come from your GIAS records and can be wrong. Check anything important on the page itself; the answer often links to it.',
      'The assistant can’t change anything. To submit, sign or approve something, use the page.',
      '**New chat** starts over. **History** lists your earlier chats; you can reopen or delete them.',
    ],
  },
]

// ---------------------------------------------------------------------------------------------
// Student
// ---------------------------------------------------------------------------------------------

const student = {
  audience: 'Students',
  edition: EDITION,
  blocks: [
    { h1: 'About GIAS' },
    {
      p: 'GIAS is DNSC’s system for On-the-Job Training (OJT). In GIAS you take your program’s skills assessment, see Industry Partners near you, keep your Daily Time Record (DTR), submit weekly reports, and see your evaluation.',
    },
    { p: 'Your OJT goes through these stages:' },
    {
      steps: [
        'You register, and your program’s OJT Coordinator approves your account.',
        'You take your program’s skills assessment.',
        'Your OJT Coordinator places you with an Industry Partner. GIAS suggests partners, but the coordinator decides.',
        'During your OJT you log your arrival and departure times every day and submit a weekly report.',
        'Your on-site supervisor countersigns your reports. Only countersigned hours count toward your required hours.',
        'Your supervisor evaluates you at midterm and at the end, and your coordinator reviews the evaluation.',
        'When your signed hours meet your program’s requirement and your final evaluation is reviewed, your coordinator completes your OJT.',
      ],
    },

    { h1: 'Getting started' },
    { h2: 'Registering' },
    {
      steps: [
        'On the sign-in page, choose **Register as a student**.',
        'Under **Account**, enter your full name and email, then choose a password (at least 8 characters, with letters and numbers) and type it again.',
        'Under **Academic**, enter your student number and choose your **Program** and **Year level**.',
        'Under **Home address**, enter your street or barangay, city or municipality, province, and contact number. GIAS uses your home address to suggest Industry Partners near you.',
        'Choose **Submit registration**.',
      ],
    },
    { fig: 'student/01-register', caption: 'The student registration form, filled in.' },
    { fig: 'student/02-registration-received', caption: 'Registration received.' },
    {
      note: 'You can’t sign in until your program’s OJT Coordinator approves your registration. If you try, GIAS says “Your account is awaiting approval.” You get an email once it has been reviewed. If the coordinator returns it, the email tells you what to fix.',
    },
    ...signIn('dashboard'),
    ...screenLayout('Dashboard, Find a partner, Assessments, My deployment and My evaluation'),
    { h2: 'Your dashboard' },
    {
      p: 'The dashboard shows where you are at a glance: hours signed against your requirement, your deployment status, the estimated weeks remaining, and your last report. **My placement** lists your Industry Partner, supervisor, OJT Coordinator, start date and next report. **Your next steps** tells you what to do next; choose it to go there.',
    },
    { fig: 'student/03-dashboard', caption: 'A student’s dashboard during OJT.' },

    { h1: 'Taking the skills assessment' },
    {
      p: 'Your program’s skills assessment measures your level in each of your program’s skills. Your coordinator can only recommend and place you after you submit it, so take it as soon as your account is approved.',
    },
    {
      steps: [
        'Choose **Assessments** in the side bar. The card shows the status of your assessment.',
        'Choose **Start**. Read the rules: how many questions there are, whether there is a time limit, and that you get one attempt only.',
        'Choose **Start** again to begin.',
      ],
    },
    { fig: 'student/04-assessments', caption: 'The assessment card before you start.' },
    { fig: 'student/05-assessment-rules', caption: 'The rules you see before starting.' },
    { h2: 'Answering the questions' },
    {
      bullets: [
        'Choose an answer. It is saved straight away (“✓ Saved” appears at the top).',
        'Use **Next →** and **← Previous**, or choose a number in the **Questions** grid to jump to any question. Answered questions are highlighted in the grid.',
        'You can leave and come back: choose **Assessments**, then **Resume**. GIAS opens the first question you haven’t answered.',
        'If the test has a time limit, a timer shows the minutes left. It keeps running even if you close the page. When time is up, your saved answers are submitted automatically.',
      ],
    },
    { fig: 'student/06-assessment-question', caption: 'Answering a question. The timer is at the top right.' },
    { h2: 'Submitting and seeing your results' },
    {
      steps: [
        'Choose **Submit**. If some questions are unanswered, GIAS tells you how many. Unanswered questions count as wrong.',
        'Choose **Submit** in the confirmation to finish. You can’t change your answers afterwards.',
        'Your results open: your overall score and your level in each skill (None, Beginner, Intermediate or Advanced). To see them later, choose **Assessments**, then **View results**.',
      ],
    },
    { fig: 'student/07-assessment-results', caption: 'Assessment results: a level for each skill.' },
    {
      note: 'You won’t see the correct answers, only your levels. These levels are what the placement recommendations use. If your attempt needs to be redone, only your OJT Coordinator can reset it.',
    },

    { h1: 'Finding partners near you' },
    {
      p: 'Choose **Find a partner** to see approved Industry Partners on a map of the Davao Region. Your home is marked with a house icon, and DNSC with its label.',
    },
    {
      bullets: [
        '**Nearest with open slots** lists the ten closest partners that still have room, nearest first, with the distance from your home and their open slots.',
        'Choose a partner in the list to show it on the map. Choose a marker to see its details.',
        'Use **+** and **−** (or your mouse wheel) to zoom, and drag the map to move around.',
      ],
    },
    { fig: 'student/08-find-a-partner', caption: 'Find a partner: the nearest partners with open slots.' },
    {
      note: 'The map shows where partners are; it doesn’t place you. Your OJT Coordinator decides your placement. If GIAS couldn’t locate your home address, the page says so: ask your OJT Coordinator to update it.',
    },

    { h1: 'Your deployment' },
    {
      p: 'Once you are placed, **My deployment** shows your host company and its address, your on-site supervisor, your OJT Coordinator, your start date and your progress. The progress bar counts only hours your supervisor has countersigned; “awaiting signature” shows hours submitted but not yet signed.',
    },
    { fig: 'student/09-deployment', caption: 'My deployment, with the list of weekly reports.' },
    {
      note: 'If you haven’t submitted a report for more than 14 days, your deployment shows as **Overdue** and a reminder appears. Submit your missing weeks.',
      label: 'Overdue',
    },

    { h2: 'Logging your Daily Time Record (DTR)' },
    {
      steps: [
        'On **My deployment**, choose the **Daily Time Record** tab. It opens on the current week.',
        'On the day’s row, enter your morning arrival (**AM IN**) and departure (**AM OUT**), and your afternoon arrival (**PM IN**) and departure (**PM OUT**).',
        'Add a remark if you need one (for example “Holiday”), then choose **Save** on that row. GIAS works out the day’s hours.',
        'Use **‹ Previous**, **Today** and **Next ›** to move between weeks, or **Month** to see a whole month.',
      ],
    },
    { fig: 'student/10-dtr', caption: 'The week view of the Daily Time Record, with today logged.' },
    {
      bullets: [
        'Fill a whole pair (arrival and departure) or leave it empty; a half day is fine. A day can have at most 12 hours.',
        'You can’t log future days or days before your deployment started.',
        'Days logged more than 3 days late are marked **Late entry** for your supervisor, but they are still accepted.',
        'The **Month** view lets you download your DTR as a PDF (Civil Service Form 48 style).',
        'Your supervisor may check days as you log them. A **Verified** day is locked; ask your supervisor to undo it if it needs a change. A **Flagged** day shows your supervisor’s note: fix the times and save the day again. You can’t submit a week while one of its days is flagged.',
      ],
    },

    { h2: 'Writing and submitting a weekly report' },
    {
      steps: [
        'Log the week’s days in your DTR first. A week’s hours are the total of its DTR entries.',
        'Choose the **Weekly reports** tab. Choose **Edit** on the week’s row, or **New weekly report**.',
        'Check the Daily Time Record summary at the top. If something is wrong, choose **Edit DTR**.',
        'Describe your **Tasks** (at least 20 characters) and, if you like, your **Learnings**.',
        'Choose **Save draft** to finish later, or **Submit for signature**, then **Yes, submit**.',
      ],
    },
    { fig: 'student/11-weekly-report', caption: 'A weekly report ready to submit.' },
    {
      bullets: [
        'You need at least one DTR entry in the week to submit its report. There is one report per week, and a week can have at most 60 hours.',
        'Once submitted, the week’s DTR is locked while your supervisor reviews it.',
        'If your supervisor **returns** the report, their note appears in the list and in the report. Fix the DTR or the report and submit it again.',
        'When your supervisor **countersigns** it, the week’s hours count toward your requirement and its DTR is final.',
      ],
    },

    { h1: 'Notifications' },
    ...notifications('when your supervisor signs or returns a report, flags a DTR day, or when your evaluation is released'),
    { fig: 'student/12-notifications', caption: 'The notification list.' },

    { h1: 'Your evaluation' },
    {
      p: 'Your supervisor evaluates you on six criteria, from 1 (Poor) to 5 (Outstanding): a midterm evaluation once you reach 50% of your required hours, and a final one at 90%. Your OJT Coordinator reviews each one before you can see it.',
    },
    {
      p: 'Choose **My evaluation** to see your reviewed evaluations. Your final OJT rating is 70% your supervisor’s average plus 30% your coordinator’s rating, and appears once the final evaluation is reviewed.',
    },
    { fig: 'student/13-evaluation', caption: 'My evaluation: the midterm is reviewed; the final is not yet available.' },

    { h1: 'Asking the GIAS Assistant' },
    ...assistant('“How many hours have I signed so far?”, “When is my next report due?”, “How do I fix a returned report?”'),
    { fig: 'student/14-assistant', caption: 'The GIAS Assistant answering from the student’s own records.' },

    { h1: 'Rules in plain words' },
    {
      bullets: [
        '**One attempt.** You get one attempt at the skills assessment. Only your OJT Coordinator can reset it, with a reason.',
        '**Submit before placement.** You can’t be recommended or placed until you have submitted the skills assessment.',
        '**Your coordinator places you.** Recommendations only suggest partners; your OJT Coordinator makes the placement.',
        '**Only countersigned hours count.** Drafts and submitted reports don’t count yet.',
        '**One report per week.** Weeks start on your deployment’s start date. You can only report on weeks that have started.',
        '**Completing your OJT.** Your coordinator marks your deployment completed once your signed hours meet your program’s requirement and your final evaluation is reviewed.',
        '**Closing.** A completed deployment closes automatically when your signed hours meet the requirement, no report is waiting for a signature, and your final evaluation is reviewed. Your records stay available to you, read-only.',
        '**Reopening.** Only your OJT Coordinator or an Admin can reopen a closed deployment, for corrections. While it is reopened you may fix and resubmit a report that was returned or unlocked for correction.',
      ],
    },
  ],
}

// ---------------------------------------------------------------------------------------------
// Industry Partner
// ---------------------------------------------------------------------------------------------

const partner = {
  audience: 'Industry Partners',
  edition: EDITION,
  blocks: [
    { h1: 'About GIAS' },
    {
      p: 'GIAS is how Davao del Norte State College (DNSC) coordinates On-the-Job Training (OJT) with Industry Partners. In GIAS you tell DNSC which programs you take interns from and the skills you need, countersign your interns’ weekly reports, and evaluate them.',
    },
    {
      p: 'DNSC’s OJT Coordinators place interns with you. GIAS uses your needs, your open slots and your location to recommend you to the right students, but you don’t choose students yourself.',
    },

    { h1: 'Getting started' },
    { h2: 'Registering your company' },
    {
      steps: [
        'On the sign-in page, choose **Register your company**.',
        'Enter the company name, contact person, email and contact number.',
        'Enter your address (street or barangay, city or municipality, province). GIAS uses it to place your company on the map.',
        'Enter how many **Intern slots** you can offer, and choose a password.',
        'Under documents, choose **Add a PDF** for each supporting document (for example your SEC / DTI registration, business permit or MOA draft) and choose its document type.',
        'Choose **Submit registration**.',
      ],
    },
    { fig: 'partner/01-register', caption: 'Registering a company.' },
    {
      note: 'A DNSC Admin reviews your registration. You can sign in once it is approved, and you get an email when it has been reviewed. If it is returned, the email says what to fix.',
    },
    ...signIn('dashboard'),
    ...screenLayout('Dashboard, Our site on map, Programs & skills, Our interns and Evaluate interns'),
    { h2: 'Your dashboard' },
    {
      p: 'The dashboard shows how many interns you host, reports waiting for your signature, evaluations that are open, and the programs you serve. **Interns at our site** lists your interns’ signed hours and last report. **Needs your action** takes you straight to reports to sign and evaluations to complete. **Hosting history** counts your interns per term and program.',
    },
    { fig: 'partner/02-dashboard', caption: 'An Industry Partner’s dashboard.' },

    { h1: 'Checking your location on the map' },
    {
      p: 'Students and coordinators see your company on the GIAS map, and distance is part of how GIAS recommends you. Choose **Our site on map** to check your pin.',
    },
    {
      steps: [
        'If the pin isn’t on your entrance, choose **Fix my pin** (or **Place my pin** if you have none yet).',
        'Drag your marker to the right spot.',
        'Choose **Save** to keep it, or **Undo** to put it back.',
      ],
    },
    { fig: 'partner/03-site-on-map', caption: 'Our site on map.' },

    { h1: 'Programs, skills and open slots' },
    { h2: 'Programs you accept' },
    {
      steps: [
        'Choose **Programs & skills**.',
        'Under **Programs we accept interns from**, tick each program you take interns from.',
        'Choose **Save programs**.',
      ],
    },
    { fig: 'partner/04-programs', caption: 'Choosing the programs you take interns from.' },
    {
      p: '**Open intern slots** shows how many places you still have, shared by all programs. **Fit from assessed students** shows, per program, how many unplaced students who have taken the skills assessment fit your needs. It shows counts only: you learn an intern’s name only after an OJT Coordinator places them with you.',
    },
    { h2: 'Skills you need' },
    {
      steps: [
        'Scroll to **Skills we need**. There is a group for each program you accept.',
        'Choose a skill to cycle it through **not needed → preferred → required**.',
        'Choose **Save skills**.',
      ],
    },
    { fig: 'partner/05-skills', caption: 'Marking the skills you need for a program.' },

    { h1: 'Your interns and their weekly reports' },
    {
      p: 'Choose **Our interns**. The tabs sort your interns’ weekly reports: **To sign**, **Signed** and **Returned**.',
    },
    { fig: 'partner/06-interns', caption: 'Our interns: reports to sign and daily time records.' },
    { h2: 'Countersigning or returning a weekly report' },
    {
      steps: [
        'Under **To sign**, choose **Review** on a report.',
        'Check the week’s Daily Time Record (arrival and departure times per day; late entries are marked), the tasks and the learnings. **Download DTR (PDF)** saves the intern’s monthly DTR.',
        'Choose **Countersign** if it is correct.',
        'Otherwise choose **Return** and tell the intern what to fix (at least 10 characters). The intern corrects it and submits it again.',
      ],
    },
    { fig: 'partner/07-review-report', caption: 'Reviewing an intern’s weekly report.' },
    {
      note: 'Only countersigned hours count toward an intern’s required hours. If signing (or returning) would complete the intern’s OJT, GIAS shows a notice first and the button reads **Countersign and close**.',
    },
    { h2: 'Checking DTR days as they are logged (optional)' },
    {
      p: '**Daily time records** lists every day your interns have logged in weeks you haven’t countersigned yet.',
    },
    {
      bullets: [
        '**Verify** confirms a day and locks it for the intern. **Verify all** confirms all of an intern’s listed days. **Undo** unlocks a day that needs a correction.',
        '**Flag** asks the intern to fix a day; add a note (at least 5 characters). The intern can’t submit that week until they fix the day or you verify it.',
        'You don’t have to check days one by one: countersigning the weekly report confirms all of its days.',
      ],
    },
    { fig: 'partner/08-daily-time-records', caption: 'Daily time records waiting to be verified.' },

    { h1: 'Evaluating interns' },
    {
      p: 'Each intern has a midterm evaluation, which opens at 50% of their required hours, and a final evaluation, which opens at 90%. **Evaluate interns** lists your interns with the status of both.',
    },
    {
      steps: [
        'Choose **Evaluate interns**, then choose an intern in the list. Wait until their evaluation has loaded.',
        'Choose the **Midterm** or **Final** tab.',
        'Rate each of the six criteria from 1 (Poor) to 5 (Outstanding), and add a comment for the intern and coordinator. Your ratings are saved as a draft as you go.',
        'Choose **Submit evaluation**, then confirm.',
      ],
    },
    { fig: 'partner/09-evaluate', caption: 'Rating an intern’s final evaluation.' },
    {
      p: 'The intern’s OJT Coordinator reviews your evaluation and adds their own rating before the intern sees it. If they return it to you with a note, edit it and submit it again. The final rating is 70% your average plus 30% the coordinator’s rating.',
    },

    { h1: 'Notifications and the GIAS Assistant' },
    { h2: 'Notifications' },
    ...notifications('when the coordinator returns an evaluation to you or an intern’s OJT closes'),
    { h2: 'The GIAS Assistant' },
    ...assistant('“Which reports are waiting for my signature?”, “When does my intern’s final evaluation open?”, “How do I return a report?”'),

    { h1: 'Rules in plain words' },
    {
      bullets: [
        '**Your interns only.** You see interns placed with you while their deployment is active or completed.',
        '**Closed means gone from your account.** When an intern’s OJT closes, their records leave your account and you are notified. If a coordinator reopens it for corrections, you can see it again until it closes.',
        '**Names after placement only.** You learn an intern’s name only after an OJT Coordinator places them with you.',
        '**No assessment results.** You never see students’ assessment scores, levels or answers.',
        '**The coordinator places interns.** Your needs and slots inform the recommendations; you don’t choose students.',
        '**Only countersigned hours count** toward an intern’s required hours.',
        '**Unlocked reports.** If a coordinator unlocks a signed report for correction, the intern resubmits it and it needs your signature again.',
      ],
    },
  ],
}

// ---------------------------------------------------------------------------------------------
// OJT Coordinator
// ---------------------------------------------------------------------------------------------

const coordinator = {
  audience: 'OJT Coordinators',
  edition: EDITION,
  blocks: [
    { h1: 'About GIAS' },
    {
      p: 'GIAS is DNSC’s system for On-the-Job Training. As an OJT Coordinator you manage the students of your own program: you approve their accounts, run their skills assessment, place them with Industry Partners, monitor their hours and reports, and review their evaluations. You only see your own program.',
    },

    { h1: 'Getting started' },
    {
      p: 'Coordinator accounts are created by a DNSC Admin. You get an email with a link to set your password; after that you sign in with your DNSC email.',
    },
    ...signIn('dashboard'),
    ...screenLayout('Dashboard, Student approvals, GIS map, Recommendations, Assessments, Intern monitoring, Evaluations and Analytics'),
    { h2: 'Your dashboard' },
    {
      p: 'The dashboard shows your interns, students waiting for approval, open partner slots, students not yet assessed, and overdue reports. **My interns by host establishment** groups your interns by partner. **Needs your action** links to approvals, overdue reports, unplaced students and evaluations to review.',
    },
    { fig: 'coordinator/01-dashboard', caption: 'An OJT Coordinator’s dashboard.' },

    { h1: 'Approving student registrations' },
    {
      steps: [
        'Choose **Student approvals**. **Pending** lists new registrations for your program; use the search box to find a student by name, email or student number.',
        'Check the student’s details.',
        'Choose **Approve**. The student can sign in straight away.',
        'Or choose **Return** and give the reason, so the student can fix their registration. Returned registrations are listed under **Returned**.',
      ],
    },
    { fig: 'coordinator/02-student-approvals', caption: 'A student registration waiting for approval.' },

    { h1: 'Running the skills assessment' },
    {
      p: 'Each student’s skill levels come only from your program’s skills assessment, and a student must submit it before they can be recommended or placed. **Assessments** has three tabs: **Skills test**, **Program skills** and **Results**.',
    },
    { h2: 'Program skills' },
    { p: 'In **Program skills**, add the skills your program measures, or deactivate ones you no longer use.' },
    { h2: 'Building and publishing the test' },
    {
      steps: [
        'In **Skills test**, set the title, instructions, an optional time limit, and the level bands (the percentage correct per skill for Beginner, Intermediate and Advanced).',
        'Add questions. Each has 2 to 6 options, exactly one correct answer, and is tied to a skill. The test needs at least 10 questions and at least 2 per active skill.',
        'Choose **Check & publish**. It lists every rule that still fails.',
        'When everything passes, publish it. Students are notified.',
      ],
    },
    { fig: 'coordinator/07-assessments', caption: 'The skills test. This version has attempts, so it is locked.' },
    {
      note: 'Once a student has started a version, it is locked. To change the test, choose **Create new version**; publishing the new version archives the old one.',
    },
    { h2: 'Results and resetting an attempt' },
    {
      p: '**Results** lists your students’ attempts. Open an attempt to see the student’s answers. If a student needs to take the test again, choose **Reset** and give a reason (10–500 characters); the student sees the reason and can start again.',
    },
    { fig: 'coordinator/08-assessment-results', caption: 'Assessment results for the program.' },

    { h1: 'Placing students' },
    {
      p: '**Recommendations** ranks the Industry Partners that accept your program for each assessed student, by comparing the student’s skill levels with each partner’s needs, distance and open slots. Partners with no open slots are left out. The recommendations are advice; you decide.',
    },
    {
      steps: [
        'Choose **Recommendations**, then a student under **Students awaiting placement**.',
        'Choose an algorithm: **Cosine similarity**, **Weighted sum (WSM)** or **Fuzzy logic**. **Why this score** explains the selected partner’s score.',
        'Choose **Compare all three** to see the three rankings side by side, and rate how useful each one was.',
        'Choose **Place here** on a partner, check the start date, and choose **Confirm**. The student and the partner are notified.',
      ],
    },
    { fig: 'coordinator/04-recommendations', caption: 'Recommendations for one student, with the score explained.' },
    { fig: 'coordinator/05-compare', caption: 'Comparing the three algorithms.' },
    { fig: 'coordinator/06-place', caption: 'Confirming a placement.' },
    {
      bullets: [
        '**Draft placements for all** proposes a partner for every unplaced student with the selected algorithm, without going over any partner’s slots. Nothing is saved until you confirm.',
        'To undo a placement, open the intern in **Intern monitoring** and choose **Withdraw placement**.',
      ],
    },
    { h2: 'The GIS map' },
    {
      p: '**GIS map** shows the partners, their open slots and where your interns are. Filter by program, province and how full partners are, and turn on **Show service radius** to see which students are within reach of a partner with open slots.',
    },
    { fig: 'coordinator/03-map', caption: 'The GIS map.' },

    { h1: 'Monitoring interns' },
    {
      p: '**Intern monitoring** lists every deployment in your program with hours, last report and status. Use the tabs (**All**, **Active**, **Overdue**, **Completed**, **Closed**, **Withdrawn**) and the search box to narrow the list. An intern is **Overdue** when they have no submitted or signed report for more than 14 days.',
    },
    { fig: 'coordinator/09-monitoring', caption: 'Intern monitoring.' },
    { h2: 'One intern’s deployment' },
    {
      p: 'Choose an intern to open their deployment. **Overview** shows the host, supervisor, progress and weekly reports. **DTR** shows a month of the intern’s Daily Time Record, with late entries and the days the partner verified or flagged, and lets you download it as a PDF.',
    },
    { fig: 'coordinator/10-deployment', caption: 'An intern’s deployment.' },
    { fig: 'coordinator/11-deployment-dtr', caption: 'The intern’s Daily Time Record for the month.' },
    { h2: 'Completing, closing and reopening' },
    {
      bullets: [
        '**Mark completed** is available when the intern’s signed hours meet the requirement and the final evaluation is reviewed. GIAS warns you if completing also closes the deployment.',
        'A deployment **closes** automatically when it is completed, signed hours meet the requirement, no report awaits a signature, and the final evaluation is reviewed. The partner then loses access; you, the Admin and the student keep it.',
        'To correct a closed deployment, choose **Reopen deployment** and give a reason (10–500 characters). The partner can see the intern again until it closes, and Admins are notified.',
        'On a reopened deployment, **Unlock for correction** lets the intern fix a signed weekly report; the partner signs it again. The **Closing conditions** checklist shows what’s still missing, and **Close now** works when every condition holds.',
      ],
    },

    { h1: 'Reviewing evaluations' },
    {
      steps: [
        'Choose **Evaluations**. Choose **Midterm** or **Final** and a status to filter the list.',
        'Choose an intern. You see the partner’s ratings and comment.',
        'Rate **OJT requirements, weekly reports and documentation** from 1 to 5, and add a note if you like (the student doesn’t see it). The final rating is worked out as 70% the partner’s average plus 30% your rating.',
        'Choose **Mark as reviewed** to release it to the student, or **Return to partner** with a note saying what to change.',
      ],
    },
    { fig: 'coordinator/12-review-evaluation', caption: 'Reviewing a partner’s final evaluation.' },
    {
      note: 'GIAS warns you if reviewing a final evaluation closes the deployment. A reviewed evaluation can be reopened, but not after the deployment is completed.',
    },

    { h1: 'Analytics' },
    {
      p: '**Analytics** shows placement, hours, evaluation and algorithm figures for your program, filtered by term. Charts have a **View as table** option.',
    },
    { fig: 'coordinator/13-analytics', caption: 'Program analytics.' },

    { h1: 'Notifications and the GIAS Assistant' },
    { h2: 'Notifications' },
    ...notifications('when a student registers for your program or a partner submits an evaluation'),
    { h2: 'The GIAS Assistant' },
    ...assistant('“Which of my interns are overdue?”, “Who hasn’t taken the skills assessment?”, “How do I reopen a deployment?”'),

    { h1: 'Rules in plain words' },
    {
      bullets: [
        '**Own program only.** You can’t see or act on other programs’ students.',
        '**One assessment attempt.** Each student gets one attempt; only you (or an Admin) can reset it, with a reason.',
        '**Skills assessment before placement.** Students who haven’t submitted it can’t be recommended or placed.',
        '**Recommendations advise; you decide.** Placing is always your action.',
        '**Only countersigned hours count** toward the required hours (486 by default, set per program by the Admin).',
        '**Evaluations** open at 50% (midterm) and 90% (final) of the required hours.',
        '**Reopening** is only for you (own program) or an Admin, always with a reason.',
      ],
    },
  ],
}

// ---------------------------------------------------------------------------------------------
// Admin
// ---------------------------------------------------------------------------------------------

const admin = {
  audience: 'Administrators',
  edition: EDITION,
  blocks: [
    { h1: 'About GIAS' },
    {
      p: 'GIAS is DNSC’s system for On-the-Job Training. As an Admin you oversee it for all programs: you manage OJT Coordinator and Industry Partner accounts, approve partner registrations, keep the map accurate, set the matching weights and required hours, and see every deployment, evaluation and system-wide report.',
    },

    { h1: 'Getting started' },
    ...signIn('dashboard'),
    ...screenLayout('Dashboard, User accounts, Approvals, GIS map, Recommendations, Assessments, Matching settings, All deployments, Evaluations and Analytics'),
    { h2: 'Your dashboard' },
    {
      p: 'The dashboard shows the number of Industry Partners (and how many await approval), interns deployed, programs without a coordinator, and addresses GIAS couldn’t locate. **Partner saturation** lists the partners closest to full. **Needs your action** links to each of these. The number next to **Approvals** in the side bar counts registrations waiting for you.',
    },
    { fig: 'admin/01-dashboard', caption: 'The Admin dashboard.' },

    { h1: 'Managing user accounts' },
    {
      p: '**User accounts** has a tab for **OJT Coordinators** and one for **Industry Partners**. Search by name, email or program, and filter by status.',
    },
    { fig: 'admin/02-accounts', caption: 'User accounts: OJT Coordinators.' },
    { h2: 'Adding an OJT Coordinator' },
    {
      steps: [
        'Choose **Add coordinator**.',
        'Enter the coordinator’s full name and DNSC email, and choose their program.',
        'Choose **Create account**. The coordinator gets an email to set a password.',
      ],
    },
    { fig: 'admin/03-add-coordinator', caption: 'Adding an OJT Coordinator.' },
    {
      bullets: [
        '**Edit** changes an account’s details. **Deactivate** stops the person from signing in without deleting anything; you can reactivate them later. **Delete** removes the account.',
        'Each program should have one active coordinator. Coordinator accounts can only be created here; programs without one are handled by Admins.',
      ],
    },

    { h1: 'Approving registrations' },
    {
      steps: [
        'Choose **Approvals**. **Industry Partners** lists company registrations; **Students** lists student registrations (normally handled by each program’s coordinator).',
        'Check the company details, contact person, uploaded documents and the location GIAS found for the address.',
        'Choose **Approve**, or **Return** with a reason so the company can fix its registration.',
      ],
    },
    { fig: 'admin/04-partner-approvals', caption: 'Industry Partner registrations waiting for approval.' },
    { fig: 'admin/05-student-approvals', caption: 'Student registrations.' },

    { h1: 'The GIS map' },
    {
      p: 'The Admin map shows every partner, including pending ones. Filter by program, province and how full partners are; turn on **Show service radius** to see which unplaced students are within reach of a partner with open slots.',
    },
    { fig: 'admin/06-map', caption: 'The GIS map for Admins.' },
    { h2: 'Fixing a partner’s location' },
    {
      bullets: [
        'Partners whose address couldn’t be located are listed under **Needs location**. Choose **Place on map**, click the spot on the map, adjust the marker, and choose **Save**.',
        'To move an existing pin, turn on **Edit pins**, drag the marker, then choose **Save** (or **Undo**). Turning **Edit pins** off discards an unsaved move. The pin must be inside the Davao Region.',
      ],
    },
    { fig: 'admin/07-map-edit-pins', caption: 'Edit pins is on: markers can be dragged.' },

    { h1: 'Recommendations and assessments' },
    {
      p: '**Recommendations** works as it does for coordinators, for any program: rank partners for an assessed student with Cosine similarity, the Weighted Sum Model or Fuzzy logic, compare all three, and place. You can also export the placements and the recommendation feedback.',
    },
    { fig: 'admin/08-recommendations', caption: 'Recommendations for any program.' },
    {
      p: '**Assessments** lets you manage any program’s skills, skills test and results. Choose the program first.',
    },
    { fig: 'admin/09-assessments', caption: 'A program’s skills test, opened by an Admin.' },

    { h1: 'Matching settings' },
    {
      p: '**Matching settings** controls how the Weighted Sum Model weighs a match: skill coverage, proficiency, proximity and open slots. Weights are normalised, so they don’t need to add up to 100. You can also set the distance that scores 0 (10–300 km) and the number of open slots that scores 1 (1–50). Choose **Save**, or **Reset to defaults**.',
    },
    { fig: 'admin/10-matching-settings', caption: 'Weighted Sum Model weights.' },
    {
      p: 'The fuzzy logic rules are shown below the weights for reference; they are fixed in the system configuration. **Export for evaluation** downloads the algorithm data.',
    },

    { h1: 'All deployments' },
    {
      p: '**All deployments** lists every deployment in every program, with the same filters and deployment panel as a coordinator’s Intern monitoring (overview, weekly reports and the DTR tab with its PDF download).',
    },
    { fig: 'admin/11-deployments', caption: 'All deployments.' },
    { h2: 'Required OJT hours' },
    {
      steps: [
        'Scroll to **Required OJT hours per program**.',
        'Change a program’s hours (100–2000) and choose **Save** on its row. Progress and completion use the new value right away.',
      ],
    },
    { fig: 'admin/12-required-hours', caption: 'Required OJT hours per program.' },
    { h2: 'Completing, closing and reopening' },
    {
      bullets: [
        'If an intern’s hours are short or their final evaluation isn’t reviewed, only an Admin can complete the deployment, with **Complete anyway** and a reason.',
        'Reopen a closed deployment with a reason (10–500 characters). The partner sees it again until it closes; other Admins are notified.',
        'On a reopened deployment, **Close now** works when every closing condition holds, and signed reports can be unlocked for correction with a note.',
      ],
    },

    { h1: 'Evaluations and analytics' },
    {
      p: '**Evaluations** lists every evaluation in every program. **Export CSV** downloads them.',
    },
    { fig: 'admin/13-evaluations', caption: 'Evaluations across all programs.' },
    {
      p: '**Analytics** shows system-wide figures (placement rate, partner utilisation, distance to site, completion, ratings, interns per province, placements per term, coordinator workload and more), filtered by term, program and province. Its reports, such as the deployment masterlist, partner directory and program summary, download as PDF or CSV. Assistant usage is shown here too.',
    },
    { fig: 'admin/14-analytics', caption: 'System-wide analytics.' },

    { h1: 'Notifications and the GIAS Assistant' },
    { h2: 'Notifications' },
    ...notifications('when a company registers or a deployment is reopened'),
    { h2: 'The GIAS Assistant' },
    ...assistant('“Which programs have no coordinator?”, “Which partners are full?”, “How do I change a program’s required hours?”'),

    { h1: 'Rules in plain words' },
    {
      bullets: [
        '**Coordinators are created by Admins only.** Partners and students register themselves; Admins approve partners, and coordinators approve their program’s students.',
        '**One assessment attempt** per student; Admins and coordinators can reset it with a reason.',
        '**Skills assessment before placement.** Students who haven’t submitted it can’t be recommended or placed.',
        '**Only countersigned hours count** toward required hours (486 per program by default).',
        '**Final rating** = 70% partner average + 30% coordinator rating.',
        '**Closing** happens automatically when a deployment is completed, signed hours meet the requirement, no report awaits a signature, and the final evaluation is reviewed.',
        '**Reopening** is only for the program’s coordinator or an Admin, always with a reason, and never automatic.',
      ],
    },
  ],
}

export const MANUALS = [student, partner, coordinator, admin]
