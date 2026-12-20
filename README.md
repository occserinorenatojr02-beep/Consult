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
| Faculty | Post, edit, close, reopen and delete their own **unbooked** consultation slots; approve, decline or reschedule bookings on their own slots; write and edit consultation notes (summary, action items, follow-up status) for their consultations; view their bookings |
| Student | Browse available slots; book one with a consultation purpose; view only their own bookings; cancel a booking while it is still pending; read the advising notes on their booking and save an acknowledgment comment |

## Resources (my database tables)

| Table | Fields |
|-------|--------|
| users | id, full_name, email, password_hash, role (`student` / `faculty`), account_status, student_id, department, created_at |
| slots | id, faculty_id, slot_date, start_time, end_time, mode (`face_to_face` / `online`), location, status (`available` / `booked` / `closed`), created_at |
| bookings | id, slot_id (UNIQUE), student_id, purpose, urgency (`normal` / `urgent`), status (`pending` / `approved` / `declined` / `rescheduled` / `completed` / `cancelled`), faculty_remarks, created_at, updated_at |
| consultation_notes | id, booking_id (UNIQUE), faculty_id, note_text, action_items, follow_up_status (`none` / `pending` / `resolved`), comment (student acknowledgment), created_at, updated_at |

**Notes on the fields**
- `consultation_notes.comment` is the **only** student comment field. It holds the student's acknowledgment of the faculty's note.
- `bookings.faculty_remarks` holds the faculty's remarks. When a booking is rescheduled, it also records the new schedule so the student can see it.
- `consultation_notes.updated_at` is empty until the faculty edits the note, so the student can tell when a note was changed.

## CRUD summary

| Resource | Create | Read | Update | Delete |
|----------|--------|------|--------|--------|
| slots | Faculty posts a slot | Students see available slots; faculty see their own | Faculty edits, closes or reopens an unbooked slot; the system sets `booked` / `available` on booking, cancel and decline | Faculty deletes an unbooked slot that has no booking history |
| bookings | Student books a slot | Student sees own; faculty see bookings on their slots | Faculty approves, declines or reschedules; student cancels while pending | Not deleted. Only the status changes, so history is kept |
| consultation_notes | Faculty writes a note | Faculty author and the student on that booking | Faculty edits note, action items and follow-up status; student saves the acknowledgment | Faculty can delete a note only until the student acknowledges it |

## Key feature
**One slot = one student.** My system won't let two students book the same slot, even if they click "Confirm Booking" at the same moment. This is enforced on the server in `api/bookings.php` with three layers:

1. **Transaction + row lock:** the slot row is locked with `SELECT ... FOR UPDATE`, so simultaneous requests are handled one after the other.
2. **Status checks:** after the lock, the slot must still be `available` and must not already have an active booking. Otherwise the server returns `409`.
3. **`UNIQUE(slot_id)`** on the `bookings` table, as a last safety net in the database itself.

When a booking is cancelled or declined, the slot is set back to `available`, and the old booking row is reused if another student books it again.

The faculty pages use the same idea: booking changes, reschedules and note creation all lock the rows they change inside a transaction, so two clicks or two tabs cannot conflict.

## Booking status flow

| Current status | Faculty can change it to |
|----------------|--------------------------|
| `pending` | `approved`, `rescheduled`, `declined` |
| `approved` | `rescheduled`, `declined` |
| `rescheduled` | `approved`, `rescheduled` (again), `declined` |
| `declined`, `cancelled`, `completed` | Final. No more changes |

- **Decline** reopens the slot so another student can book it. If the slot's start time has already passed, the slot is set to `closed` instead. A booking that already has a consultation note cannot be declined.
- **Reschedule** moves the booked slot itself to the new date and time. The slot stays `booked`, and the booking remarks record the new schedule. The new schedule must be in the future (date **and** time), must differ from the current one, and must not overlap another of the faculty's slots.

## Rules (who can do what)
- Faculty can only manage slots and bookings that belong to them.
- Students can only see their own bookings and the notes on them.
- A slot that is already booked cannot be booked again.
- Only faculty can approve, decline or reschedule a booking.
- Students can only cancel their own bookings, and only while they are pending.
- A booked slot is locked. Faculty cannot edit or delete it. They use Reschedule in Student Bookings instead.
- A slot with any booking history (even declined) cannot be deleted. It can be closed instead.
- A closed slot can be reopened only if its start time is still in the future and it has no active booking.
- Faculty can only write a note for an approved or completed booking on their own slot, and only one note per booking.
- Faculty can edit their own notes. Editing never changes the student's acknowledgment.
- A note cannot be deleted after the student has acknowledged it.
- Faculty cannot create overlapping slots or slots that start in the past (date and time are both checked).
- Every PHP endpoint checks the user's role on the server, and the faculty portal also uses a CSRF (Cross-Site Request Forgery) token on every form.

## Known limitations
- When a cancelled or declined slot is booked again, the old booking row is reused, so the first student's booking details are overwritten.
- Rescheduling changes the slot's date and time directly, so the original time is not kept as a separate record (only the new schedule is written in the remarks).
- The `completed` status exists, but nothing sets it automatically yet.

## Database setup for the latest changes
Run once in MySQL:

## Demo Accounts
Both accounts use the password `password`. These are seed accounts for the demo only. **Change or delete them on the live Railway site after grading.**

| Role | Email |
|------|-------|
| Faculty | faculty@lcc.edu.ph |
| Student | student@lcc.edu.ph |
