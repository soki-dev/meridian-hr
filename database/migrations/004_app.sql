-- Version 1.1: Android-App (API mit Token-Anmeldung), Benachrichtigungen in der App, Firebase-Push.

-- Angemeldete Geräte. Gespeichert wird nur der Hash des Tokens.
CREATE TABLE hr_api_tokens (
  id {PK},
  user_id INT NOT NULL,
  token_hash VARCHAR(64) NOT NULL,
  device_name VARCHAR(120) NULL,
  platform VARCHAR(20) NOT NULL DEFAULT 'android',
  app_version VARCHAR(20) NULL,
  push_token VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL
) {ENGINE};
CREATE INDEX idx_api_token_hash ON hr_api_tokens (token_hash);
CREATE INDEX idx_api_token_user ON hr_api_tokens (user_id);

-- Zwischenschritt der Anmeldung, wenn 2FA aktiv ist (5 Minuten gültig)
CREATE TABLE hr_api_challenges (
  id {PK},
  user_id INT NOT NULL,
  challenge_hash VARCHAR(64) NOT NULL,
  device_name VARCHAR(120) NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_api_challenge ON hr_api_challenges (challenge_hash);

-- Offline erfasste Stempelungen nur einmal verbuchen
CREATE TABLE hr_api_events (
  client_ref VARCHAR(64) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  result VARCHAR(255) NULL,
  created_at DATETIME NOT NULL
) {ENGINE};

-- Benachrichtigungen in der App (zusätzlich zu E-Mail und Push)
CREATE TABLE hr_notifications (
  id {PK},
  user_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  body TEXT NULL,
  link VARCHAR(255) NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_notifications_user ON hr_notifications (user_id, id);

-- Ausgehende Push-Nachrichten (Firebase), Versand wie bei Mails nach der Antwort bzw. per Cron
CREATE TABLE hr_push_queue (
  id {PK},
  company_id INT NOT NULL,
  token_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  body VARCHAR(255) NULL,
  link VARCHAR(255) NULL,
  attempts INT NOT NULL DEFAULT 0,
  last_error VARCHAR(255) NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL
) {ENGINE};
CREATE INDEX idx_push_pending ON hr_push_queue (sent_at, attempts);

ALTER TABLE hr_users ADD COLUMN notify_push TINYINT NOT NULL DEFAULT 1;
