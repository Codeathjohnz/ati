{{-- Shared by the Project Officer and Administrator manuals. --}}
<h2>{{ $n }}. Attendance per Session (Morning / Afternoon)</h2>
<p>Every training day has a <b>morning</b> session (before 12:00 noon) and an <b>afternoon</b> session (from 12:00). Participants scan the training's <b>Attendance QR</b> twice per session:</p>
<ul class="steps">
    <li><b>Time in</b> — the first scan in a session.</li>
    <li><b>Time out</b> — the next scan in the same session (at least 5 minutes later). A morning still open at lunch is closed by a scan before 1:00 PM.</li>
</ul>
<p><b>Hours</b> per session = time in to time out plus a 15-minute grace (so arriving or leaving a few minutes off still earns the full session), up to the session length set on the training (default 4 hours). A session without a time out counts no hours until it is closed — at the end of a session, open the training's <b>Monitor → Attendance</b> tab and click <b>Close session</b> to time out everyone still inside. <b>Absences</b> = sessions already held in which the participant has no time in. <b>Required hours</b> are set per training (default: every session); a participant's attendance is complete when their hours reach it.</p>

<h2>{{ $n + 1 }}. Monitoring a Training (Finished vs Incomplete)</h2>
<p>Under <b>Training Programs</b>, click a training's name or <b>Monitor</b>. The page shows, for each participant: hours attended and absences, pre-test and post-test scores (and the gain), evaluations submitted, documents approved, and a status:</p>
<ul class="steps">
    <li><b>Finished</b> — all four requirements are met: (1) required hours attended, (2) pre-test and post-test taken (when published), (3) every required evaluation submitted, (4) every required document approved.</li>
    <li><b>Incomplete</b> — click the row to see exactly what is still missing.</li>
    <li><b>Not Tracked</b> — imported paper-era records.</li>
</ul>
<p>From the same page you can <b>add a trainee</b> to the training, and — when the training has a <b>participant limit</b> — select people from the <b>waiting list</b>. Anyone who registers after the limit is reached goes to the waiting list and cannot check in until selected.</p>

<h2>{{ $n + 2 }}. Document Compliance Tracker (how compliance is computed)</h2>
<p><b>Document Compliance</b> in the menu lists every training a trainee attended with the status of each required post-training document (Attendance Sheet, Information Sheet, Pre-test, Post-test, Evaluation Form, Re-Entry Plan):</p>
<ul class="steps">
    <li>A document counts as <b>Yes</b> only when it is <b>approved</b>. Documents the system records itself (QR attendance, online tests and forms) are approved automatically; uploaded files are approved by the Project Officer.</li>
    <li><b>Compliance % = approved documents &divide; required documents &times; 100.</b> 100% = <b>Passed</b>; anything less = <b>Incomplete</b>.</li>
    <li>A trainee's overall compliance is Passed only when every training they attended is Passed.</li>
</ul>

<h2>{{ $n + 3 }}. Security &amp; Certificate Verification</h2>
<ul class="steps">
    <li><b>Authentication</b> — each person signs in with their own account (or Google sign-in for trainees). Passwords are stored only as bcrypt hashes, never as plain text. Sign-in and password reset allow at most 10 attempts per minute, and a sign-in expires after 24 hours.</li>
    <li><b>Role-based access</b> — Administrator, Project Officer, Resource Person and Trainee each see only their own pages; the server checks the role on every request.</li>
    <li><b>Encrypted connection</b> — the portal runs only over HTTPS with a Let's Encrypt certificate that renews automatically every 90 days.</li>
    <li><b>Tamper-proof QR codes</b> — attendance and registration QR codes carry an encrypted, expiring token; an altered or expired code is refused.</li>
    <li><b>Audit trail</b> — every sign-in, account change, attendance, document review and session closing is written to the Audit Logs with who did it and when.</li>
    <li><b>Certificate verification (tracing a code)</b> — each certificate has a unique certificate number, the training's TMIS code and a QR code. Anyone can scan the QR or enter the number at the portal's <b>/verify</b> page to confirm the certificate is genuine and see the trainee, training, TMIS code and date of issuance. A certificate is tied to the trainee's own account, and it stays verifiable for as long as the record exists.</li>
</ul>
