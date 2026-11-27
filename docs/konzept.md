# Konzept: HR-Software mit Weltkugel („Soko HR“, Arbeitstitel)

> Ideensammlung für eine komplette HR-Software bzw. Website für Personalabteilungen. Herzstück ist die Weltkugel aus
> Soko-World: Personaler sehen, wo ihre eingestempelten Mitarbeitenden gerade arbeiten und woran sie sitzen.
> Drumherum alles, was eine HR-Abteilung im Alltag braucht. Stand: 27.11.2026, Grundlage für einen neuen Chat.

---

## 1. Vision in einem Satz

Eine HR-Plattform, die Personalarbeit **sichtbar** macht: Auf einem Live-Globus siehst du dein Team (nur während der
Arbeitszeit und nur so genau, wie es erlaubt ist), und mit einem Klick bist du in Personalakte, Zeiten, Urlaub,
Aufgaben, Recruiting, Onboarding, Entwicklung und Auswertungen.

**Leitprinzipien**
- **Privacy by Design:** Ortung nur eingestempelt, so grob wie möglich, transparent für die Mitarbeitenden.
- **Self-Service zuerst:** Mitarbeitende erledigen Anträge selbst, HR gibt frei statt abzutippen.
- **Alles an einem Ort:** keine Insellösungen für Urlaub, Zeiten, Dokumente und Bewerbungen.
- **Freigabe statt Automatik:** wie in Soko-World passiert nichts Rechtsrelevantes ohne Bestätigung durch einen Menschen.
- **Läuft auf Strato:** PHP + MariaDB, kein Build-Schritt, Cronjob für Hintergrundarbeit (wie die anderen Soko-Module).

---

## 2. Zielgruppen und Rollen

| Rolle | Sieht / darf |
|---|---|
| **Mitarbeitende** | Eigenes Profil, Stempeluhr, Urlaub/Abwesenheit beantragen, eigene Aufgaben, Dokumente, Gehaltsabrechnungen, Feedback, Lernen |
| **Teamleitung** | Ihr Team auf dem Globus, Anträge freigeben, Aufgaben verteilen, Schichten, 1:1-Gespräche, Team-Auswertungen |
| **Personaler / HR** | Alle Personalakten (je nach Bereich), Recruiting, On-/Offboarding, Verträge, Fristen, Auswertungen |
| **HR-Leitung** | Alles von HR + Einstellungen, Gehaltsdaten, Berichte, Freigabe-Workflows |
| **Geschäftsführung** | Kennzahlen-Dashboard (aggregiert), Personalkosten, Headcount |
| **Betriebsrat** (optional) | Einsicht in Betriebsvereinbarungs-Einstellungen, anonymisierte Auswertungen, Protokoll der Ortungs-Einstellungen |
| **Datenschutzbeauftragte** | Verarbeitungsverzeichnis, Zugriffsprotokolle, Löschfristen |
| **Admin (IT)** | Mandant, Standorte, SSO, Schnittstellen, Rechte |
| **Bewerbende** (extern) | Karriereseite, Bewerbung, Status, Termine |

Rechte fein steuerbar: pro Bereich (z. B. Gehalt nur HR-Leitung), pro Abteilung/Standort, pro Feld (z. B. Krankheitsdaten
nur eingeschränkt sichtbar).

---

## 3. Herzstück: Der Live-Globus

Wiederverwendung des Soko-World-Globus (eigenes WebGL, Tag/Nacht, Städte, Länder, Bögen).

**Was zu sehen ist**
- Eingestempelte Mitarbeitende als Punkte, gruppiert nach **Standort/Stadt** (Cluster mit Zahl), Farbe je Abteilung oder Status.
- Status: im Büro, mobil/Homeoffice, Kundentermin, Dienstreise (Bogen von Heimatstandort zum Reiseziel), Pause, Schicht.
- Klick auf Standort → Liste der Personen dort mit aktueller Aufgabe/Projekt, Ortszeit, Erreichbarkeit.
- Klick auf Person → Kurzprofil, heutige Aufgaben, Termine, Kontakt, Link zur Personalakte (je nach Recht).
- **Nicht eingestempelt = unsichtbar.** Ausgestempelt, krank, Urlaub: kein Punkt, höchstens „abwesend“ in der Liste (ohne Grund für Teamleitung).
- Ebenen: Standorte & Büros, Zeitzonen/Tag-Nacht, Dienstreisen, offene Stellen pro Standort, Recruiting-Pipeline je Land, Wetter/Warnungen (Reisesicherheit).
- Zeitleiste: „Wie war die Besetzung heute um 10 Uhr?“ – nur aggregiert, nicht als Bewegungsprofil.

**Ortsgenauigkeit (einstellbar, Standard: so grob wie möglich)**
1. **Standort-Modus (Standard):** Ort = zugewiesener Standort bzw. beim Einstempeln gewählter Arbeitsort (Büro Berlin, Homeoffice, Kunde München). Keine GPS-Daten.
2. **Stadt-Modus:** beim Einstempeln wird die Stadt ermittelt (Browser-Standort einmalig, auf Stadt gerundet) – nur mit Einwilligung.
3. **Live-Modus (nur Außendienst, nur mit Betriebsvereinbarung):** Position während der Arbeitszeit in Intervallen, gerundet, automatisch gelöscht.
- Mitarbeitende sehen jederzeit, **was** von ihnen gerade angezeigt wird („Du bist sichtbar als: Berlin, Büro“).
- Kein Bewegungsverlauf für Vorgesetzte, Rohdaten mit kurzer Löschfrist.

**Aufgaben auf dem Globus**
- Neben dem Punkt: aktuelle Aufgabe/Projekt aus dem Aufgabenmodul (oder Integration Jira/Asana/Soko Tasks).
- Filter: Projekt, Kunde, Abteilung, Skill („Wer spricht Spanisch und ist gerade in Südamerika?“).
- Einsatzplanung: Person per Drag & Drop einem Projekt/Standort zuordnen, Reise beantragen.

---

## 4. Module (Funktionsumfang)

### 4.1 Personalakte & Stammdaten
- Persönliche Daten, Kontakt, Notfallkontakt, Bankverbindung, Steuer-/SV-Daten (verschlüsselt, Feldrechte).
- Vertrag: Eintritt, Probezeit, Befristung, Arbeitszeitmodell, Stunden, Urlaubsanspruch, Gehalt, Kostenstelle, Standort.
- Historie aller Änderungen (wer, wann, was) – revisionssicher.
- Dokumente: Vertrag, Zeugnisse, Bescheinigungen, Abmahnungen (mit eigener Löschfrist), Zertifikate.
- Qualifikationen, Skills, Sprachen, Führerscheine – mit Ablaufdaten und Erinnerung.
- Organigramm (automatisch aus Vorgesetzten-Beziehungen), Stellvertretungen.
- Fristen-Radar: Probezeitende, Befristungsende, Jubiläen, auslaufende Zertifikate, Arbeitserlaubnis/Visum.

### 4.2 Zeiterfassung & Stempeluhr
- Ein-/Ausstempeln: Web, Handy (PWA/App), Terminal/Kiosk (QR/NFC), optional automatisch beim Login.
- Pausen, Projekte/Kostenstellen buchen, Arbeitsort wählen (Büro/Homeoffice/Kunde/Reise).
- Arbeitszeitkonten, Überstunden, Gleitzeit, Kernzeiten, Ampel bei Überschreitungen.
- Prüfung Arbeitszeitgesetz: max. Tagesarbeitszeit, Ruhezeiten, Pausenpflicht – Warnungen an MA und Teamleitung.
- Korrekturanträge mit Begründung und Freigabe (kein stilles Ändern).
- Monatsabschluss mit Bestätigung, Export für Lohnabrechnung.
- **Kopplung zum Globus:** nur wer eingestempelt ist, erscheint.

### 4.3 Abwesenheiten & Urlaub
- Urlaub, Gleittage, Sonderurlaub, Elternzeit, Fortbildung, Dienstreise.
- Krankmeldung (eAU-Abruf vorbereiten), Krankheitsgrund nie sichtbar für Teamleitung.
- Feiertage je Bundesland/Land, Resturlaub, Verfall, Übertrag.
- Team-Kalender, Abwesenheitsplaner, Mindestbesetzung, Konfliktwarnung.
- Freigabe-Workflow (Teamleitung → HR), Vertretung.

### 4.4 Schicht- & Einsatzplanung
- Schichtmodelle, Dienstpläne, Tauschbörse, Wunschzeiten.
- Bedarf je Standort/Tag, Qualifikationen als Voraussetzung.
- Einsatzplanung auf dem Globus (wer ist wo eingeplant).

### 4.5 Aufgaben, Ziele & Projekte
- Aufgaben je Person/Team, Status, Fälligkeit (oder Anbindung Soko Tasks / externe Tools).
- OKRs/Ziele mit Fortschritt, Verknüpfung zu Gesprächen.
- „Woran arbeitet wer gerade?“ als Grundlage für die Globus-Anzeige.

### 4.6 Recruiting (Bewerbermanagement)
- Stellen anlegen (mit Freigabe-Workflow und Budget), Stellenanzeigen-Generator (KI-Entwurf), Karriereseite, Multiposting-Vorbereitung.
- Bewerbungen: Pipeline (Kanban), Bewertungsbögen, Kommentare, Teamfeedback, Talentpool.
- Termine/Interviews mit Kalender, Videolink, Erinnerungen.
- Angebote/Verträge aus Vorlagen, E-Signatur.
- Datenschutz: Einwilligung Talentpool, automatische Löschung nach Frist (z. B. 6 Monate), AGG-konforme Bewertung (dokumentierte Kriterien).
- Globus-Ebene: offene Stellen und Bewerbende nach Land/Stadt.

### 4.7 Onboarding & Offboarding
- Checklisten je Rolle/Standort: Vertrag, Hardware, Zugänge, Schulungen, Paten/Buddy, erster Tag.
- Pre-Boarding-Portal für neue Mitarbeitende (Dokumente hochladen, Infos, Team kennenlernen).
- Aufgaben an IT, Facility, Teamleitung automatisch verteilen.
- Offboarding: Rückgabe Equipment, Zugänge sperren, Zeugnis, Exit-Gespräch, Resturlaub/Überstunden, Archivierung mit Fristen.

### 4.8 Performance & Entwicklung
- Mitarbeitergespräche (Vorlagen, Termine, Protokolle, Vereinbarungen), 1:1-Notizen.
- 360°-Feedback, Selbsteinschätzung, Kompetenzmodell.
- Entwicklungspläne, Karrierepfade, Nachfolgeplanung (Talent-Matrix).
- Lob/Kudos-Feed.

### 4.9 Lernen & Weiterbildung
- Schulungskatalog, Pflichtschulungen (Datenschutz, Arbeitsschutz) mit Nachweis und Erinnerung.
- Anbindung Soko Learn (Kurse, Quizze), externe Kurse mit Budget-Freigabe.
- Zertifikate mit Ablauf.

### 4.10 Vergütung & Payroll-Vorbereitung
- Gehaltsbänder, Gehaltshistorie, Erhöhungsrunden mit Budget, Boni, Sonderzahlungen.
- Lohnrelevante Änderungen sammeln → Export für Lohnbüro/Steuerberatung (z. B. DATEV-Format), keine eigene Lohnberechnung in v1.
- Gehaltsabrechnungen als Dokument an MA verteilen (Postfach).
- Equal-Pay-Auswertung (Entgelttransparenz), Personalkosten je Kostenstelle.

### 4.11 Reisen & Spesen
- Reiseantrag mit Ziel (→ Bogen auf dem Globus), Freigabe, Reiseplan.
- Reisekosten/Spesen erfassen, Belege hochladen, Verpflegungspauschalen je Land, Freigabe, Export.
- Reisesicherheit: wer ist gerade wo auf Dienstreise, Warnhinweise je Land, Notfallkontakt (Duty of Care).

### 4.12 Dokumente & E-Signatur
- Vorlagen (Vertrag, Änderungen, Bescheinigungen, Zeugnisse) mit Platzhaltern.
- Zeugnis-Generator (KI-Entwurf aus Bewertung, Freigabe durch HR).
- E-Signatur, digitale Personalakte, Lesebestätigungen für Richtlinien.

### 4.13 Benefits & Equipment
- Benefits-Katalog (Jobrad, Essenszuschuss, Altersvorsorge …), Anmeldung.
- Equipment/Assets: Laptop, Handy, Schlüssel – wer hat was, Rückgabe beim Offboarding.

### 4.14 Kommunikation & Mitarbeiterportal
- News/Ankündigungen je Standort/Abteilung, Richtlinien, FAQ, Wissensdatenbank.
- Umfragen/Pulse-Checks (anonym, Mindestgruppengröße).
- Ticket-Postfach „Frag HR“ (Anbindung Soko Support).
- Geburtstage/Jubiläen (nur mit Einwilligung).

### 4.15 Arbeitsschutz & Compliance
- Unterweisungen, Gefährdungsbeurteilungen, Ersthelfer/Brandschutz je Standort.
- Unfallmeldungen, BEM-Verfahren (stark eingeschränkte Rechte).
- Fristen & Nachweise (Arbeitserlaubnis, A1-Bescheinigung bei Auslandseinsatz).

### 4.16 Auswertungen & Dashboards
- Headcount, Fluktuation, Krankheitsquote (aggregiert), Überstunden, Urlaubsstand, Time-to-Hire, Kosten pro Einstellung, Personalkosten.
- Globus-Dashboard: Mitarbeitende je Land/Standort, Reisetätigkeit, offene Stellen.
- Mindestgruppengröße bei Auswertungen (keine Rückschlüsse auf Einzelne), Export CSV/XLSX.

### 4.17 KI-Assistent (wie Kaida)
- Entwürfe: Stellenanzeigen, Zeugnisse, Mails, Gesprächsvorbereitungen, Richtlinien-Zusammenfassungen.
- Fragen an die Daten („Wer hat diesen Monat zu viele Überstunden?“) – nur im Rahmen der Rechte der fragenden Person.
- **Keine automatischen Personalentscheidungen** (keine KI-Bewerberauswahl ohne Mensch), alles als Vorschlag mit Freigabe, Protokoll.

---

## 5. Datenschutz & Recht (zentral, früh mit Fachleuten klären)

Ortung von Beschäftigten ist in Deutschland/EU heikel. Die folgenden Punkte gehören ins Produkt **und** müssen rechtlich
geprüft werden (keine Rechtsberatung, Stand des Wissens):

- **DSGVO & Beschäftigtendatenschutz** (u. a. Art. 6, 9, 88 DSGVO, § 26 BDSG): Zweckbindung, Datenminimierung, Rechtsgrundlage je Datenart, besondere Kategorien (Gesundheit) stark geschützt.
- **Mitbestimmung:** Technische Einrichtungen, die zur Überwachung von Verhalten/Leistung geeignet sind, sind mitbestimmungspflichtig (§ 87 Abs. 1 Nr. 6 BetrVG) → **Betriebsvereinbarung**, Konfiguration dafür exportierbar.
- **Datenschutz-Folgenabschätzung (DSFA)** für Ortung und Leistungsauswertungen vorbereiten (Vorlage im Produkt).
- **Arbeitszeiterfassung:** Pflicht zur Erfassung der Arbeitszeit (BAG-Beschluss 2022) – gute Grundlage für Stempeluhr, aber Ortung ist davon getrennt zu begründen.
- **Arbeitszeitgesetz** (Höchstarbeitszeit, Ruhezeiten, Pausen), **Nachweisgesetz**, **AGG** im Recruiting, **Entgelttransparenz**, Aufbewahrungsfristen (z. B. steuer-/sozialversicherungsrelevante Unterlagen) vs. Löschpflichten.
- **Umsetzung im Produkt:** Rollen- und Feldrechte, Zugriffsprotokoll, Verschlüsselung sensibler Felder, Löschkonzept mit automatischen Fristen, Auskunft/Export für Betroffene (Art. 15), Hosting in der EU, AV-Vertrag-Vorlage, Transparenzseite für Mitarbeitende („Welche Daten sieht wer?“), Ortung standardmäßig aus/grob, Live-Ortung nur für freigegebene Gruppen.

---

## 6. Technik (Vorschlag, passend zu Soko-Solutions)

- **Stack:** PHP 8.1+, MariaDB, kein Framework, kein Build-Schritt, Strato-tauglich; Cronjob für Erinnerungen, Fristen, Exporte.
- **Wiederverwendung aus Soko:** Login/2FA, Rollen, Mailer, Audit-Log, Modul-Struktur, Globus (`globe.js`, Städte, Länderdaten), Kaida-Schnittstelle (KI), Soko Tasks, Learn, Support, Store-Wallet (nicht nötig).
- **Variante A:** als Soko-Modul(e) innerhalb von Soko-Solutions (schnell).
- **Variante B:** eigenständige Software mit Mandanten (mehrere Firmen), eigene Domain, Abo-Modell (für Verkauf an HR-Abteilungen).
- **Apps:** PWA für Stempeluhr/Self-Service zuerst; später Android (wie die anderen Soko-Apps).
- **Schnittstellen:** iCal/CalDAV, SSO (SAML/OIDC, Microsoft/Google), Lohn-Export (z. B. DATEV-Format), CSV-Import für Altdaten, Webhooks/REST-API, Slack/Teams-Benachrichtigungen.

**Datenmodell (grob)**
`hr_companies`, `hr_locations` (Stadt, Koordinaten, Zeitzone), `hr_departments`, `hr_employees`, `hr_contracts`,
`hr_employee_fields` (verschlüsselt), `hr_documents`, `hr_time_entries` (Ein/Aus, Pause, Arbeitsort, Projekt),
`hr_presence` (aktueller Status + grober Ort, kurze Löschfrist), `hr_absences`, `hr_shifts`, `hr_tasks`, `hr_goals`,
`hr_jobs`, `hr_candidates`, `hr_applications`, `hr_onboarding_*`, `hr_reviews`, `hr_trainings`, `hr_trips`, `hr_expenses`,
`hr_assets`, `hr_surveys`, `hr_access_log`, `hr_retention_rules`.

---

## 7. Design

- Look wie Soko-World (Kommandozentrale, Glas-Panels), aber **heller Modus Pflicht** (Büroalltag), DE/EN, barrierearm.
- Startseite je Rolle: Personaler → Globus + Aufgaben-Inbox (Anträge, Fristen); Mitarbeitende → Stempeluhr, Urlaubskonto, Aufgaben.
- Mobile-first für Stempeln und Anträge.

---

## 8. Roadmap-Vorschlag

| Phase | Inhalt |
|---|---|
| **MVP** | Stammdaten/Personalakte, Rollen & Rechte, Stempeluhr mit Arbeitsort, Globus (Standort-Modus), Urlaub & Abwesenheit, Aufgaben-Anzeige, Mitarbeiterportal, Audit-Log, Löschfristen |
| **Phase 2** | Recruiting + Karriereseite, On-/Offboarding, Dokumente & Vorlagen, Dienstreisen auf dem Globus, Auswertungen |
| **Phase 3** | Performance & Feedback, Lernen (Soko Learn), Schichtplanung, Spesen, Lohn-Export, KI-Assistent |
| **Phase 4** | Mandantenfähigkeit/Verkauf, SSO, Apps, Live-Ortung für Außendienst (mit BV), Benefits, Assets |

---

## 9. Offene Fragen für den nächsten Chat

1. Eigenständige Software (mit Mandanten, zum Verkaufen) oder Modul in Soko-Solutions?
2. Name? (Ideen: Soko HR, Soko People, Soko Atlas, Soko Crew, Soko Orbit)
3. Für welche Firmengröße zuerst (10, 100, 1.000+ Mitarbeitende)? Ein Land oder international?
4. Welche Ortsgenauigkeit soll angeboten werden (nur Standort / Stadt / Live für Außendienst)?
5. Woher kommen die Aufgaben auf dem Globus (eigenes Modul, Soko Tasks, Jira/Asana)?
6. Welche Module gehören ins MVP?
7. Lohnabrechnung selbst rechnen oder nur Export an Lohnbüro/DATEV?
8. Stempeln wie: Web, Handy, Terminal/NFC, automatisch?
9. Betriebsrat-Funktionen und DSFA-Vorlagen mitliefern?
10. Bezahlmodell (pro Mitarbeitendem/Monat, Pakete) – falls verkauft wird?
11. KI: welche Aufgaben darf sie übernehmen, welcher Anbieter (OpenRouter/Claude), Datenschutz der Prompts?
12. Apps: PWA reicht oder native Android/iOS?
13. Design: Kommandozentrale dunkel + heller Modus, oder klassisch hell?
14. Testdaten/Demo-Firma für Präsentationen?

---

## 10. Bewusst nicht (vorerst)

- Heimliche Ortung, Bewegungsprofile, Bildschirm-/Tastaturüberwachung, Produktivitäts-Scores einzelner Personen.
- Automatische Bewerberablehnung oder Kündigungsempfehlungen durch KI.
- Eigene Lohnsteuer-/SV-Berechnung im MVP (zu komplex, Haftung).
