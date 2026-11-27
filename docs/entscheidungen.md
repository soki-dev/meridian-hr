# Entscheidungen für das MVP

Das Konzept (`konzept.md`, Abschnitt 9) lässt 14 Fragen offen. Für den ersten Stand habe ich jeweils die vorsichtigste bzw.
einfachste Variante gewählt. Alles hier lässt sich später ändern. Bitte prüfen und korrigieren.

| # | Frage | Entscheidung im MVP | Später leicht änderbar? |
|---|---|---|---|
| 1 | Eigenständig oder Soko-Modul? | **Eigenständig**, aber mandantenfähig angelegt (`company_id` überall) und im Soko-Stil (PHP + MariaDB, kein Build). | Ja, Einbau als Modul möglich |
| 2 | Name | Arbeitstitel **„Meridian HR“** (wie das Repository); in `config.php` über `app_name` änderbar. | Ja |
| 3 | Firmengröße / Länder | Ausgelegt auf **50–500** Beschäftigte, mehrere Länder (Zeitzonen je Standort; Feiertage DE/AT/CH). | – |
| 4 | Ortsgenauigkeit | **Standort-Modus** als Standard. **Stadt-Modus** ist eingebaut (Firmen-Einstellung + Einwilligung der Person, Rundung auf die nächste Stadt). **Live-Modus nicht gebaut.** | Ja |
| 5 | Woher kommen die Aufgaben? | Eigenes kleines **Aufgabenmodul**; Schnittstelle zu Soko Tasks/Jira später. | Ja |
| 6 | MVP-Umfang | Laut Roadmap: Stammdaten, Rollen, Stempeluhr, Globus, Urlaub, Aufgaben, Portal, Audit-Log, Löschfristen. | – |
| 7 | Lohnabrechnung | **Nur CSV-Export** der Zeiten; kein DATEV-Format, keine eigene Berechnung. | Ja |
| 8 | Wie stempeln? | **Web** (auch mobil). Kein Terminal/NFC, keine App. | Ja |
| 9 | Betriebsrat & DSFA | Rollen **Betriebsrat** und **Datenschutz** existieren; Transparenzseite zeigt Rechte-Matrix, Ortungs-Einstellungen und Löschfristen; Änderungen daran landen im Audit-Log. **DSFA-/BV-Vorlagen fehlen noch.** | Ja |
| 10 | Bezahlmodell | Offen, nichts gebaut. | – |
| 11 | KI | **Nicht im MVP.** | – |
| 12 | Apps | Responsive Web reicht; **PWA** (Offline-Stempeln) wäre der nächste Schritt. | Ja |
| 13 | Design | Glas-Panels im Soko-Stil; **hell als Standard**, dunkel umschaltbar (und automatisch nach Systemeinstellung). | Ja |
| 14 | Demo-Daten | **Demo-Firma „Nordwind Logistik“** mit 52 erfundenen Personen an 10 Standorten und Zugängen für jede Rolle. | – |

## Bewusste Abweichungen bzw. Ergänzungen zum Konzept

- **Globus:** Den Soko-World-Globus (`globe.js`) gibt es in diesem Repository nicht. Darum steckt hier ein eigener, schlanker
  Canvas-Globus (Tag/Nacht, Marker, Bögen) mit kleiner API (`setMarkers`, `setArcs`, `focus`). Der Soko-Globus lässt sich
  später dahinter einsetzen.
- **Homeoffice** wird am Heimatstandort angezeigt, nie an einer Privatadresse.
- **Krankmeldung:** Das Notizfeld ist bei sensiblen Arten abgeschaltet, damit keine Diagnosen gespeichert werden.
- **IT-Administration** sieht keine Personalakten, nur System und Zugänge.
- **Mitarbeitende** sehen auf dem Globus standardmäßig nur Zahlen je Standort. Per Einstellung können sie auch Namen
  sehen, Aufgaben bleiben dann aber Teamleitung und HR vorbehalten.
- **Zweistufige Freigabe** (Teamleitung → HR) ist eingebaut, aber standardmäßig aus.

## Nächste sinnvolle Schritte

1. Rechtliche Prüfung: BV-Entwurf und DSFA-Vorlage für Ortung und Zeiterfassung, exportierbar aus den Einstellungen.
2. PWA für die Stempeluhr (offline stempeln, später synchronisieren).
3. 2FA und SSO (OIDC: Microsoft/Google).
4. Phase 2 der Roadmap: Recruiting mit Karriereseite, On-/Offboarding, Dokumente & Vorlagen, Dienstreisen mit Reiseantrag.
5. E-Mail-Benachrichtigungen (Anträge, Fristen) über den Cronjob.

## Phase 2: Entscheidungen

| Thema | Entscheidung |
|---|---|
| Karriereseite | Öffentlich unter `/karriere`, abschaltbar. Bei mehreren Firmen bestimmt `public_company_id` in der Konfiguration, welche gezeigt wird. |
| Bewerbungsdaten | Löschung 180 Tage nach Abschluss (einstellbar), Talentpool 2 Jahre nur mit Einwilligung. Bewerbende können jederzeit selbst zurückziehen oder alles sofort löschen. |
| Wer sieht Bewerbungen? | HR und die zuständige Führungskraft der Stelle. Die Geschäftsführung gibt Stellen frei, sieht aber keine Bewerbungsdaten. Absagen verschickt nur HR. |
| Bewertung | Kriterien je Stelle mit Gewichtung, nach der ersten Bewertung gesperrt (gleiche Maßstäbe, AGG). Keine KI, keine automatische Vorauswahl. |
| Stellenfreigabe | Vier-Augen-Prinzip: Die eigene Anfrage kann nur die Geschäftsführung selbst freigeben. |
| E-Mails | Noch kein Mailversand (Absagen, Einladungen, Erinnerungen). Interviews gibt es als `.ics`-Datei. Mailversand kommt mit dem Mailer aus Soko. |
| Dokumente | Erzeugte Dokumente werden als HTML abgelegt (druckbar, als PDF speicherbar über den Browser). Eine echte PDF-Erzeugung und E-Signatur sind offen. |
| Dateien | Nur PDF, Word, PNG, JPG bis 10 MB; Ablage außerhalb des Webroots; Gehaltsabrechnungen und Abmahnungen nur für HR und die Person selbst. |
| Reisesicherheit | Übersicht nur für HR, jeder Aufruf wird protokolliert. Reisehinweise verlinken auf das Auswärtige Amt (keine automatische Abfrage). |
| Auswertungen | Mindestgruppengröße 5 (einstellbar) für Krankheitsquote, Überstunden und Resturlaub. Keine Einzelauswertungen. Equal-Pay-Auswertung folgt mit Phase 3 (Vergütung). |

## Nächste Schritte nach Phase 2

1. Mailversand und Erinnerungen per Cronjob (neue Bewerbung, Interview, fällige Onboarding-Schritte, ablaufende Zertifikate)
2. Phase 3: Performance & Feedback, Lernen, Schichtplanung, Spesen, Lohn-Export (DATEV), KI-Assistent mit Freigabe
3. PDF-Erzeugung und E-Signatur für Verträge und Bescheinigungen
4. 2FA und SSO

## Version 1.0: Entscheidungen (Installer, Phase 3)

Abgestimmt über Rückfragen: Assistent in Schritten, alle Einstellungen im Installer, alles in einem Ordner, Installer sperrt
und löscht sich selbst, PHP 8.2+, Cron per URL, Upload als ZIP + `install.php`.

| Thema | Entscheidung |
|---|---|
| Installer | Eine eigenständige `install.php` entpackt das ZIP selbst (kein FTP-Entpacken nötig). Neuinstallation nur, solange keine `config/config.php` existiert; danach nur noch Updates mit Login als HR-Leitung oder IT-Admin (inkl. 2FA). |
| Absicherung | Nach Abschluss löscht sich der Assistent (und auf Wunsch das ZIP). Klappt das wegen Dateirechten nicht, zeigt die Verwaltung eine Warnung. Ohne Strato-Datenbankzugang lässt sich der Installer nicht missbrauchen. |
| Updates | Wartungsmodus → Datenbanksicherung → neue Dateien (Konfiguration, Uploads, Sicherungen bleiben) → veraltete Programmdateien laut Manifest entfernen → Migrationen → fertig. Kein Downgrade. |
| Datenbank | Getestet mit MariaDB 10.11 (wie Strato) und SQLite. Reservierte Wörter vermieden (z. B. `is_sensitive`). |
| E-Mail | Eigener SMTP-Client statt `mail()`, weil Strato für zuverlässigen Versand ein Postfach mit SMTP-Login braucht. Ohne Mail funktioniert alles weiter; Einladungslinks werden dann angezeigt. |
| 2FA | TOTP (Authenticator-App) mit Wiederherstellungscodes. Pflicht im Installer voreingestellt für HR, HR-Leitung und IT. Kein QR-Code (keine Fremdbibliothek); stattdessen Schlüssel zum Abtippen und ein Link, der die App auf dem Handy direkt öffnet. |
| Konten | Neue Zugänge bekommen eine Einladung per Mail und setzen ihr Passwort selbst – HR kennt nie ein Passwort. |
| Gespräche | Beide Seiten bereiten sich unabhängig vor und geben bewusst frei. HR sieht nur abgeschlossene Protokolle. Keine Punktwerte, keine Rankings, keine Leistungs-Scores (Konzept, Abschnitt 10). |
| Spesen | Pauschalen nach deutschem Muster mit Mahlzeitenkürzung. Die mitgelieferten Auslandssätze sind **Beispielwerte** – bitte mit den aktuellen BMF-Sätzen abgleichen (Verwaltung unter Spesen → Pauschalen). Keine Lohnsteuer-Berechnung. |
| Cron | Geheime URL (für den Strato-Cronjob oder externe Dienste) und alternativ `cron.php` als Skript. Jede Erinnerung wird nur einmal verschickt. |

## Offen / nächste Schritte

1. QR-Code für die 2FA-Einrichtung (ohne externe Dienste)
2. PDF-Erzeugung und E-Signatur
3. Schichtplanung, Lernen/Weiterbildung, Lohn-Export im DATEV-Format
4. SSO (Microsoft/Google), PWA für die Stempeluhr
5. Betriebsvereinbarungs- und DSFA-Vorlagen

## Android-App (1.1.0)

- **Native App statt Webview:** Kotlin + Jetpack Compose, damit Stempeln offline, ein Widget und die Kamera für Belege sauber funktionieren.
- **Eine APK für alle Server:** Die Server-Adresse wird beim ersten Start eingegeben; die Firebase-Konfiguration liefert der eigene Server (`/api/v1/info`). Keine `google-services.json` in der App.
- **Geräte-Token statt Passwort:** Anmeldung mit E-Mail, Passwort und ggf. 2FA ergibt ein zufälliges Token (90 Tage gleitend), auf dem Server nur als SHA-256 gespeichert, auf dem Handy mit dem Android-Keystore verschlüsselt. Passwortwechsel, Deaktivierung oder nachträgliche 2FA-Pflicht sperren es.
- **Offline-Stempeln:** Zeitpunkt des Tippens zählt; jede Stempelung hat eine `client_ref` und wird nur einmal verbucht. Nachträge bis 48 h, nicht vor der letzten Buchung, Pausen nur online; Quelle `app_offline` und Audit-Eintrag.
- **Push:** Firebase HTTP v1 mit Dienstkonto (JWT RS256, ohne Zusatzbibliotheken), Inhalt wie die Mail-Betreffzeile, nie Einmal-Links. Benachrichtigungen werden zusätzlich in der App gespeichert (180 Tage).
- **Verteilung:** Direkt-Installation (APK liegt dem Update-Paket bei). Play Store ist möglich, aber nicht nötig.

