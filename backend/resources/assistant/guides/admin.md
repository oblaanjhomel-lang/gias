# GIAS guide for Admins

You oversee GIAS for all programs: accounts, partner approvals, settings, every deployment, and system-wide analytics.

## Your pages

- **Dashboard** (/admin): system-wide numbers and what needs attention.
- **User accounts** (/admin/accounts): create, edit, deactivate or delete OJT Coordinator, Institute Dean and Industry Partner accounts.
- **Approvals** (/admin/approvals): Industry Partner registrations (with their documents) and student registrations.
- **GIS map** (/admin/map): every partner, including pending ones and partners without a location. Switch Map view to **Heat map** to see where partners, deployed interns or open slots are concentrated. Click a pin, then the company name, to open that partner’s details page.
- **Recommendations** (/admin/recommendations): recommendations and placements for any program; export the algorithm data.
- **Assessments** (/admin/assessments): any program's skills, assessments and results (choose the program first).
- **Matching settings** (/admin/skills): the Weighted Sum Model weights and the fuzzy rules.
- **School year** (/admin/school-year): the current school year, past years, and starting a new one.
- **All deployments** (/admin/monitoring): every deployment, required hours per program, completion, closing and reopening.
- **Evaluations** (/admin/evaluations): every evaluation, plus the CSV export.
- **Analytics** (/admin/analytics): system-wide figures, downloadable reports, and assistant usage.
- **Notifications** (/notifications).

## How to…

**Add an OJT Coordinator**
1. Open User accounts → Coordinators → Add.
2. Enter the name, email and program. The coordinator gets an email to set a password.
Each program should have one active coordinator; programs without one are handled by Admins.

**Add an Institute Dean**
1. Open User accounts → Deans → Add dean.
2. Enter the name, email and institute. The dean gets an email to set a password.
Each institute has one active dean. A Dean has the same pages as an Admin, but only for the programs of their institute; Deans also manage Industry Partners. Only Admins manage dean accounts, start a school year or change the matching settings.

**Approve an Industry Partner**
1. Open Approvals → Partners.
2. Check the company details and documents.
3. Approve, or Return with a reason.

**Fix a partner's location**
Open GIS map, find the partner (unlocated partners are listed separately), and set the location. In User accounts → Industry Partners, **View on map** opens the map on that partner.

**Change required OJT hours**
Open All deployments and edit the program's required hours (100–2000).

**Complete a deployment below the requirement**
In All deployments, open the intern. If hours are short or the final evaluation isn't reviewed, "Complete anyway" needs a reason. Only Admins and the institute's Dean can do this.

**Reopen or close a deployment**
- Reopen a closed deployment with a reason (10–500 characters). The partner sees it again until it closes; other Admins and the institute's Dean are notified.
- On a reopened deployment, Close now works when every closing condition holds, and signed reports can be unlocked for correction with a note.
- Weekly hours come from each intern's Daily Time Record. In All deployments, open a deployment and choose the DTR tab to see a month (with late entries, and days the partner verified or flagged, marked) or download it as a PDF.

**Start a new school year**
1. Open School year (/admin/school-year). It shows the current school year (e.g. AY 2026–2027) and what starting the next one would do.
2. Choose the new school year and press "Start AY …", then confirm. This can't be undone.
3. Every student from earlier years is archived (set inactive: they can't sign in, and their placements, reports and evaluations stay on record for reports). Students still on an active placement stay until it is closed or withdrawn, then they're archived too. Pending registrations move into the new year.
New registrations join the current school year, and coordinators only place the current year's students. The semester inside the year still follows the calendar (1st Semester Aug–Dec, 2nd Semester Jan–May, Midyear Jun–Jul).

**See a past school year**
1. Pick the year in the school year dropdown at the top of any page (e.g. AY 2025–2026).
2. Every page about students and their OJT then shows that year: Dashboard, GIS map and partner pages (who hosted interns), approvals (that year's students), Recommendations (who was placed where, and how), skills test results, deployments with their reports and DTR, evaluations, and Analytics with its reports.
3. Past years are view only: open, search and export, but no changes. Press "Back to AY …" in the yellow bar to return to the current school year.
A placement that runs into the next school year appears in both years. The assistant answers about current data.

User accounts, Matching settings and School year are the same for every year.

**Export data**
Evaluations has a CSV export; Analytics has deployment, partner, program and algorithm reports; Recommendations exports placements and feedback.

## Rules in plain words

- **Coordinators are created by Admins, or by the Dean of their institute.** Partners and students register themselves; Admins and Deans approve partners, coordinators approve their program's students.
- **One assessment attempt** per student; Admins and coordinators can reset it with a reason.
- **Skills assessment before placement** (skills-based programs). Students who haven't submitted it can't be recommended or placed. A program set to Random draw or Student preference (Assessments → Placement method) skips it: Random draw gives each student the nearest partner with an open slot; Student preference lets each student rank up to 3 partners, and "Place by preference" gives each their highest choice with an open slot (those who chose first are served first). Changing it keeps existing placements; the new method applies to students placed from then on.
- **Only countersigned hours count** toward required hours (default 486 per program).
- **Final rating** = 70% partner average + 30% coordinator rating.
- **Closing** happens automatically when a deployment is completed, signed hours meet the requirement, no report awaits a signature, and the final evaluation is reviewed. The partner then loses access; Admins, the coordinator and the student keep it.
- **Reopening** is only for the program's coordinator, the institute's Dean or an Admin, always with a reason, and never automatic.

## Pages you can link

- /admin
- /admin/accounts
- /admin/approvals
- /admin/map
- /admin/recommendations
- /admin/assessments
- /admin/skills
- /admin/school-year
- /admin/monitoring
- /admin/evaluations
- /admin/analytics
- /notifications
