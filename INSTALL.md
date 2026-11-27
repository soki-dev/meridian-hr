# Meridian HR auf Strato installieren

Du brauchst nur zwei Dateien aus dem Ordner `dist/`:

- `meridian-hr-<version>.zip` – das Programm
- `install.php` – der Installations- und Update-Assistent

> Die Menünamen im Strato-Kundenbereich ändern sich gelegentlich. Wenn ein Punkt anders heißt, hilft die Suche im Kundenmenü oder der Strato-Support.

## 1. Vorbereitung im Strato-Kundenmenü

1. **PHP-Version** auf 8.2 oder neuer stellen (Bereich *Hosting* bzw. *Datenbanken und Webspace* → *PHP-Version*).
2. **Datenbank anlegen** (*Datenbanken und Webspace* → *Datenbankverwaltung* → *Datenbank anlegen*).
   Notiere **Datenbankname** (z. B. `DB1234567`), **Benutzer** (z. B. `U1234567`), **Passwort** und den **Server** (meist `rdbms.strato.de`).
3. **Domain oder Subdomain** wählen, z. B. `hr.deine-firma.de`, und einen eigenen Ordner als Ziel einstellen (z. B. `/meridian-hr`).
   Ab Version 1.0.1 geht auch ein Unterordner einer bestehenden Domain, z. B. `deine-firma.de/hr/`.
4. **SSL** für diese (Sub-)Domain aktivieren (bei Strato inklusive), damit Passwörter verschlüsselt übertragen werden.
5. Optional, aber empfohlen: ein **E-Mail-Postfach** für den Versand anlegen, z. B. `hr@deine-firma.de`.

## 2. Hochladen

Lade `meridian-hr-<version>.zip` und `install.php` per SFTP/FTP (z. B. mit FileZilla) **in denselben Ordner** hoch, auf den die Domain zeigt.
Das ZIP nicht selbst entpacken – das übernimmt der Assistent.

## 3. Installations-Assistent

Öffne `https://hr.deine-firma.de/install.php` und folge den Schritten:

| Schritt | Was passiert |
|---|---|
| System | Prüft PHP-Version und Erweiterungen, entpackt das Paket |
| Datenbank | Verbindung zur Strato-Datenbank testen |
| Firma | Eigene Firma mit Standorten (Feiertage je Bundesland, Zeitzone, Globus-Position) und Abteilungen – oder Demo-Firma zum Ausprobieren |
| Zugang | Dein Login als HR-Leitung |
| Module | Bereiche an-/abschalten (Globus, Recruiting, Spesen …) |
| Datenschutz | Ortsgenauigkeit, 2FA-Pflicht je Rolle, automatische Abmeldung, Löschfristen |
| E-Mail | SMTP-Zugang (Strato: `smtp.strato.de`, Port 465 SSL) mit Testmail |
| Installieren | Schreibt `config/config.php`, legt die Datenbank an, sperrt und löscht den Assistenten |

**Wichtig:** `config/config.php` enthält den Schlüssel (`app_key`), mit dem IBAN, Gehalt usw. verschlüsselt sind. Lade diese Datei nach der Installation einmal per SFTP herunter und bewahre sie sicher auf.

## 4. Cronjob einrichten (stündlich)

Löschfristen, Erinnerungen und der Mailversand laufen im Hintergrund. Die geheime Cron-Adresse zeigt der Assistent am Ende an (und später unter *Verwaltung → System*):

```
https://hr.deine-firma.de/cron?token=…
```

- **Strato-Cronjob** (je nach Paket unter *Cronjob-Verwaltung*): Wenn dort eine URL eingetragen werden kann, diese Adresse stündlich aufrufen lassen.
  Wenn nur ein PHP-Skript ausgewählt werden kann: die Datei `cron.php` im Meridian-Ordner wählen.
- **Ohne Strato-Cronjob:** Einen externen Cron-Dienst die Adresse stündlich aufrufen lassen.

Unter *Verwaltung → System* siehst du, wann der Cronjob zuletzt gelaufen ist.

## 5. Erste Schritte nach der Installation

1. Anmelden, unter *Konto* die **Zwei-Faktor-Anmeldung** einrichten.
2. *Personal → Neue Person* anlegen und unter *Verwaltung → Zugänge* einladen (die Person bekommt eine Mail und setzt ihr Passwort selbst).
3. *Verwaltung*: Standorte, Abteilungen, Module, Datenschutz und Löschfristen prüfen.
4. *Spesen → Pauschalen*: Verpflegungspauschalen mit den aktuellen Sätzen abgleichen (die mitgelieferten Werte sind Beispiele).

## 6. Android-App (ab 1.1.0)

Nach dem Update steht unter *Verwaltung → App & Push* der Download-Link der App und die Server-Adresse für die App.
Push-Benachrichtigungen (Firebase) sind optional. Schritt-für-Schritt-Anleitung: **APP.md**.

## Update

1. Neue `meridian-hr-<version>.zip` **und** die neue `install.php` in denselben Ordner hochladen.
2. `https://hr.deine-firma.de/install.php` öffnen und als **HR-Leitung** oder **IT-Administration** anmelden (mit 2FA-Code, falls aktiv).
3. *Update starten*: Wartungsmodus → Sicherung der Datenbank → neue Dateien → Datenbank-Migrationen → fertig.
   `config/config.php`, hochgeladene Dateien und Sicherungen bleiben erhalten.
4. Der Assistent löscht sich danach selbst.

Sicherungen findest du unter *Verwaltung → Sicherungen* (Download) bzw. per SFTP in `storage/backups/`.
Hochgeladene Dateien liegen in `storage/uploads/` – diesen Ordner zusätzlich regelmäßig per SFTP sichern.

## Probleme?

| Meldung | Lösung |
|---|---|
| „Anmeldung an der Datenbank abgelehnt“ | Benutzer/Passwort aus der Strato-Datenbankverwaltung prüfen |
| „Datenbank-Server nicht erreichbar“ | Host `rdbms.strato.de`, Port 3306 |
| Seite zeigt „Kurze Wartung“ | Ein Update wurde abgebrochen: `install.php` erneut öffnen oder `storage/maintenance.flag` per FTP löschen |
| Testmail schlägt fehl | Postfach-Adresse als Benutzer, Passwort des Postfachs, Port 465 + SSL oder 587 + STARTTLS |
| Leere Seite / 500 | PHP-Version prüfen (mind. 8.1); `mod_rewrite` muss aktiv sein (bei Strato Standard) |
| 404-Seite direkt nach der Installation (Version 1.0.0 im Unterordner) | Paket 1.0.1 + neue `install.php` in denselben Ordner hochladen und `install.php` öffnen → Update |
| Assistent zeigt nach dem Hochladen noch die alte Version (oben rechts „Assistent x.y.z“) | Der Server hält PHP-Dateien kurz im Cache: 1–2 Minuten warten und die Seite neu laden |
| `install.php` liegt noch im Ordner | Per FTP löschen – solange sie da ist, zeigt die Verwaltung eine Warnung |
