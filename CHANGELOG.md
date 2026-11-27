# Änderungen

## 1.1.0 – Android-App
- **Android-App** (`dist/meridian-hr.apk`, Anleitung in `APP.md`): Stempeluhr mit Widget und Offline-Nachtrag, Urlaub & Abwesenheit, Spesen mit Belegfoto, Freigaben für Teamleitung/HR, Benachrichtigungen.
- **Push-Benachrichtigungen** über Firebase (optional): Einrichtung unter *Verwaltung → App & Push*, Test-Push, Dienstkonto verschlüsselt gespeichert. Ohne Push holt die App Neuigkeiten etwa alle 15 Minuten.
- **App-Schnittstelle** `/api/v1` mit Geräte-Token (Anmeldung inkl. 2FA, Pflicht je Rolle wird beachtet); Geräteübersicht für Admins und unter *Konto → Meine Geräte*; Passwortwechsel meldet alle Geräte ab.
- Benachrichtigungen erscheinen zusätzlich in der App; *Konto*: Push an-/abschalten.
- Die APK liegt dem Update-Paket bei und ist danach unter `…/app/meridian-hr.apk` herunterladbar.

## 1.0.1
- **Installation im Unterordner** (z. B. `deine-domain.de/hr/`): Links, Formulare, Weiterleitungen, Mails, Cron-URL und Globus berücksichtigen jetzt den Ordner. Vorher endete eine solche Installation nach dem Assistenten auf einer 404-Seite.
- Beim Update wird die gespeicherte Adresse (`base_url`) automatisch an den tatsächlichen Ordner angepasst.
- Robuster bei Servern, die `/public/` oder `/index.php` in der Adresse weiterreichen.
- Installer leert nach dem Entpacken den PHP-Cache (OPcache), damit sofort der neue Code läuft.

## 1.0.0
Erste Version für den Produktivbetrieb.

- **Installer & Updates:** `install.php` + ZIP-Paket – Assistent in Schritten, Update mit Admin-Login, automatischer Sicherung und Datenbank-Migrationen; sperrt und löscht sich danach selbst.
- **Module an/aus** im Installer und in der Verwaltung.
- **E-Mail-Benachrichtigungen** über SMTP (z. B. Strato) mit Warteschlange: Anträge, Freigaben, Bewerbungen (inkl. Eingangsbestätigung, Einladung, Absage), Spesen, Gespräche, Kudos, Erinnerungen.
- **Sicherheit:** Zwei-Faktor-Anmeldung (Authenticator-App) mit Wiederherstellungscodes und Pflicht je Rolle, „Passwort vergessen“, Einladungslinks statt Einmalpasswörtern, automatische Abmeldung, Kontoseite.
- **Performance & Feedback:** Mitarbeitergespräche mit Vorbereitung beider Seiten, Ziele/OKRs, 1:1-Notizen (private Notizen verschlüsselt), Kudos.
- **Spesen & Reisekosten:** Abrechnung je Dienstreise, Belege, Verpflegungspauschalen mit Mahlzeitenkürzung, Freigabe, Auszahlung, CSV-Export.
- **Cron per URL** für Strato-Cronjobs; Sicherungen und System-Übersicht in der Verwaltung.

## 0.2 – Phase 2
Recruiting mit Karriereseite, On-/Offboarding, Dokumente & Vorlagen, Richtlinien, Dienstreisen, Auswertungen, Organigramm, Equipment, Qualifikationen.

## 0.1 – MVP
Live-Globus, Stempeluhr, Urlaub & Abwesenheit, Personalakte, Aufgaben, Portal, Audit-Log, Löschfristen.
