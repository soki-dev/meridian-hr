-- Phase 2: Recruiting, On-/Offboarding, Dokumente & Vorlagen, Richtlinien, Dienstreisen,
-- Equipment, Qualifikationen.

-- Dateien (Personalakte, Bewerbungsunterlagen, erzeugte Dokumente). Gespeichert unter storage/uploads,
-- nie direkt über den Webserver erreichbar.
CREATE TABLE hr_files (
  id {PK},
  company_id INT NOT NULL,
  owner_type VARCHAR(20) NOT NULL,        -- employee | application
  owner_id INT NOT NULL,
  category VARCHAR(40) NOT NULL DEFAULT 'other',
  title VARCHAR(190) NOT NULL,
  stored_name VARCHAR(80) NOT NULL,
  original_name VARCHAR(190) NOT NULL,
  mime VARCHAR(100) NOT NULL,
  size INT NOT NULL,
  visible_to_employee TINYINT NOT NULL DEFAULT 0,
  uploaded_by INT NULL,
  delete_after DATE NULL,
  read_at DATETIME NULL,                  -- erstes Öffnen durch die Person (Postfach)
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_files_owner ON hr_files (owner_type, owner_id);

-- Recruiting
CREATE TABLE hr_jobs (
  id {PK},
  company_id INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  department_id INT NULL,
  location_id INT NULL,
  hiring_manager_id INT NULL,             -- Personalakte der zuständigen Führungskraft
  employment_type VARCHAR(30) NOT NULL DEFAULT 'fulltime',
  remote_ok TINYINT NOT NULL DEFAULT 0,
  description TEXT NULL,
  requirements TEXT NULL,
  offer TEXT NULL,
  salary_min INT NULL,
  salary_max INT NULL,
  show_salary TINYINT NOT NULL DEFAULT 1,  -- Entgelttransparenz
  headcount INT NOT NULL DEFAULT 1,
  budget_note VARCHAR(255) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',   -- draft | pending | open | paused | closed | rejected
  requested_by INT NULL,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  published_at DATETIME NULL,
  closed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};

-- Dokumentierte Bewertungskriterien je Stelle (AGG: gleiche Maßstäbe für alle)
CREATE TABLE hr_job_criteria (
  id {PK},
  job_id INT NOT NULL,
  name VARCHAR(190) NOT NULL,
  weight INT NOT NULL DEFAULT 1
) {ENGINE};

CREATE TABLE hr_candidates (
  id {PK},
  company_id INT NOT NULL,
  first_name VARCHAR(120) NOT NULL,
  last_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(60) NULL,
  city VARCHAR(120) NULL,
  country CHAR(2) NULL,
  profile_url VARCHAR(255) NULL,
  talent_pool_until DATE NULL,             -- nur mit Einwilligung
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE hr_applications (
  id {PK},
  company_id INT NOT NULL,
  job_id INT NULL,                         -- NULL = Initiativbewerbung
  candidate_id INT NOT NULL,
  stage VARCHAR(20) NOT NULL DEFAULT 'new',  -- new | screening | interview | offer | hired | rejected | withdrawn
  source VARCHAR(40) NULL,
  message TEXT NULL,
  salary_expectation INT NULL,
  available_from DATE NULL,
  rejection_reason VARCHAR(255) NULL,
  status_token VARCHAR(64) NOT NULL,
  hired_employee_id INT NULL,
  decided_at DATETIME NULL,
  delete_after DATE NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_app_job ON hr_applications (job_id, stage);
CREATE UNIQUE INDEX uq_app_token ON hr_applications (status_token);

CREATE TABLE hr_application_ratings (
  id {PK},
  application_id INT NOT NULL,
  user_id INT NOT NULL,
  criterion_id INT NOT NULL,
  score INT NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE hr_application_notes (
  id {PK},
  application_id INT NOT NULL,
  user_id INT NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE hr_interviews (
  id {PK},
  application_id INT NOT NULL,
  starts_at DATETIME NOT NULL,
  duration_min INT NOT NULL DEFAULT 60,
  place VARCHAR(255) NULL,                 -- Raum oder Videolink
  interviewers VARCHAR(255) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'planned',  -- planned | done | cancelled
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE hr_rate_limits (
  id {PK},
  bucket VARCHAR(40) NOT NULL,
  key_hash VARCHAR(64) NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_rate ON hr_rate_limits (bucket, key_hash, created_at);

-- On-/Offboarding
CREATE TABLE hr_checklist_templates (
  id {PK},
  company_id INT NOT NULL,
  kind VARCHAR(20) NOT NULL,               -- onboarding | offboarding
  name VARCHAR(190) NOT NULL,
  department_id INT NULL,
  location_id INT NULL
) {ENGINE};

CREATE TABLE hr_checklist_items (
  id {PK},
  template_id INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  responsible VARCHAR(20) NOT NULL,        -- hr | it | lead | facility | employee | buddy
  due_offset_days INT NOT NULL DEFAULT 0,  -- relativ zum Eintritts- bzw. Austrittsdatum
  sort INT NOT NULL DEFAULT 0
) {ENGINE};

CREATE TABLE hr_processes (
  id {PK},
  company_id INT NOT NULL,
  employee_id INT NOT NULL,
  kind VARCHAR(20) NOT NULL,
  template_id INT NULL,
  key_date DATE NOT NULL,
  buddy_id INT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'open',   -- open | done | cancelled
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL,
  completed_at DATETIME NULL
) {ENGINE};

CREATE TABLE hr_process_tasks (
  id {PK},
  process_id INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  responsible VARCHAR(20) NOT NULL,
  due_date DATE NOT NULL,
  done_at DATETIME NULL,
  done_by INT NULL,
  sort INT NOT NULL DEFAULT 0
) {ENGINE};
CREATE INDEX idx_ptask_process ON hr_process_tasks (process_id);

-- Dokumentvorlagen mit Platzhaltern
CREATE TABLE hr_document_templates (
  id {PK},
  company_id INT NOT NULL,
  name VARCHAR(190) NOT NULL,
  category VARCHAR(40) NOT NULL DEFAULT 'letter',
  body TEXT NOT NULL,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};

-- Richtlinien mit Lesebestätigung
CREATE TABLE hr_policies (
  id {PK},
  company_id INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  body TEXT NOT NULL,
  version INT NOT NULL DEFAULT 1,
  requires_ack TINYINT NOT NULL DEFAULT 1,
  published_at DATETIME NOT NULL,
  author_id INT NOT NULL
) {ENGINE};

CREATE TABLE hr_policy_acks (
  policy_id INT NOT NULL,
  version INT NOT NULL,
  employee_id INT NOT NULL,
  acknowledged_at DATETIME NOT NULL,
  PRIMARY KEY (policy_id, version, employee_id)
) {ENGINE};

-- Dienstreisen
CREATE TABLE hr_trips (
  id {PK},
  company_id INT NOT NULL,
  employee_id INT NOT NULL,
  destination_location_id INT NULL,
  destination_city VARCHAR(120) NOT NULL,
  destination_country CHAR(2) NOT NULL,
  lat DECIMAL(8,4) NOT NULL,
  lng DECIMAL(8,4) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  purpose VARCHAR(255) NOT NULL,
  transport VARCHAR(20) NOT NULL DEFAULT 'train',  -- train | plane | car | other
  estimated_cost INT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',   -- pending | approved | rejected | cancelled
  decided_by INT NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_trips_dates ON hr_trips (company_id, start_date, end_date);

-- Equipment
CREATE TABLE hr_assets (
  id {PK},
  company_id INT NOT NULL,
  type VARCHAR(30) NOT NULL,               -- laptop | phone | key | card | vehicle | other
  label VARCHAR(190) NOT NULL,
  serial_no VARCHAR(120) NULL,
  employee_id INT NULL,
  issued_at DATE NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE hr_asset_log (
  id {PK},
  asset_id INT NOT NULL,
  employee_id INT NULL,
  action VARCHAR(20) NOT NULL,             -- issued | returned
  user_id INT NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

-- Qualifikationen, Zertifikate, Arbeitserlaubnisse mit Ablaufdatum
CREATE TABLE hr_qualifications (
  id {PK},
  employee_id INT NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'certificate',   -- certificate | license | permit | training | skill
  name VARCHAR(190) NOT NULL,
  valid_until DATE NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_qual_emp ON hr_qualifications (employee_id);
