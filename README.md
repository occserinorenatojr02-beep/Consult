# ConsultMe: Faculty Consultation Booking

**Developer:** Renato Seriño Jr. (BSIT-3D)

## The problem in my own words
LCC students who want a consultation have to go to the faculty room and wait, often without knowing if the professor is even available. Faculty, on the other hand, have no clear record of who asked for what. ConsultMe lets faculty post their available time slots, and lets students book a 1-on-1 consultation from their phone or browser. After the session, the faculty writes advising notes that the student can read and acknowledge.

## Tech stack
- **Student app:** ReactJS (Vite)
- **Faculty portal:** PHP web pages
- **API:** PHP endpoints (`api/`) with PDO(PHP DATA OBJECTS) prepared statements
- **Database:** MySQL (hosted on Railway)

## Roles

| Role | What they can do |
|------|------------------|
| Faculty | Post, edit, close and delete their own consultation slots; approve, decline or reschedule bookings on their own slots; write consultation notes (summary, action items, follow-up status) after a session; view their bookings |
| Student | Browse available slots; book one with a consultation purpose; view only their own bookings; cancel a booking while it is still pending; read the advising notes on their booking and save an acknowledgment comment |

## Resources (my database tables)

| Table | Fields |
|-------|--------|
| users | id, full_name, email, password_hash, role (`student` / `faculty`), account_status, student_id, department, created_at |
| slots | id, faculty_id, slot_date, start_time, end_time, mode (`face_to_face` / `online`), location, status (`available` / `booked` / `closed`), created_at |
| bookings | id, slot_id (UNIQUE), student_id, purpose, urgency (`normal` / `urgent`), status (`pending` / `approved` / `declined` / `rescheduled` / `completed` / `cancelled`), faculty_remarks, student_comment, created_at, updated_at |
| consultation_notes | id, booking_id, faculty_id, note_text, action_items, follow_up_status (`none` / `pending` / `resolved`), comment (student acknowledgment), created_at |

## Key feature
**One slot = one student.** My system won't let two students book the same slot, even if they click "Confirm Booking" at the same moment. This is enforced on the server in `api/bookings.php` with three layers:

1. **Transaction + row lock:** the slot row is locked with `SELECT ... FOR UPDATE`, so simultaneous requests are handled one after the other.
2. **Status checks:** after the lock, the slot must still be `available` and must not already have an active booking. Otherwise the server returns `409`.
3. **`UNIQUE(slot_id)`** on the `bookings` table, as a last safety net in the database itself.

When a booking is cancelled or declined, the slot is set back to `available`, and the old booking row is reused if another student books it again.

## Rules (who can do what)
- Faculty can only manage slots and bookings that belong to them.
- Students can only see their own bookings and the notes on them.
- A slot that is already booked cannot be booked again.
- Only faculty can approve, decline or reschedule a booking.
- Students can only cancel their own bookings, and only while they are pending.
- Faculty can only write a note for an approved booking on their own slot, and only one note per booking.
- Faculty cannot create overlapping slots or slots in the past.
- Every PHP endpoint checks the user's role on the server, and the faculty portal also uses a CSRF(CROSS-SITE REQUEST FORGERY) token on every form.

## Demo accounts (seed data)
Both accounts use the password `password`. These are seed accounts for the demo only.

| Role | Email |
|------|-------|
| Faculty | faculty@lcc.edu.ph |
| Student | student@lcc.edu.ph |
