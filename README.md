# ConsultMe: Faculty Consultation Booking

**Developer:** Renato Seriño Jr. (BSIT-3D)

## The problem in my own words
LCC students who want a consultation have to go to the faculty room and wait, often without knowing if the professor is even available. Faculty, on the other hand, have no clear record of who asked for what. ConsultMe lets faculty post their available time slots, and lets students book a 1-on-1 consultation from their phone or browser. After the session, the faculty writes advising notes that the student can read and acknowledge.

## Tech stack
- **Student Portal:** ReactJS (Vite)
- **Faculty Portal:** PHP web pages
- **API:** PHP endpoints (`api/`) with PDO (PHP Data Objects) prepared statements
- **Database:** MySQL (hosted on Railway)

## Roles

| Role | What they can do |
|------|------------------|
| Faculty | Post, edit and delete their own **unbooked** consultation slots; approve, decline or reschedule bookings on their own slots; write and edit consultation notes (summary, action items, follow-up status) for their consultations; view their bookings |
| Student | Browse available slots; book one with a consultation purpose; view only their own bookings; cancel a booking while it is still pending; read the advising notes on their booking and save an acknowledgment comment |

## Resources (my database tables)

| Table | Fields |
|-------|--------|
| users | id, full_name, email, password_hash, role (`student` / `faculty`), account_status, student_id, department, created_at |
| slots | id, faculty_id, slot_date, start_time, end_time, location, status (`available` / `booked` / `closed`), created_at |
| bookings | id, slot_id (UNIQUE), student_id, purpose, urgency (`normal` / `urgent`), status (`pending` / `approved` / `declined` / `rescheduled` / `completed` / `cancelled`), faculty_remarks, created_at, updated_at |
| consultation_notes | id, booking_id (UNIQUE), faculty_id, note_text, action_items, follow_up_status (`none` / `pending` / `resolved`), comment (student acknowledgment), created_at, updated_at |

## CRUD summary

| Resource | Create | Read | Update | Delete |
|----------|--------|------|--------|--------|
| slots | Faculty posts a slot | Students see available slots; faculty see their own | Faculty edits an unbooked (`available`) slot; the system sets `booked` / `available` on booking, cancel and decline, and `closed` when a booking is declined after the slot time has passed | Faculty deletes an unbooked slot that has no booking history |
| bookings | Student books a slot | Student sees own; faculty see bookings on their slots | Faculty approves, declines or reschedules; student cancels while pending | Not deleted. Only the status changes, so history is kept |
| consultation_notes | Faculty writes a note | Faculty author and the student on that booking | Faculty edits note, action items and follow-up status; student saves the acknowledgment | Faculty can delete a note only until the student acknowledges it |

## Key feature
**One slot = one student.** My system won't let two students book the same slot, even if they click "Confirm Booking" at the same moment. This is enforced on the server in `api/bookings.php` with three layers:

1. **Transaction + row lock:** the slot row is locked with `SELECT ... FOR UPDATE`, so simultaneous requests are handled one after the other.
2. **Status checks:** after the lock, the slot must still be `available` and must not already have an active booking. Otherwise the server returns `409`.
3. **`UNIQUE(slot_id)`** on the `bookings` table, as a last safety net in the database itself.

When a booking is cancelled or declined, the slot is set back to `available`, and the old booking row is reused if another student books it again.

The faculty pages use the same idea: booking changes, reschedules, slot creation, slot edits and slot deletion run inside a transaction and lock the rows they check or change, so two clicks or two tabs cannot conflict.

## Booking status flow

| Current status | Faculty can change it to |
|----------------|--------------------------|
| `pending` | `approved`, `rescheduled`, `declined` |
| `approved` | `rescheduled`, `declined` |
| `rescheduled` | `approved`, `rescheduled` (again), `declined` |
| `declined`, `cancelled`, `completed` | Final. No more changes |

- **Approve** is not a dead end. An approved booking keeps the action menu, so a faculty who approved by mistake can still reschedule or decline it. Approve itself is not offered again.
- **Decline** reopens the slot so another student can book it. If the slot's start time has already passed, the slot is set to `closed` instead. A booking that already has a consultation note cannot be declined.
- **Reschedule** moves the booked slot itself to the new date and time. The slot stays `booked`. The new schedule must be in the future (date **and** time), must differ from the current one, and must not overlap another of the faculty's slots.
- **Faculty remarks** exist only while a booking is `rescheduled`. They record the new schedule and an optional note (up to 150 characters), and are shown to both faculty and student. Approving or declining the booking clears them.

## Rules (who can do what)
- Faculty can only manage slots and bookings that belong to them.
- Students can only see their own bookings and the notes on them.
- A slot that is already booked cannot be booked again.
- Only faculty can approve, decline or reschedule a booking.
- Students can only cancel their own bookings, and only while they are pending.
- A booked slot is locked. Faculty cannot edit or delete it. They use Reschedule in Student Bookings instead.
- A slot with any booking history (even declined or cancelled) cannot be deleted. The Delete button is hidden for it, and the server refuses the request anyway. It stays in the list and, if available, can be reused.
- A `closed` slot is read-only. It can no longer be edited or booked.
- Faculty can only write a note for an approved or completed booking on their own slot, and only one note per booking.
- Faculty can edit their own notes. Editing never changes the student's acknowledgment.
- A note cannot be deleted after the student has acknowledged it.
- Faculty cannot create overlapping slots or slots that start in the past (date and time are both checked). When editing, the past check is skipped only if the date and both times are unchanged (for example, a location-only edit).
- Every PHP endpoint checks the user's role on the server, and the faculty portal also uses a CSRF (Cross-Site Request Forgery) token on every form.

## Known limitations
- When a cancelled or declined slot is booked again, the old booking row is reused, so the first student's booking details are overwritten.
- Rescheduling changes the slot's date and time directly, so the original time is not kept as a separate record (only the new schedule is written in the remarks, and only while the booking is `rescheduled`).
- The `completed` status exists, but nothing sets it automatically yet.
- Once a booking is approved, the student cannot cancel it (only the faculty can reschedule or decline it).
- Approving a rescheduled booking confirms it without the student agreeing to the new time.
- Online consultations are not a separate type. The faculty writes "Online" or a meeting link in the Location field.
- A slot that stays `available` after its time has passed is not closed automatically.
- A slot that was `closed` (declined after its time had passed) cannot be reopened.


## Demo Accounts
Both accounts use the password `password`. These are seed accounts for the demo only. **Change or delete them on the live Railway site after grading.**

| Role | Email |
|------|-------|
| Faculty | faculty@lcc.edu.ph |
| Student | student@lcc.edu.ph |
