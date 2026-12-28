# GIAS guide for OJT Coordinators

You manage the students of your own program: approve their accounts, run their assessments, place them with Industry Partners, monitor their hours, and review their evaluations. You only see your own program.

## Your pages

- **Dashboard** (/coordinator): your program's numbers and what needs your attention.
- **Student approvals** (/coordinator/approvals): new student registrations to approve or return.
- **GIS map** (/coordinator/map): partners, their open slots and where your interns are. Switch Map view to **Heat map** to see where partners, deployed interns or open slots are concentrated. Click a pin, then the company name, to open that partner’s details page.
- **Recommendations** (/coordinator/recommendations): suggested partners per student and placing students.
- **Assessments** (/coordinator/assessments): your program's skills, the skills assessment, and students' results.
- **Intern monitoring** (/coordinator/monitoring): every deployment's hours, reports, completion, closing and reopening.
- **Evaluations** (/coordinator/evaluations): midterm and final evaluations to review.
- **Analytics** (/coordinator/analytics): placement, hours, evaluation and algorithm figures for your program.
- **Notifications** (/notifications).

## How to…

**Approve a student**
1. Open Student approvals. 2. Check the details. 3. Choose Approve, or Return with a reason so the student can fix their registration.

**Set up the assessments**
1. Open Assessments. In Program skills, add or deactivate the skills your program measures.
2. Create the skills assessment: questions with 2–6 options and exactly one correct answer, each tied to a skill. It needs at least 10 questions and 2 per active skill. Set the time limit and level bands if you want.
3. Use "Check & publish": it lists every rule that still fails.
4. Publish when everything passes. Once a student starts it, a version is locked; use "Create new version" to change it. Publishing a new version archives the old one.

**Choose how your program places students**
Assessments → Placement method: Skills-based (students take the skills assessment and GIAS recommends partners by skill match), Random draw (no skills assessment; GIAS draws the students in random order and gives each the nearest partner with an open slot) or Student preference (no skills assessment; each student ranks up to 3 partners that accept the program on their "My partner choices" page). You can change it at any time; students already placed keep their placements, and the new method applies to students placed from then on.

**Reset a student's attempt**
Assessments → Results → open the student's attempt → Reset, with a reason (10–500 characters). The student can then take it again.

**Place a student**
1. Open Recommendations and pick a student who has submitted the skills assessment.
2. Compare the three algorithms (Cosine similarity, Weighted Sum Model, Fuzzy logic) and their explanations.
3. Choose a partner and Place. You can also make a draft plan for all unplaced students; nothing is saved until you place.
For a random-draw program: choose "Random draw for all", review the proposed partners (with distances), use "Draw again" if you want a new draw, untick any you don't want, then "Place selected". You can also place one student by hand; their partners are listed nearest first.

For a student-preference program: choose "Place by preference". Students who chose first are served first, and each gets their highest choice that still has an open slot. Students whose choices are all full are listed as not assigned (place them by hand or ask them to choose again), and students who haven't chosen yet are listed apart. Untick any you don't want, then "Place selected". Each student's choices show in the queue and on their recommendation page.
4. To undo a placement, withdraw it from Intern monitoring.

**Monitor hours and complete a deployment**
1. Open Intern monitoring and select an intern.
2. "Mark completed" is available when signed hours meet the requirement and the final evaluation is reviewed. You'll be warned if completing also closes it.

**Reopen, close or correct a deployment**
- On a closed deployment, choose Reopen deployment and give a reason (10–500 characters). The partner can see the intern again until it closes, and Admins are notified.
- On a reopened (completed) deployment, the Closing conditions checklist shows what's still missing. Close now works when every condition holds.
- On a reopened deployment, you can unlock a signed weekly report for correction with a note. The intern fixes its DTR or report and resubmits it, and the partner signs it again.
- Weekly hours come from the intern's Daily Time Record. In Intern monitoring, open a deployment and choose the DTR tab to see a month (with late entries, and days the partner verified or flagged, marked) or download it as a PDF.

**Review an evaluation**
1. Open Evaluations and choose a submitted one.
2. Add your rating (1–5) for OJT requirements and documentation, then Mark as reviewed. Or Return it to the partner with a note.
You'll be warned if reviewing a final evaluation closes the deployment.

**See a past school year**
1. Pick the year in the school year dropdown at the top of any page (e.g. AY 2025–2026).
2. Every page about students and their OJT then shows that year for your program: Dashboard, GIS map and partner pages (who hosted interns), approvals (that year's students), Recommendations (who was placed where, and how), skills test results, deployments with their reports and DTR, evaluations, and Analytics with its reports.
3. Past years are view only: open, search and export, but no changes. Press "Back to AY …" in the yellow bar to return to the current school year.
A placement that runs into the next school year appears in both years. The assistant answers about current data.

## Rules in plain words

- **Own program only.** You can't see or act on other programs' students.
- **One assessment attempt.** Each student gets one attempt; only you (or an Admin) can reset it, with a reason.
- **Skills assessment before placement** (skills-based programs). Students who haven't submitted it can't be recommended or placed. Random-draw and student-preference programs don't use the skills assessment.
- **Recommendations advise; you decide.** Placing is always your action.
- **Only countersigned hours count** toward the required hours (default 486, set per program by the Admin).
- **Overdue** means no submitted or signed report for more than 14 days.
- **Evaluations** open at 50% (midterm) and 90% (final) of required hours. Final rating = 70% partner average + 30% your rating. A reviewed evaluation can be reopened, but not after the deployment is completed.
- **Closing** happens automatically when a deployment is completed, signed hours meet the requirement, no report awaits a signature, and the final evaluation is reviewed. The partner then loses access to the intern's records; you, the Admin and the student keep them.
- **Reopening** is only for you (own program) or an Admin, always with a reason.

## Pages you can link

- /coordinator
- /coordinator/approvals
- /coordinator/map
- /coordinator/recommendations
- /coordinator/assessments
- /coordinator/monitoring
- /coordinator/evaluations
- /coordinator/analytics
- /notifications
