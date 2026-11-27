-- ============================================================
--  database/retention_system.sql
--  Run once to set up the full schema
-- ============================================================

CREATE DATABASE IF NOT EXISTS retention_system
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE retention_system;

-- ─── USERS ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fullname     VARCHAR(120)  NOT NULL,
    email        VARCHAR(180)  NOT NULL UNIQUE,
    password     VARCHAR(255)  NOT NULL,
    role         ENUM('admin','teacher','guidance','sao','student') NOT NULL,
    status       ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ─── PASSWORD RESET OTPs ───────────────────────────────────
CREATE TABLE IF NOT EXISTS password_resets (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    otp_hash     VARCHAR(255) NOT NULL,
    expires_at   DATETIME NOT NULL,
    attempts     INT UNSIGNED NOT NULL DEFAULT 0,
    used         TINYINT(1) NOT NULL DEFAULT 0,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user_active (user_id, used, expires_at),
    KEY idx_expires_at (expires_at),
    CONSTRAINT fk_password_resets_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── APPLICATION SETTINGS ────────────────────────────────────
CREATE TABLE IF NOT EXISTS system_settings (
    setting_key   VARCHAR(100) PRIMARY KEY,
    setting_value TEXT NOT NULL
) ENGINE=InnoDB;

-- ─── STUDENTS (extended profile) ─────────────────────────────
CREATE TABLE IF NOT EXISTS students (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL UNIQUE,
    student_id_no   VARCHAR(50)  DEFAULT NULL,
    date_of_birth   DATE         DEFAULT NULL,
    age             INT          DEFAULT NULL,
    phone           VARCHAR(20)  DEFAULT NULL,
    address         TEXT         DEFAULT NULL,
    guardian_name   VARCHAR(120) DEFAULT NULL,
    guardian_phone  VARCHAR(20)  DEFAULT NULL,
    course          VARCHAR(50)  DEFAULT NULL,
    year_level      VARCHAR(20)  DEFAULT NULL,
    section         VARCHAR(10)  DEFAULT NULL,
    sex             VARCHAR(20)  DEFAULT NULL,
    attendance_pct  DECIMAL(5,2) DEFAULT 0.00,
    gpa             VARCHAR(5)   DEFAULT NULL,
    risk_score      TINYINT UNSIGNED DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── EXIT INTERVIEWS ────────────────────────────────────────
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

-- ─── INSTRUCTOR (extended profile) ─────────────────────────────
CREATE TABLE IF NOT EXISTS teachers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL UNIQUE,
    date_of_birth   DATE         DEFAULT NULL,
    phone           VARCHAR(20)  DEFAULT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── EDIT LOGS ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS student_edit_log (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    teacher_id       INT UNSIGNED NOT NULL,
    student_user_id  INT UNSIGNED NOT NULL,
    attendance_pct   DECIMAL(5,2) DEFAULT NULL,
    gpa              VARCHAR(5)   DEFAULT NULL,
    risk_score       TINYINT UNSIGNED DEFAULT NULL,
    edited_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (student_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── INTERVENTIONS ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS interventions (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id   INT UNSIGNED NOT NULL,
    teacher_id   INT UNSIGNED NOT NULL,
    notes        TEXT         NOT NULL,
    type         ENUM('written_exam','actual_oral_examination','question_answer','case_study_feasibility_study','uaqtea_tesda','tes','tdp','merit_scholarship','coco_levy_scholarship','sm_scholarship','dost_scholarship','tingog_scholarship','lgu_scholarship','dswd_scholarship') NOT NULL DEFAULT 'written_exam',
    status       ENUM('open','in_progress','resolved') DEFAULT 'open',
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (teacher_id) REFERENCES users(id)    ON DELETE CASCADE
) ENGINE=InnoDB;

-- Keep existing installations synchronized with the current intervention types.
ALTER TABLE interventions
    MODIFY COLUMN type ENUM('written_exam','actual_oral_examination','question_answer','case_study_feasibility_study','uaqtea_tesda','tes','tdp','merit_scholarship','coco_levy_scholarship','sm_scholarship','dost_scholarship','tingog_scholarship','lgu_scholarship','dswd_scholarship') NOT NULL DEFAULT 'written_exam';

-- ─── TEACHER INVITES (Unique Codes) ──────────────────────────
CREATE TABLE IF NOT EXISTS teacher_invites (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code       VARCHAR(20) NOT NULL UNIQUE,
    is_used    TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
