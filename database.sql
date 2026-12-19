-- ============================================================================
-- IT304 Faculty-Student 1-on-1 Consultation Booking System
-- Database Schema & Initial Seed Data

-- ----------------------------------------------------------------------------
-- 1. USERS TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY COMMENT 'Unique user identifier',
    full_name VARCHAR(120) NOT NULL COMMENT 'Full name of student or faculty member',
    email VARCHAR(150) NOT NULL UNIQUE COMMENT 'Institutional email used for login',
    password_hash VARCHAR(255) NOT NULL COMMENT 'Bcrypt hashed password',
    role ENUM('student', 'faculty') NOT NULL DEFAULT 'student' COMMENT 'System access role',
    account_status ENUM('active', 'inactive') NOT NULL DEFAULT 'active' COMMENT 'Account login status',
    student_id VARCHAR(50) NULL COMMENT 'Student ID number (NULL for faculty)',
    department VARCHAR(100) NULL COMMENT 'Academic department or section (e.g., BSIT-3D)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Record creation timestamp'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Registered students and faculty members';

-- ----------------------------------------------------------------------------
-- 2. CONSULTATION SLOTS TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS slots (
    id INT AUTO_INCREMENT PRIMARY KEY COMMENT 'Unique consultation slot ID',
    faculty_id INT NOT NULL COMMENT 'Owner faculty user ID',
    slot_date DATE NOT NULL COMMENT 'Scheduled consultation date',
    start_time TIME NOT NULL COMMENT 'Slot start time',
    end_time TIME NOT NULL COMMENT 'Slot end time',
    mode ENUM('face_to_face', 'online') NOT NULL DEFAULT 'face_to_face' COMMENT 'Consultation setup mode',
    location VARCHAR(150) NOT NULL DEFAULT 'Faculty Room / Online' COMMENT 'Room number or meeting link',
    status ENUM('available', 'booked', 'closed') NOT NULL DEFAULT 'available' COMMENT 'Current slot availability',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'When the slot was created',
    CONSTRAINT fk_slots_faculty FOREIGN KEY (faculty_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Faculty consultation schedules';

-- ----------------------------------------------------------------------------
-- 3. BOOKINGS TABLE (UNIQUE slot_id prevents double booking)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY COMMENT 'Unique booking transaction ID',
    slot_id INT NOT NULL UNIQUE COMMENT 'Enforces 1 slot = 1 student exclusivity',
    student_id INT NOT NULL COMMENT 'Booking student user ID',
    purpose TEXT NOT NULL COMMENT 'Student consultation topic or agenda',
    urgency ENUM('normal', 'urgent') NOT NULL DEFAULT 'normal' COMMENT 'Priority level of consultation',
    status ENUM('pending', 'approved', 'declined', 'rescheduled', 'completed', 'cancelled') NOT NULL DEFAULT 'pending' COMMENT 'Booking approval workflow status',
    faculty_remarks TEXT NULL COMMENT 'Faculty response, reschedule reason, or instructions',
    student_comment TEXT NULL COMMENT 'Additional student note or follow-up comment',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Booking submission timestamp',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last status or remark update',
    CONSTRAINT fk_bookings_slot FOREIGN KEY (slot_id) REFERENCES slots(id) ON DELETE CASCADE,
    CONSTRAINT fk_bookings_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Student 1-on-1 consultation bookings';

-- ----------------------------------------------------------------------------
-- 4. CONSULTATION NOTES TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS consultation_notes (
    id INT AUTO_INCREMENT PRIMARY KEY COMMENT 'Unique consultation note ID',
    booking_id INT NOT NULL COMMENT 'Related consultation booking ID',
    faculty_id INT NOT NULL COMMENT 'Faculty who recorded the note',
    note_text TEXT NOT NULL COMMENT 'Summary of discussion and advising remarks',
    action_items TEXT NULL COMMENT 'Required next steps or deliverables for the student',
    follow_up_status ENUM('none', 'pending', 'resolved') NOT NULL DEFAULT 'pending' COMMENT 'Follow-up tracking state',
    comment TEXT NULL COMMENT 'Additional post-session comment or student acknowledgment',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Timestamp when note was logged',
    CONSTRAINT fk_notes_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_notes_faculty FOREIGN KEY (faculty_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Faculty advising logs and student follow-up items';

-- ----------------------------------------------------------------------------
-- 5. DEFAULT SEED ACCOUNTS (Password for both: password)
-- INSERT IGNORE skips a row if the email already exists.
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO users (full_name, email, password_hash, role, student_id, department) VALUES
('Prof. Renato Serino', 'faculty@ustp.edu.ph', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'faculty', NULL, 'Information Technology'),
('Juan Dela Cruz', 'student@ustp.edu.ph', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', '2023300123', 'BSIT-3D');