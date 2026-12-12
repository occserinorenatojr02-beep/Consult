## My system: ConsultMe: Faculty Consultation Booking

**Developer:** Renato Seriño Jr. (BSIT-3D)

### The problem in my own words
LCC students who want a consultation have to go to the faculty room and wait, and often the instructor is in class. Faculty receive overlapping consultation requests through chat, and there is no record of what was discussed. ConsultMe lets faculty post their available slots, lets students reserve them online, and keeps a record of each booking and its consultation notes.

### Roles
| Role | What they can do |
| --- | --- |
| Faculty | Post, edit and delete their own availability slots; approve, decline or reschedule bookings on their own slots; write consultation notes after a session; view their bookings |
| Student | Register and log in; book open slots with a purpose; view and cancel only their own bookings |

### Resources (my database tables)
| Resource | Fields |
| --- | --- |
| users | id, full_name, email, password_hash, role, student_id, department |
| slots | id, faculty_id, slot_date, start_time, end_time, location, status |
| bookings | id, slot_id, student_id, purpose, status, faculty_remarks |
| consultation_notes | id, booking_id, faculty_id, note_text, action_items, created_at |

### Key feature
My system won't let two students book the same slot. Once a slot is booked, PHP rejects any other booking for it. React alone is not enough, because someone could send a request straight to the API and skip my page, so the server has to make the final check.

Here is how the server does it when a student books:
1. It starts a database transaction and locks the slot row, so two requests at the same moment are handled one after the other.
2. It checks that the slot is still available and has no active booking.
3. It saves the booking and marks the slot as booked.
4. A `UNIQUE` constraint on `bookings.slot_id` acts as a last safety net in the database.

If a booking is declined or cancelled, the slot becomes available again so another student can book it.

### Rules (who can do what)
- Faculty can only manage slots and bookings that belong to them.
- Students can only see their own bookings.
- A slot that is already booked cannot be booked again.
- Only faculty can approve, decline or reschedule a booking.
- Every PHP endpoint checks the user's role on the server.

### Built with
- React + Vite (student portal)
- PHP API with PDO and sessions
- Server-rendered PHP pages with charts (faculty portal)
- MySQL
- Git + GitHub

### How to use it
**Student:** register, open Browse Slots, pick an open slot, enter your consultation purpose, then track the status under My Bookings.

**Faculty:** log in at the faculty portal, create consultation slots, approve, decline or reschedule requests under Student Bookings, and record notes after each session under Consultation Notes.

**Demo accounts** (password `password`): `faculty@ustp.edu.ph` and `student@ustp.edu.ph`