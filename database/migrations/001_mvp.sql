-- Meridian HR – Datenbankschema (MVP)
-- Läuft auf MariaDB 10.4+ / MySQL 8 und (für Entwicklung/Tests) auf SQLite.
-- Platzhalter werden von bin/install.php je Treiber ersetzt:
--   {PK}     -> Primärschlüssel mit Auto-Increment
--   {ENGINE} -> Tabellenoptionen (nur MariaDB)
-- Alle Zeitstempel werden in UTC als 'Y-m-d H:i:s' gespeichert.

CREATE TABLE hr_companies (
  id {PK},
  name VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE hr_settings (
  company_id INT NOT NULL,
  skey VARCHAR(100) NOT NULL,
  svalue TEXT,
  PRIMARY KEY (company_id, skey)
) {ENGINE};

CREATE TABLE hr_locations (
  id {PK},
  company_id INT NOT NULL,
  name VARCHAR(190) NOT NULL,
  city VARCHAR(120) NOT NULL,
  country CHAR(2) NOT NULL,
  region VARCHAR(10) NULL,             -- z. B. Bundesland-Kürzel für Feiertage (BE, BY, …)
  lat DECIMAL(8,4) NOT NULL,
  lng DECIMAL(8,4) NOT NULL,
  timezone VARCHAR(64) NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'office',  -- office | site | client
  active TINYINT NOT NULL DEFAULT 1
) {ENGINE};

CREATE TABLE hr_departments (
  id {PK},
  company_id INT NOT NULL,
  name VARCHAR(190) NOT NULL,
  color VARCHAR(7) NOT NULL DEFAULT '#3b6cf6'
) {ENGINE};

CREATE TABLE hr_employees (
  id {PK},
  company_id INT NOT NULL,
  personnel_no VARCHAR(40) NULL,
  first_name VARCHAR(120) NOT NULL,
  last_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(60) NULL,
  job_title VARCHAR(190) NULL,
  department_id INT NULL,
  location_id INT NULL,
  manager_id INT NULL,
  languages VARCHAR(190) NULL,
  entry_date DATE NULL,
  exit_date DATE NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active',   -- active | onboarding | left
  city_consent TINYINT NOT NULL DEFAULT 0,        -- Einwilligung Stadt-Modus
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_emp_company ON hr_employees (company_id);
CREATE INDEX idx_emp_manager ON hr_employees (manager_id);

-- Besonders schützenswerte Felder (IBAN, Steuer-ID, SV-Nr., Geburtsdatum, Gehalt, Notfallkontakt)
-- werden einzeln verschlüsselt (libsodium secretbox) abgelegt.
CREATE TABLE hr_employee_fields (
  employee_id INT NOT NULL,
  field_key VARCHAR(60) NOT NULL,
  value_enc TEXT NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (employee_id, field_key)
) {ENGINE};

CREATE TABLE hr_contracts (
  id {PK},
  employee_id INT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,              -- Befristung
  probation_end DATE NULL,
  weekly_hours DECIMAL(5,2) NOT NULL DEFAULT 40,
  vacation_days DECIMAL(5,1) NOT NULL DEFAULT 30,
  work_model VARCHAR(30) NOT NULL DEFAULT 'fulltime',  -- fulltime | parttime | minijob | working_student
  cost_center VARCHAR(40) NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_contract_emp ON hr_contracts (employee_id);

CREATE TABLE hr_users (
  id {PK},
  company_id INT NOT NULL,
  employee_id INT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(30) NOT NULL DEFAULT 'employee',
  locale VARCHAR(5) NOT NULL DEFAULT 'de',
  active TINYINT NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE UNIQUE INDEX uq_user_email ON hr_users (email);

CREATE TABLE hr_login_attempts (
  id {PK},
  ip_hash VARCHAR(64) NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_login_ip ON hr_login_attempts (ip_hash, created_at);

-- Zeiterfassung
CREATE TABLE hr_time_entries (
  id {PK},
  employee_id INT NOT NULL,
  started_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  work_place VARCHAR(20) NOT NULL DEFAULT 'office',  -- office | home | client | travel
  location_id INT NULL,
  place_label VARCHAR(190) NULL,
  task_id INT NULL,
  note VARCHAR(255) NULL,
  source VARCHAR(20) NOT NULL DEFAULT 'web',         -- web | correction | import
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_time_emp ON hr_time_entries (employee_id, started_at);

CREATE TABLE hr_breaks (
  id {PK},
  time_entry_id INT NOT NULL,
  started_at DATETIME NOT NULL,
  ended_at DATETIME NULL
) {ENGINE};
CREATE INDEX idx_break_entry ON hr_breaks (time_entry_id);

CREATE TABLE hr_time_corrections (
  id {PK},
  employee_id INT NOT NULL,
  time_entry_id INT NULL,          -- NULL = Nachtrag einer fehlenden Buchung
  requested_start DATETIME NOT NULL,
  requested_end DATETIME NOT NULL,
  reason VARCHAR(500) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',   -- pending | approved | rejected
  decided_by INT NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

-- Aktuelle Anwesenheit für den Globus. Es gibt höchstens eine Zeile je Person und nur,
-- solange sie eingestempelt ist. Kein Verlauf, keine Rohkoordinaten.
CREATE TABLE hr_presence (
  employee_id INT NOT NULL PRIMARY KEY,
  company_id INT NOT NULL,
  status VARCHAR(20) NOT NULL,      -- office | home | client | travel | break
  location_id INT NULL,             -- angezeigter Standort (Standort-Modus)
  home_location_id INT NULL,        -- für Reise-Bögen
  city VARCHAR(120) NULL,           -- nur Stadt-Modus, auf Stadt gerundet
  lat DECIMAL(8,4) NULL,
  lng DECIMAL(8,4) NULL,
  task_label VARCHAR(190) NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};

-- Abwesenheiten
CREATE TABLE hr_absence_types (
  id {PK},
  company_id INT NOT NULL,
  code VARCHAR(30) NOT NULL,
  name_de VARCHAR(120) NOT NULL,
  name_en VARCHAR(120) NOT NULL,
  counts_vacation TINYINT NOT NULL DEFAULT 0,
  is_sensitive TINYINT NOT NULL DEFAULT 0,       -- Art nie für Teamleitung sichtbar (z. B. Krankheit)
  needs_approval TINYINT NOT NULL DEFAULT 1,
  color VARCHAR(7) NOT NULL DEFAULT '#22a06b'
) {ENGINE};

CREATE TABLE hr_absences (
  id {PK},
  employee_id INT NOT NULL,
  type_id INT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  half_day TINYINT NOT NULL DEFAULT 0,
  days DECIMAL(5,1) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'pending', -- pending | pending_hr | approved | rejected | cancelled | reported
  note VARCHAR(500) NULL,
  substitute_id INT NULL,
  decided_by INT NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_abs_emp ON hr_absences (employee_id, start_date);

-- Aufgaben (Grundlage für „woran arbeitet wer“ auf dem Globus)
CREATE TABLE hr_tasks (
  id {PK},
  company_id INT NOT NULL,
  assignee_id INT NOT NULL,
  created_by INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  project VARCHAR(120) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'open',   -- open | in_progress | done
  due_date DATE NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_task_assignee ON hr_tasks (assignee_id, status);

-- Mitarbeiterportal
CREATE TABLE hr_news (
  id {PK},
  company_id INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  body TEXT NOT NULL,
  location_id INT NULL,
  author_id INT NOT NULL,
  published_at DATETIME NOT NULL
) {ENGINE};

-- Protokolle
CREATE TABLE hr_audit_log (
  id {PK},
  company_id INT NOT NULL,
  user_id INT NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(60) NOT NULL,
  entity_id INT NULL,
  details TEXT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_audit_entity ON hr_audit_log (entity, entity_id);

-- Wer hat wann welche geschützten Daten einer Person angesehen?
CREATE TABLE hr_access_log (
  id {PK},
  company_id INT NOT NULL,
  user_id INT NOT NULL,
  employee_id INT NOT NULL,
  area VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_access_emp ON hr_access_log (employee_id, created_at);
