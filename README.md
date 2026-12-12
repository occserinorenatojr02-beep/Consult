# ConsultMe: Faculty Consultation Booking

**Developer:** Renato Seriño Jr. (BSIT-3D)

## The problem in my own words
LCC students who want a consultation have to go to the faculty room and wait...

## Roles

| Role | What they can do |
|------|------------------|
| Faculty | Post, edit and delete their own availability slots; approve, decline or reschedule bookings on their own slots; write consultation notes after a session; view their bookings |
| Student | Book open slots with a topic and concern; view only their own bookings |

## Resources (my database tables)

| Table | Fields |
|-------|--------|
| users | id, name, email, password_hash, role |
| availability_slots | id, faculty_id, date, start_time, end_time, status |
| bookings | id, slot_id, student_id, topic, concern, status |
| consultation_notes | id, booking_id, faculty_id, notes, created_at |

## Key feature
My system won't let two students book the same slot...

## Rules (who can do what)
- Faculty can only manage slots and bookings that belong to them.
- Students can only see their own bookings.
- A slot that is already booked cannot be booked again.
- Only faculty can approve, decline or reschedule a booking.
- Every PHP endpoint checks the user's role on the server.
