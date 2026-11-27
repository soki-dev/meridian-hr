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
