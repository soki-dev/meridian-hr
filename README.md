# Meridian HR

HR-Plattform mit Live-Globus: Personaler und Teamleitungen sehen, **wo** eingestempelte Mitarbeitende gerade arbeiten und
**woran** sie sitzen. Das geschieht nur während der Arbeitszeit, nur so genau wie erlaubt und für die Mitarbeitenden jederzeit
nachvollziehbar. Drumherum gibt es das, was eine Personalabteilung im Alltag braucht.

**Installation auf Strato:** zwei Dateien hochladen, `install.php` im Browser öffnen – siehe [`INSTALL.md`](INSTALL.md).
Aktuelle Version: siehe [`VERSION`](VERSION), Änderungen in [`CHANGELOG.md`](CHANGELOG.md).

**Android-App** (ab 1.1.0): Stempeln mit Widget und offline, Urlaub, Spesen mit Belegfoto, Freigaben, Push – siehe [`APP.md`](APP.md), Quellcode in `android/`.

Grundlage ist das Konzept in [`docs/konzept.md`](docs/konzept.md). Welche offenen Fragen für das MVP wie entschieden wurden,
steht in [`docs/entscheidungen.md`](docs/entscheidungen.md).

## Was das MVP kann

| Bereich | Umfang |
|---|---|
| **Live-Globus** | Eigener Canvas-Globus mit Tag/Nacht, Standort-Markern (Statusring, Anzahl), Reisebögen, Filter (Name, Aufgabe, Sprache, Ort), Ortszeit je Standort, Aktualisierung alle 30 s |
| **Datenschutz am Globus** | Nur Eingestempelte; Standort-Modus als Standard, Stadt-Modus nur mit Firmen-Einstellung **und** Einwilligung; keine Rohkoordinaten, kein Verlauf; Namen nur für Teamleitung (eigenes Team) und HR |
| **Stempeluhr** | Ein-/Ausstempeln mit Arbeitsort (Büro, Homeoffice, Kunde, Dienstreise), Pausen, aktuelle Aufgabe, Wochensaldo, ArbZG-Prüfung (§§ 3–5), Korrektur- und Nachtragsanträge mit Freigabe, CSV-Export für die Lohnabrechnung |
| **Urlaub & Abwesenheit** | Anträge, Krankmeldung ohne Freigabe und ohne Diagnose, Resturlaub (anteilig), Feiertage DE (alle Bundesländer), AT und CH, Vertretung, Team-Kalender, Konfliktwarnung, Freigabe ein- oder zweistufig |
| **Personalakte** | Stammdaten, Vertrag, Fristen-Radar (Probezeit, Befristung, Jubiläen), verschlüsselte Felder (IBAN, Steuer-ID, SV-Nr., Gehalt …) mit Feldrechten, Zugriffsprotokoll, Änderungsverlauf |
| **Aufgaben** | Eigene und zugewiesene Aufgaben; „Daran arbeite ich“ erscheint auf dem Globus |
| **Portal** | Übersicht je Rolle, Neuigkeiten je Standort, Transparenzseite „Meine Sichtbarkeit“, Datenauskunft nach Art. 15 DSGVO (JSON) |
| **Verwaltung** | Standorte, Abteilungen, Zugänge & Rollen, Ortungs- und Freigabe-Einstellungen, Löschfristen, Audit-Log |
| **Sicherheit** | CSRF-Schutz, strikte CSP, Login-Drosselung, Passwort-Hashing, Session-Härtung, Rechte je Rolle, Bereich und Feld |

### Phase 2

| Bereich | Umfang |
|---|---|
| **Recruiting** | Stellen mit Freigabe-Workflow (Vier-Augen-Prinzip, Budget, Gehaltsspanne), Bewerbungs-Pipeline als Kanban, Bewertung nach dokumentierten, gewichteten Kriterien (gleich für alle, gesperrt nach erster Bewertung), Interviews mit iCal-Export, Notizen, Talentpool nur mit Einwilligung, manuelle Erfassung, automatische Löschung nach Frist |
| **Karriereseite** (öffentlich, `/karriere`) | Stellenliste mit Suche und Standortfilter, Initiativbewerbung, Upload (PDF/Word/Bild), Honeypot und Rate-Limit, Statusseite für Bewerbende mit Zurückziehen und Sofort-Löschen (Art. 17) |
| **Einstellung** | Ein Klick legt die Personalakte im Status „Onboarding“ an, übernimmt Führungskraft, Abteilung und Standort und startet die passende Checkliste. Bewerbungsunterlagen bleiben bewusst außerhalb der Akte. |
| **On-/Offboarding** | Checklisten-Vorlagen je Abteilung/Standort mit Fristen relativ zum Stichtag, Zuständigkeiten (HR, IT, Teamleitung, Facility, neue Person, Buddy), „Meine To-dos“, Fortschritt, Überfälligkeit. Offboarding erzeugt automatisch Rückgabe-Aufgaben für ausgegebenes Equipment. |
| **Dokumente** | Digitale Personalakte mit Uploads (außerhalb des Webroots, Typprüfung), Kategorien, eigene Löschfristen (z. B. Abmahnungen), Postfach für Mitarbeitende mit Lesestatus, eigene Nachweise hochladen |
| **Vorlagen** | Dokumentvorlagen mit Platzhaltern (`{{mitarbeiter.vorname}}` …), Vorschau, Anpassen, Ablage in der Akte. Werte werden immer maskiert, fehlende Werte markiert. |
| **Richtlinien** | Veröffentlichen mit Versionen und Lesebestätigung, Übersicht „wer fehlt noch“ |
| **Dienstreisen** | Antrag, Freigabe durch Teamleitung/HR, Bögen auf dem Globus, Reiseziel wird beim Einstempeln als „Dienstreise“ übernommen, Übersicht Reisesicherheit (Fürsorgepflicht, Zugriff protokolliert) |
| **Auswertungen** | Headcount nach Abteilung/Standort, Ein-/Austritte und Fluktuation, Krankheitsquote, Stundensaldo, Resturlaub, Recruiting-Trichter, Quellen, Time-to-Hire, CSV-Export. Sensible Kennzahlen nur ab einstellbarer Mindestgruppengröße. |
| **Organigramm** | Automatisch aus den Vorgesetzten-Beziehungen |
| **Equipment & Qualifikationen** | Wer hat was (Ausgabe/Rückgabe mit Verlauf), Zertifikate, Scheine und Arbeitserlaubnisse mit Ablaufdatum im Fristen-Radar |
| **Globus-Ebenen** | Offene Stellen je Standort, heutige Dienstreisen als Bögen und Zielpunkte |

Die Oberfläche gibt es auf Deutsch und Englisch, hell (Standard) und dunkel, und sie funktioniert auf dem Handy.

### Version 1.0 (Phase 3)

| Bereich | Umfang |
|---|---|
| **Installer & Updates** | `install.php` + ZIP: Systemprüfung, Datenbank, Firma mit Standorten/Abteilungen (oder Demo), Zugang, Module, Datenschutz/Sicherheit/Löschfristen, SMTP mit Testmail. Updates mit Admin-Login (inkl. 2FA), automatischer Sicherung, Migrationen und Aufräumen veralteter Dateien. Sperrt und löscht sich danach. |
| **Module an/aus** | 16 Bereiche einzeln schaltbar (Installer und Verwaltung); abgeschaltete Bereiche verschwinden aus Menü und sind gesperrt |
| **E-Mail** | Eigener SMTP-Client (z. B. `smtp.strato.de`), Warteschlange mit Wiederholung, Mails in der Sprache der Empfänger, abbestellbar (außer Sicherheitsmails). Benachrichtigungen u. a. für Anträge, Freigaben, Bewerbungen (Eingangsbestätigung mit Statuslink, Einladung, Absage), Spesen, Gespräche, Kudos |
| **Erinnerungen (Cron)** | Fällige On-/Offboarding-Schritte, ablaufende Zertifikate, liegengebliebene Anträge, vergessenes Ausstempeln, unbestätigte Richtlinien, anstehende Gespräche – jede nur einmal |
| **Sicherheit** | 2FA per Authenticator-App (RFC 6238, Wiederherstellungscodes, Wiederholungsschutz), Pflicht je Rolle, „Passwort vergessen“, Einladungslinks statt Einmalpasswörtern, automatische Abmeldung, Passwortregeln, Kontoseite |
| **Performance & Feedback** | Mitarbeitergespräche mit Vorlagen – beide Seiten bereiten sich vor und geben bewusst frei; Vereinbarungen, Bestätigung mit Anmerkung. Ziele/OKRs mit Schlüsselergebnissen, 1:1-Notizen (private Notizen verschlüsselt je Person), Kudos-Feed. Keine Scores, keine Rankings. |
| **Spesen** | Abrechnung je Dienstreise oder frei, Belege mit Fremdwährung, Verpflegungspauschalen je Land mit Mahlzeitenkürzung (Sätze pflegbar), Freigabe, Auszahlung, CSV-Export |
| **Betrieb** | Geheime Cron-URL, Sicherungen (Download in der Verwaltung), System-Übersicht mit Mail-Status, Wartungsmodus während Updates |

### Rollen

`employee` (Mitarbeitende), `lead` (Teamleitung), `hr`, `hr_lead`, `management`, `works_council` (Betriebsrat),
`dpo` (Datenschutz), `admin` (IT). Die IT-Administration verwaltet System und Zugänge, sieht aber **keine** Personalakten.
Bank-, Steuer-, SV- und Gehaltsdaten sieht nur die HR-Leitung. Die vollständige Matrix steht in
`src/Domain/Permissions.php` und ist für alle auf der Seite „Meine Sichtbarkeit“ einsehbar.

## Schnellstart (lokal)

Voraussetzung: PHP 8.1+ mit `pdo_sqlite` (lokal) bzw. `pdo_mysql` (Produktion) und `sodium`.

```bash
php bin/install.php --sqlite --demo
```

```bash
php -S localhost:8000 -t public public/index.php
```

Danach <http://localhost:8000> öffnen. Die Login-Seite zeigt Demo-Zugänge für jede Rolle (Passwort `meridian-demo`).
Alle Personen der Demo-Firma „Nordwind Logistik“ sind erfunden.

Nach einem Update bringt `php bin/migrate.php` die Datenbank auf den neuesten Stand (Migrationen unter `database/migrations/`).
Die Demo-Datenbank lässt sich so neu aufsetzen:

```bash
php bin/install.php --demo --force
```

## Tests

```bash
php tests/run.php
```

Gegen MariaDB/MySQL (wie auf Strato) – **die angegebene Datenbank wird dabei geleert**:

```bash
MERIDIAN_TEST_MYSQL="127.0.0.1:3306:meridian_test:benutzer:passwort" php tests/run.php
```

Die Tests laufen ohne Abhängigkeiten gegen eine SQLite-Datenbank im Speicher. Sie decken die Fachlogik ab (Feiertage,
Urlaubstage, ArbZG, Verschlüsselung) und vor allem die Datenschutzregeln: Wer sieht wen auf dem Globus, Krankheitsgründe,
Feldrechte, Freigabewege und Löschfristen. Dazu kommen die Abläufe aus Phase 2: von der Bewerbung bis zur Einstellung,
Vier-Augen-Freigabe, Löschung von Bewerbungen, Dateirechte, On-/Offboarding, Dienstreisen, Vorlagen und Mindestgruppengrößen.
Seit 1.0: 2FA (RFC-Testvektoren, Wiederholungsschutz), Einmal-Links, Module, Benachrichtigungen (Empfänger, keine sensiblen
Inhalte, Sprache, Abbestellung), Gesprächs-Sichtbarkeit, private 1:1-Notizen, Spesenpauschalen und -freigabe, Cron-Erinnerungen
und Sicherungen.

## Betrieb auf Strato (oder anderem Shared Hosting)

Ausführliche Anleitung mit allen Strato-Schritten: **[INSTALL.md](INSTALL.md)**. Kurzfassung:

1. Paket bauen (oder fertig aus `dist/` nehmen):
   ```bash
   php tools/build.php
   ```
2. `dist/meridian-hr-<version>.zip` und `dist/install.php` in den Hauptordner der (Sub-)Domain hochladen.
3. `https://deine-domain.de/install.php` öffnen und den Assistenten durchklicken.
4. Die angezeigte Cron-URL im Strato-Cronjob (stündlich) eintragen.
5. **`config/config.php` sichern** – sie enthält den Schlüssel für die verschlüsselten Felder.

Updates: neue ZIP + neue `install.php` hochladen, `install.php` öffnen, als HR-Leitung/IT anmelden, „Update starten“.

Alternativ per SSH: `php bin/install.php --host=… --db=… --user=… --pass=… --admin-email=… --admin-password=…`.

## Aufbau

```
public/            Webroot: index.php (Front-Controller), CSS, JS, Kartendaten
  assets/js/globe.js        Globus-Renderer (austauschbar, kleine API)
  assets/js/globe-page.js   Globus-Seite (Daten, Liste, Details)
src/Core/          DB, Auth, CSRF, Router, View, I18n, Crypto, Audit, Settings
src/Domain/        Fachlogik: TimeClock, Globe, Absences, Holidays, WorkTimeRules, Team, Permissions, Retention, …
src/Controller/    Seiten-Controller
templates/         PHP-Templates
lang/              de.php, en.php
database/migrations/ Schema-Migrationen für MariaDB und SQLite
storage/uploads/   Hochgeladene Dateien (nicht öffentlich, per .htaccess gesperrt)
bin/               install.php (CLI), migrate.php, cron.php
installer/         Quelle des Web-Assistenten (install.php)
tools/build.php    Baut dist/meridian-hr-<version>.zip + dist/install.php
dist/              Fertiges Upload-Paket für Strato
cron.php           Cronjob als Skript (alternativ zur Cron-URL)
tests/run.php      Testlauf (SQLite oder MariaDB)
```

Kein Framework, kein Build-Schritt, keine externen Skripte oder Schriften: Alles wird vom eigenen Server ausgeliefert.

## Lizenzhinweise

Die Landumrisse in `public/assets/data/land-110m.json` stammen von [Natural Earth](https://www.naturalearthdata.com/)
(gemeinfrei), aufbereitet aus dem npm-Paket `world-atlas` (ISC).
