ALTER TABLE users
MODIFY COLUMN role ENUM('admin','teacher','guidance','sao','student') NOT NULL;

CREATE TABLE IF NOT EXISTS exit_interviews (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id          INT UNSIGNED NOT NULL,
    interviewer_id      INT UNSIGNED NOT NULL,
    interviewer_role    ENUM('teacher','guidance','sao') NOT NULL,
    interview_date      DATE NOT NULL,
    exit_reason         VARCHAR(80) NOT NULL,
    outcome             ENUM('completed','referred','follow_up_required') NOT NULL DEFAULT 'completed',
    notes               TEXT NOT NULL,
    recommendation      TEXT DEFAULT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (interviewer_id) REFERENCES users(id) ON DELETE CASCADE,
    KEY idx_exit_interviews_student (student_id),
    KEY idx_exit_interviews_date (interview_date)
) ENGINE=InnoDB;