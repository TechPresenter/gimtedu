-- Zone-wise access (owner request 2026-12-14): zones, the state -> zone map, zones of each login, the zone of every lead,
-- application, student, contact message and hostel interest, and the history of zone changes. Rules: app/zones.php.
CREATE TABLE zones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  zone_key VARCHAR(30) NOT NULL COMMENT 'same keys as zones_list() of the website',
  name VARCHAR(80) NOT NULL,
  hq_city VARCHAR(80) NULL COMMENT 'proposed zonal office',
  color VARCHAR(20) NOT NULL DEFAULT '#2E5BFF',
  auto_assign TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'give new leads to the counsellors of the zone in turn',
  last_assigned_user_id INT UNSIGNED NULL COMMENT 'round-robin pointer',
  sort_order INT NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active|inactive',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_zones_key (zone_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE zone_states (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  state VARCHAR(80) NOT NULL COMMENT 'official name, see address_india_states()',
  zone_id INT UNSIGNED NULL COMMENT 'NULL = Head Office',
  office_city VARCHAR(80) NULL COMMENT 'proposed state office',
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_zone_states_state (state),
  KEY idx_zone_states_zone (zone_id),
  CONSTRAINT fk_zone_states_zone FOREIGN KEY (zone_id) REFERENCES zones(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_zones (
  user_id INT UNSIGNED NOT NULL,
  zone_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, zone_id),
  KEY idx_user_zones_zone (zone_id),
  CONSTRAINT fk_user_zones_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_zones_zone FOREIGN KEY (zone_id) REFERENCES zones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE zone_transfers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  record_type VARCHAR(30) NOT NULL COMMENT 'enquiries|admissions|students|contact_messages|hostel_interests|wa_contacts',
  record_id INT UNSIGNED NOT NULL,
  from_zone_id INT UNSIGNED NULL,
  to_zone_id INT UNSIGNED NULL,
  from_user_id INT UNSIGNED NULL,
  to_user_id INT UNSIGNED NULL,
  reason VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL COMMENT 'NULL = automatic',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_zone_transfers_record (record_type, record_id),
  KEY idx_zone_transfers_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users ADD COLUMN zone_access VARCHAR(10) NOT NULL DEFAULT 'all' COMMENT 'all = Head Office | zone = every record of the own zones | own = only records given to this person';
ALTER TABLE roles ADD COLUMN zone_level VARCHAR(10) NULL COMMENT 'limit that comes with the role: NULL = none | zone | own';
-- attendance of one zone is counted from the records (the counters on a sheet are for the whole class)
ALTER TABLE attendance_records ADD KEY idx_attrec_zone (attendance_id, person_type, person_id, status);
ALTER TABLE staff ADD COLUMN zone_id INT UNSIGNED NULL COMMENT 'posting; NULL = Head Office', ADD KEY idx_staff_zone (zone_id);

ALTER TABLE enquiries ADD COLUMN state VARCHAR(80) NULL AFTER city, ADD COLUMN zone_id INT UNSIGNED NULL COMMENT 'NULL = Head Office list' AFTER state,
  ADD COLUMN assigned_at DATETIME NULL AFTER assigned_to, ADD COLUMN escalated_at DATETIME NULL COMMENT 'the zonal head was told that nobody has called yet' AFTER assigned_at,
  ADD KEY idx_enquiries_zone (zone_id, status), ADD KEY idx_enquiries_first_call (status, escalated_at, assigned_at);
ALTER TABLE admissions ADD COLUMN zone_id INT UNSIGNED NULL AFTER state, ADD COLUMN assigned_at DATETIME NULL AFTER assigned_to, ADD KEY idx_admissions_zone (zone_id);
ALTER TABLE students ADD COLUMN zone_id INT UNSIGNED NULL AFTER state, ADD COLUMN counsellor_id INT UNSIGNED NULL COMMENT 'counsellor of the application' AFTER zone_id,
  ADD KEY idx_students_zone (zone_id), ADD KEY idx_students_counsellor (counsellor_id);
ALTER TABLE contact_messages ADD COLUMN state VARCHAR(80) NULL AFTER phone, ADD COLUMN zone_id INT UNSIGNED NULL AFTER state, ADD KEY idx_contact_messages_zone (zone_id);
ALTER TABLE hostel_interests ADD COLUMN zone_id INT UNSIGNED NULL AFTER state, ADD KEY idx_hi_zone (zone_id);
