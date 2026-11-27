-- Phase 3: E-Mail, Sicherheit (2FA, Passwort-Reset, Einladungen), Performance & Feedback, Spesen.

-- Benutzer: 2FA, Benachrichtigungen, Passwort-Tokens
ALTER TABLE hr_users ADD COLUMN totp_secret VARCHAR(255) NULL;
ALTER TABLE hr_users ADD COLUMN totp_enabled TINYINT NOT NULL DEFAULT 0;
ALTER TABLE hr_users ADD COLUMN recovery_codes TEXT NULL;
ALTER TABLE hr_users ADD COLUMN notify_email TINYINT NOT NULL DEFAULT 1;
ALTER TABLE hr_users ADD COLUMN password_changed_at DATETIME NULL;

-- Einmal-Links (Passwort vergessen, Einladung). Gespeichert wird nur der Hash.
CREATE TABLE hr_user_tokens (
  id {PK},
  user_id INT NOT NULL,
  purpose VARCHAR(20) NOT NULL,            -- reset | invite
  token_hash VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_tokens_hash ON hr_user_tokens (token_hash);

-- Ausgehende E-Mails (sofortiger Versand, sonst Wiederholung per Cron)
CREATE TABLE hr_mail_queue (
  id {PK},
  company_id INT NOT NULL,
  to_email VARCHAR(190) NOT NULL,
  to_name VARCHAR(190) NULL,
  subject VARCHAR(255) NOT NULL,
  body_text TEXT NOT NULL,
  body_html TEXT NULL,
  attempts INT NOT NULL DEFAULT 0,
  last_error VARCHAR(255) NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_mail_pending ON hr_mail_queue (sent_at, attempts);

-- Erinnerungen nur einmal versenden
CREATE TABLE hr_reminders_sent (
  rkey VARCHAR(120) NOT NULL PRIMARY KEY,
  created_at DATETIME NOT NULL
) {ENGINE};

-- Performance: Gesprächsvorlagen
CREATE TABLE hr_review_templates (
  id {PK},
  company_id INT NOT NULL,
  name VARCHAR(190) NOT NULL,
  questions TEXT NOT NULL,                 -- eine Frage pro Zeile; „# “ = Abschnitt
  created_at DATETIME NOT NULL
) {ENGINE};

-- Mitarbeitergespräche
CREATE TABLE hr_reviews (
  id {PK},
  company_id INT NOT NULL,
  employee_id INT NOT NULL,
  manager_id INT NOT NULL,                 -- Personalakte der führenden Person
  template_id INT NULL,
  title VARCHAR(190) NOT NULL,
  scheduled_at DATETIME NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'preparation',  -- preparation | meeting | completed | acknowledged
  questions TEXT NOT NULL,                 -- Kopie der Vorlage zum Zeitpunkt des Anlegens
  self_answers TEXT NULL,                  -- JSON, erst nach „Freigeben“ für die Führungskraft sichtbar
  manager_answers TEXT NULL,               -- JSON, erst nach „Freigeben“ für die Person sichtbar
  self_shared_at DATETIME NULL,
  manager_shared_at DATETIME NULL,
  agreements TEXT NULL,
  completed_at DATETIME NULL,
  acknowledged_at DATETIME NULL,
  employee_comment TEXT NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_reviews_emp ON hr_reviews (employee_id);

-- Ziele / OKRs
CREATE TABLE hr_goals (
  id {PK},
  company_id INT NOT NULL,
  employee_id INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  period VARCHAR(20) NOT NULL,             -- z. B. 2027-H1
  progress INT NOT NULL DEFAULT 0,         -- 0–100
  status VARCHAR(20) NOT NULL DEFAULT 'active',  -- active | done | dropped
  review_id INT NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_goals_emp ON hr_goals (employee_id);

CREATE TABLE hr_key_results (
  id {PK},
  goal_id INT NOT NULL,
  title VARCHAR(190) NOT NULL,
  target DECIMAL(12,2) NOT NULL DEFAULT 100,
  current_value DECIMAL(12,2) NOT NULL DEFAULT 0,
  unit VARCHAR(20) NULL
) {ENGINE};

-- 1:1-Notizen zwischen Führungskraft und Person
CREATE TABLE hr_one_on_ones (
  id {PK},
  company_id INT NOT NULL,
  employee_id INT NOT NULL,
  manager_id INT NOT NULL,
  meeting_date DATE NOT NULL,
  shared_notes TEXT NULL,                  -- für beide sichtbar
  private_notes TEXT NULL,                 -- nur für die verfassende Person (verschlüsselt)
  private_author_id INT NULL,
  action_items TEXT NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_oneonone ON hr_one_on_ones (employee_id, manager_id);

-- Kudos / Lob
CREATE TABLE hr_kudos (
  id {PK},
  company_id INT NOT NULL,
  from_employee_id INT NOT NULL,
  to_employee_id INT NOT NULL,
  value_tag VARCHAR(40) NULL,
  message VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

CREATE TABLE hr_kudos_reactions (
  kudos_id INT NOT NULL,
  employee_id INT NOT NULL,
  PRIMARY KEY (kudos_id, employee_id)
) {ENGINE};

-- Spesen
CREATE TABLE hr_per_diem_rates (
  id {PK},
  company_id INT NOT NULL,
  country CHAR(2) NOT NULL,
  label VARCHAR(120) NOT NULL,
  full_day DECIMAL(8,2) NOT NULL,          -- 24 Stunden abwesend
  partial_day DECIMAL(8,2) NOT NULL,       -- An-/Abreisetag bzw. > 8 Stunden
  valid_from DATE NOT NULL
) {ENGINE};

CREATE TABLE hr_expense_reports (
  id {PK},
  company_id INT NOT NULL,
  employee_id INT NOT NULL,
  trip_id INT NULL,
  title VARCHAR(190) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',  -- draft | submitted | approved | rejected | paid
  per_diem_total DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  submitted_at DATETIME NULL,
  decided_by INT NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_exp_emp ON hr_expense_reports (employee_id);

CREATE TABLE hr_expense_items (
  id {PK},
  report_id INT NOT NULL,
  expense_date DATE NOT NULL,
  category VARCHAR(20) NOT NULL,           -- transport | hotel | meals | other
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(10,2) NOT NULL,           -- in EUR
  original_amount DECIMAL(10,2) NULL,
  original_currency CHAR(3) NULL,
  file_id INT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

-- Verpflegungstage einer Abrechnung (mit Mahlzeitenkürzung)
CREATE TABLE hr_expense_days (
  id {PK},
  report_id INT NOT NULL,
  day DATE NOT NULL,
  country CHAR(2) NOT NULL,
  kind VARCHAR(10) NOT NULL,               -- full | partial
  breakfast TINYINT NOT NULL DEFAULT 0,
  lunch TINYINT NOT NULL DEFAULT 0,
  dinner TINYINT NOT NULL DEFAULT 0,
  amount DECIMAL(8,2) NOT NULL DEFAULT 0
) {ENGINE};
