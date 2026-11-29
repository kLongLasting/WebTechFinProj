-- Only for a database you ALREADY imported before this change.
-- A fresh import of 312team-mulong-mid.sql already includes these columns.
-- Select your database in phpMyAdmin first (the one named in DB_NAME in .env), then run this.

ALTER TABLE exercises
    ADD COLUMN price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- Give the existing rows different dates so the newest/oldest sort is visible.
UPDATE exercises
SET created_at = DATE_ADD('2026-09-01 08:00:00', INTERVAL (exercise_id - 1) DAY);

-- Tables the backend uses that older copies of 312team-mulong-mid.sql did not create.
SET default_storage_engine = InnoDB;

CREATE TABLE IF NOT EXISTS custom_workouts (
    custom_workout_id INT AUTO_INCREMENT PRIMARY KEY,
    member_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    type VARCHAR(30) NOT NULL DEFAULT 'strength',
    duration INT NOT NULL DEFAULT 30,
    intensity ENUM('low','medium','high') DEFAULT NULL,
    kcal INT NOT NULL DEFAULT 0,
    exercises JSON DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id) REFERENCES members(member_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS membership_queue_reports (
    client_id VARCHAR(64) PRIMARY KEY,
    client_name VARCHAR(100) NOT NULL DEFAULT 'Unnamed Client',
    pending_memberships_js INT DEFAULT NULL,
    pending_memberships_db INT DEFAULT NULL,
    last_reported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
