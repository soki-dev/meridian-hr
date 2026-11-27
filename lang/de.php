<?php
return [
    // Navigation & Barrierefreiheit
    'nav.dashboard' => 'Übersicht', 'nav.globe' => 'Globus', 'nav.time' => 'Stempeluhr', 'nav.absences' => 'Urlaub & Abwesenheit',
    'nav.calendar' => 'Team-Kalender', 'nav.tasks' => 'Aufgaben', 'nav.employees' => 'Personal', 'nav.inbox' => 'Freigaben',
    'nav.news' => 'Neuigkeiten', 'nav.privacy' => 'Meine Sichtbarkeit', 'nav.admin' => 'Verwaltung', 'nav.audit' => 'Protokolle',
    'nav.logout' => 'Abmelden',
    'a11y.skip' => 'Zum Inhalt springen', 'a11y.nav' => 'Hauptnavigation', 'a11y.menu' => 'Menü', 'a11y.theme' => 'Hell/Dunkel umschalten',

    // Rollen
    'role.employee' => 'Mitarbeitende', 'role.lead' => 'Teamleitung', 'role.hr' => 'Personal (HR)', 'role.hr_lead' => 'HR-Leitung',
    'role.management' => 'Geschäftsführung', 'role.works_council' => 'Betriebsrat', 'role.dpo' => 'Datenschutz', 'role.admin' => 'IT-Administration',

    // Allgemein
    'common.save' => 'Speichern', 'common.cancel' => 'Abbrechen', 'common.create' => 'Anlegen', 'common.edit' => 'Bearbeiten',
    'common.search' => 'Suchen', 'common.all' => 'Alle', 'common.none' => 'Keine Einträge', 'common.date' => 'Datum',
    'common.status' => 'Status', 'common.download' => 'Herunterladen', 'common.show' => 'anzeigen', 'common.yes' => 'Ja', 'common.no' => 'Nein',

    // Login
    'login.tagline' => 'Personalarbeit, sichtbar gemacht – datensparsam und transparent.',
    'login.email' => 'E-Mail', 'login.password' => 'Passwort', 'login.submit' => 'Anmelden',
    'login.failed' => 'Anmeldung fehlgeschlagen. Bitte Daten prüfen oder später erneut versuchen.',
    'login.demo_title' => 'Demo-Zugänge', 'login.demo_hint' => 'Demo-Firma „Nordwind Logistik“ – alle Personen sind erfunden. Passwort: {pw}',

    // Fehler
    'error.403' => 'Dafür fehlen dir die Rechte.', 'error.404' => 'Diese Seite gibt es nicht.', 'error.405' => 'Diese Aktion ist hier nicht erlaubt.',
    'error.419' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden und erneut versuchen.', 'error.home' => 'Zur Übersicht',
    'error.forbidden' => 'Dafür fehlen dir die Rechte.', 'error.not_found' => 'Nicht gefunden.',
    'error.no_employee' => 'Mit deinem Zugang ist keine Personalakte verknüpft.',

    // Übersicht
    'dash.hello' => 'Hallo {name}!', 'dash.headcount' => 'Beschäftigte', 'dash.present' => 'Gerade eingestempelt',
    'dash.travel' => 'Auf Dienstreise', 'dash.locations' => 'Standorte', 'dash.today' => 'Heute', 'dash.open_requests' => 'offene Anträge',
    'dash.review' => 'Jetzt prüfen', 'dash.deadlines' => 'Fristen-Radar (60 Tage)',
    'dash.globe_teaser' => 'Wo arbeitet dein Team gerade? Live, aber nur so genau wie nötig.',
    'deadline.probation' => 'Probezeit endet', 'deadline.fixed_term' => 'Befristung endet', 'deadline.anniversary' => '{y} Jahre im Unternehmen',

    // Arbeitsorte
    'place.office' => 'Im Büro', 'place.home' => 'Homeoffice', 'place.client' => 'Beim Kunden', 'place.travel' => 'Dienstreise', 'place.break' => 'Pause',

    // Stempeluhr
    'time.clock' => 'Stempeluhr', 'time.status' => 'Status', 'time.out' => 'Ausgestempelt', 'time.since' => 'seit {t} Uhr',
    'time.out_hint' => 'Du bist ausgestempelt und auf dem Globus nicht sichtbar.',
    'time.clock_in' => 'Einstempeln', 'time.clock_out' => 'Ausstempeln', 'time.break_start' => 'Pause beginnen', 'time.break_end' => 'Pause beenden',
    'time.clocked_in' => 'Eingestempelt. Schönen Arbeitstag!', 'time.clocked_out' => 'Ausgestempelt. Du bist jetzt nicht mehr sichtbar.',
    'time.break_started' => 'Pause gestartet.', 'time.break_ended' => 'Pause beendet.', 'time.already_in' => 'Du bist bereits eingestempelt.',
    'time.not_in' => 'Du bist nicht eingestempelt.', 'time.where' => 'Wo arbeitest du heute?', 'time.destination' => 'Standort / Reiseziel',
    'time.home_location' => 'Mein Standort', 'time.place_label' => 'Notiz zum Ort (optional)', 'time.place_label_ph' => 'z. B. Kunde Alpenmilch',
    'time.share_city' => 'Ungefähre Stadt einmalig teilen', 'time.share_city_hint' => 'Dein Browser-Standort wird auf die nächste Stadt gerundet; die Koordinaten werden nicht gespeichert.',
    'time.task' => 'Woran arbeitest du?', 'time.current_task' => 'Aktuelle Aufgabe', 'time.no_task' => '– keine Angabe –', 'time.task_set' => 'Aufgabe aktualisiert.',
    'time.visibility_hint' => 'Solange du eingestempelt bist, sehen Berechtigte deinen Standort und deine Aufgabe – nie GPS, nie einen Verlauf.',
    'time.week' => 'Diese Woche', 'time.target' => 'Soll: {h}', 'time.diff' => 'Saldo: {h}', 'time.worked' => 'gearbeitet',
    'time.history' => 'Letzte 14 Tage', 'time.entries' => 'Buchungen', 'time.breaks' => 'Pausen', 'time.checks' => 'ArbZG-Prüfung',
    'time.correct' => 'Korrektur', 'time.corrected' => 'korrigiert', 'time.correction' => 'Korrektur oder Nachtrag beantragen',
    'time.correction_hint' => 'Zeiten werden nie still geändert: Deine Teamleitung gibt die Korrektur frei, das Original bleibt im Protokoll.',
    'time.start' => 'Beginn', 'time.end' => 'Ende', 'time.reason' => 'Begründung', 'time.correction_send' => 'Antrag senden',
    'time.correction_sent' => 'Korrekturantrag gesendet.', 'time.correction_invalid' => 'Bitte Datum, Zeiten und eine Begründung angeben.',
    'time.my_corrections' => 'Meine Korrekturanträge', 'time.export' => 'Lohn-Export (CSV)',
    'arbzg.max_daily' => 'Über 10 Stunden gearbeitet ({h}) – § 3 ArbZG',
    'arbzg.break' => 'Pause zu kurz: {have} von {need} Minuten – § 4 ArbZG',
    'arbzg.rest' => 'Ruhezeit nur {h} statt 11 Stunden – § 5 ArbZG',

    // Abwesenheiten
    'absence.balance' => 'Urlaubskonto', 'absence.remaining' => 'Rest', 'absence.taken' => 'genehmigt', 'absence.pending' => 'beantragt',
    'absence.entitlement' => 'Anspruch dieses Jahr: {d} Tage', 'absence.remaining_of' => '{r} von {e} Tagen übrig',
    'absence.request' => 'Abwesenheit beantragen', 'absence.type' => 'Art', 'absence.from' => 'Von', 'absence.to' => 'Bis',
    'absence.half_day' => 'Halber Tag', 'absence.substitute' => 'Vertretung', 'absence.note' => 'Notiz (optional)',
    'absence.sick_hint' => 'Krankmeldungen brauchen keine Freigabe. Gib keine Diagnose an – deine Teamleitung sieht nur „abwesend“.',
    'absence.submit' => 'Absenden', 'absence.notify_only' => 'nur melden', 'absence.mine' => 'Meine Abwesenheiten',
    'absence.period' => 'Zeitraum', 'absence.days' => 'Tage', 'absence.n_days' => '{d} Tage', 'absence.holidays' => 'Nächste Feiertage',
    'absence.requested' => 'Antrag gesendet.', 'absence.reported' => 'Gemeldet. Gute Besserung!', 'absence.cancelled' => 'Storniert.',
    'absence.cancel_confirm' => 'Wirklich stornieren?', 'absence.invalid_type' => 'Unbekannte Abwesenheitsart.',
    'absence.invalid_range' => 'Bitte einen gültigen Zeitraum angeben.', 'absence.overlap' => 'In diesem Zeitraum gibt es bereits eine Abwesenheit.',
    'absence.not_enough' => 'Nicht genug Resturlaub.', 'absence.not_open' => 'Dieser Antrag ist nicht mehr offen.',
    'absence.cannot_cancel' => 'Diese Abwesenheit kann nur HR stornieren.', 'absence.absent' => 'Abwesend',
    'calendar.pending' => 'gestrichelt = beantragt', 'calendar.privacy' => 'Gründe sensibler Abwesenheiten sind nur für HR sichtbar.',

    // Status
    'status.pending' => 'offen', 'status.pending_hr' => 'wartet auf HR', 'status.approved' => 'genehmigt', 'status.rejected' => 'abgelehnt',
    'status.cancelled' => 'storniert', 'status.reported' => 'gemeldet',

    // Aufgaben
    'task.mine' => 'Meine Aufgaben', 'task.none' => 'Keine offenen Aufgaben.', 'task.all' => 'Alle Aufgaben', 'task.due' => 'fällig',
    'task.current' => 'auf dem Globus', 'task.set_current' => 'Daran arbeite ich', 'task.set_current_hint' => 'Wird neben deinem Standort angezeigt, solange du eingestempelt bist.',
    'task.new' => 'Neue Aufgabe', 'task.title' => 'Titel', 'task.project' => 'Projekt', 'task.assignee' => 'Zuständig', 'task.myself' => 'Ich selbst',
    'task.team' => 'Offene Aufgaben im Team', 'task.created' => 'Aufgabe angelegt.', 'task.invalid' => 'Bitte einen Titel angeben.',
    'task.status.open' => 'offen', 'task.status.in_progress' => 'in Arbeit', 'task.status.done' => 'erledigt',

    // Personal
    'employee.new' => 'Neue Person', 'employee.edit' => 'Personalakte bearbeiten', 'employee.name' => 'Name', 'employee.first_name' => 'Vorname',
    'employee.last_name' => 'Nachname', 'employee.personnel_no' => 'Personalnummer', 'employee.email' => 'E-Mail', 'employee.phone' => 'Telefon',
    'employee.job_title' => 'Position', 'employee.department' => 'Abteilung', 'employee.location' => 'Standort', 'employee.manager' => 'Vorgesetzte(r)',
    'employee.languages' => 'Sprachen', 'employee.entry_date' => 'Eintritt', 'employee.exit_date' => 'Austritt', 'employee.count' => '{n} Personen',
    'employee.search_ph' => 'Name, Position, Personalnummer', 'employee.status.active' => 'aktiv', 'employee.status.onboarding' => 'Onboarding',
    'employee.status.left' => 'ausgeschieden', 'employee.contract' => 'Vertrag', 'employee.protected' => 'Geschützte Daten',
    'employee.encrypted' => 'verschlüsselt gespeichert', 'employee.access_logged' => 'Dein Zugriff auf diese Daten wurde protokolliert und ist für die Person sichtbar.',
    'employee.not_clocked_in' => 'Nicht eingestempelt.', 'employee.reports' => 'Team', 'employee.history' => 'Änderungsverlauf',
    'employee.master_data' => 'Stammdaten', 'employee.protected_hint' => 'Diese Felder werden einzeln verschlüsselt gespeichert.',
    'employee.sensitive_only_lead' => 'Bank-, Steuer-, SV- und Gehaltsdaten pflegt nur die HR-Leitung.',
    'employee.saved' => 'Gespeichert.', 'employee.name_required' => 'Vor- und Nachname sind Pflicht.',
    'employee.manager_cycle' => 'Diese Person kann nicht vorgesetzt sein – sie ist bereits im Team unterstellt.',
    'contract.start' => 'Beginn', 'contract.end' => 'Befristet bis', 'contract.unlimited' => 'unbefristet', 'contract.probation' => 'Probezeit bis',
    'contract.hours' => 'Wochenstunden', 'contract.vacation' => 'Urlaubstage/Jahr', 'contract.model' => 'Arbeitszeitmodell', 'contract.cost_center' => 'Kostenstelle',
    'contract.model.fulltime' => 'Vollzeit', 'contract.model.parttime' => 'Teilzeit', 'contract.model.minijob' => 'Minijob', 'contract.model.working_student' => 'Werkstudent:in',
    'field.birth_date' => 'Geburtsdatum', 'field.private_address' => 'Privatadresse', 'field.emergency_contact' => 'Notfallkontakt',
    'field.iban' => 'IBAN', 'field.tax_id' => 'Steuer-ID', 'field.social_security' => 'SV-Nummer', 'field.salary_annual' => 'Jahresgehalt (€)',
    'label.created' => 'angelegt', 'label.contract' => 'Vertrag', 'label.first_name' => 'Vorname', 'label.last_name' => 'Nachname',
    'label.email' => 'E-Mail', 'label.phone' => 'Telefon', 'label.job_title' => 'Position', 'label.department_id' => 'Abteilung',
    'label.location_id' => 'Standort', 'label.manager_id' => 'Vorgesetzte(r)', 'label.languages' => 'Sprachen', 'label.entry_date' => 'Eintritt',
    'label.exit_date' => 'Austritt', 'label.status' => 'Status', 'label.personnel_no' => 'Personalnummer',

    // Freigaben
    'inbox.absences' => 'Abwesenheiten', 'inbox.corrections' => 'Zeitkorrekturen', 'inbox.empty' => 'Alles erledigt.',
    'inbox.approve' => 'Genehmigen', 'inbox.reject' => 'Ablehnen', 'inbox.note_ph' => 'Kommentar (optional)',
    'inbox.conflicts' => 'Gleichzeitig abwesend in der Abteilung', 'inbox.new_entry' => 'Nachtrag',
    'inbox.absence_approved' => 'Genehmigt.', 'inbox.absence_rejected' => 'Abgelehnt.', 'inbox.absence_pending_hr' => 'Freigegeben, wartet jetzt auf HR.',
    'inbox.correction_approved' => 'Korrektur übernommen.', 'inbox.correction_rejected' => 'Korrektur abgelehnt.',

    // Globus
    'globe.aria' => 'Interaktiver Globus mit Standorten und eingestempelten Mitarbeitenden', 'globe.spin' => 'Drehen an/aus',
    'globe.privacy_note' => 'Nur eingestempelte Personen, nur auf Standort- oder Stadtebene, ohne Verlauf.',
    'globe.overview' => 'Live-Überblick', 'globe.filter' => 'Filtern', 'globe.filter_ph' => 'Name, Aufgabe, Sprache, Standort …',
    'globe.locations' => 'Standorte', 'globe.present' => 'eingestempelt', 'globe.people' => 'weitere', 'globe.none_here' => 'Gerade niemand eingestempelt.',
    'globe.only_counts' => 'Du siehst hier nur Zahlen. Namen sehen Teamleitung (eigenes Team) und HR.', 'globe.working_on' => 'Arbeitet an',
    'globe.local_time' => 'Ortszeit', 'globe.profile' => 'Personalakte', 'globe.back' => 'Alle Standorte', 'globe.travel' => 'Dienstreisen',
    'globe.team' => 'Mein Team', 'globe.team_present' => 'eingestempelt', 'globe.team_absent' => 'abwesend', 'globe.team_off' => 'nicht eingestempelt',
    'globe.me' => 'Du', 'globe.languages' => 'Sprachen',

    // Transparenz
    'privacy.visible_as' => 'Du bist gerade sichtbar als', 'privacy.invisible' => 'Nicht sichtbar – du bist ausgestempelt.',
    'privacy.details' => 'Was sehen andere von mir?', 'privacy.visible_to' => 'Sichtbar für: deine Teamleitung und HR (mit Aufgabe), alle anderen nur als Zahl am Standort.',
    'privacy.rule_clocked_in' => 'Sichtbar nur, solange du eingestempelt bist.', 'privacy.rule_coarse' => 'Nur Standort bzw. Stadt – keine GPS-Daten, keine Privatadresse.',
    'privacy.rule_no_history' => 'Kein Bewegungsverlauf: Beim Ausstempeln wird dein Anzeigeort sofort gelöscht.',
    'privacy.rule_no_reason' => 'Abwesenheitsgründe wie Krankheit sieht deine Teamleitung nicht.',
    'privacy.my_data' => 'Meine Daten', 'privacy.export' => 'Auskunft herunterladen (JSON)', 'privacy.export_hint' => 'Alle über dich gespeicherten Daten nach Art. 15 DSGVO.',
    'privacy.city_mode' => 'Stadt-Modus', 'privacy.city_mode_hint' => 'Bei Kundenterminen und Reisen darfst du freiwillig deine ungefähre Stadt teilen. Widerruf jederzeit.',
    'privacy.consent' => 'Einwilligen', 'privacy.withdraw' => 'Einwilligung widerrufen', 'privacy.consent_given' => 'Einwilligung gespeichert.',
    'privacy.consent_withdrawn' => 'Einwilligung widerrufen.', 'privacy.who_sees' => 'Wer darf was?', 'privacy.settings' => 'Einstellungen der Firma',
    'privacy.live_mode' => 'Live-Ortung (Außendienst)', 'privacy.live_off' => 'nicht verfügbar', 'privacy.retention' => 'Löschfristen',
    'privacy.days' => '{d} Tage', 'privacy.presence' => 'Anzeigeort auf dem Globus', 'privacy.presence_deleted' => 'beim Ausstempeln',
    'privacy.access_log' => 'Zugriffe auf geschützte Daten', 'privacy.access_log_hint' => 'Wer (Rolle) hat wann deine geschützten Daten geöffnet?',
    'cap.globe.view' => 'Globus (Zahlen je Standort)', 'cap.globe.names_team' => 'Namen & Aufgaben des eigenen Teams', 'cap.globe.names_all' => 'Namen & Aufgaben aller',
    'cap.employees.view_team' => 'Personalakten des Teams (Basis)', 'cap.employees.view_all' => 'Alle Personalakten', 'cap.employees.sensitive' => 'Bank, Steuer, SV, Gehalt',
    'cap.absences.see_type' => 'Abwesenheitsgrund', 'cap.time.export' => 'Zeiten exportieren', 'cap.reports.view' => 'Auswertungen (aggregiert)',
    'cap.audit.view' => 'Protokolle',
    'precision.location' => 'Nur Standort (empfohlen)', 'precision.city' => 'Stadt (mit Einwilligung)',
    'setting.globe.max_precision' => 'Ortsgenauigkeit', 'setting.globe.employees_see_names' => 'Mitarbeitende sehen Namen von Kolleg:innen auf dem Globus',
    'setting.absence.two_step' => 'Zweistufige Freigabe (Teamleitung → HR)',
    'setting.retention.audit_days' => 'Änderungsprotokoll', 'setting.retention.access_days' => 'Zugriffsprotokoll',
    'setting.retention.login_attempts_days' => 'Fehlgeschlagene Logins', 'setting.retention.rejected_absences_days' => 'Abgelehnte/stornierte Anträge',
    'setting.retention.time_entries_days' => 'Zeitbuchungen',

    // Neuigkeiten
    'news.none' => 'Keine Neuigkeiten.', 'news.new' => 'Neuigkeit veröffentlichen', 'news.title' => 'Titel', 'news.body' => 'Text',
    'news.audience' => 'Für', 'news.everyone' => 'alle Standorte', 'news.publish' => 'Veröffentlichen', 'news.published' => 'Veröffentlicht.',
    'news.invalid' => 'Titel und Text sind Pflicht.',

    // Verwaltung
    'admin.settings' => 'Einstellungen', 'admin.globe' => 'Globus & Ortung', 'admin.saved' => 'Gespeichert.', 'admin.invalid' => 'Bitte Eingaben prüfen.',
    'admin.bv_hint' => 'Änderungen an der Ortung sind mitbestimmungspflichtig (§ 87 Abs. 1 Nr. 6 BetrVG) und werden protokolliert.',
    'admin.departments' => 'Abteilungen', 'admin.new_department' => 'Neue Abteilung', 'admin.color' => 'Farbe', 'admin.name' => 'Name',
    'admin.locations' => 'Standorte', 'admin.new_location' => 'Neuer Standort', 'admin.city' => 'Stadt', 'admin.country' => 'Land',
    'admin.region' => 'Bundesland', 'admin.timezone' => 'Zeitzone', 'admin.users' => 'Zugänge & Rollen', 'admin.role' => 'Rolle',
    'admin.last_login' => 'Letzter Login', 'admin.active' => 'aktiv', 'admin.locked' => 'gesperrt', 'admin.new_user' => 'Zugang anlegen',
    'admin.email_from_record' => 'aus Personalakte', 'admin.not_self' => 'Die eigene Rolle kannst du nicht ändern.',
    'admin.user_invalid' => 'Person oder E-Mail ungültig bzw. schon vergeben.',
    'admin.user_created' => 'Zugang für {email} angelegt. Einmal-Passwort: {password} – bitte sicher weitergeben.',

    // Protokolle
    'audit.changes' => 'Änderungsprotokoll', 'audit.user' => 'Benutzer', 'audit.action' => 'Aktion', 'audit.object' => 'Objekt', 'audit.details' => 'Details',
    'audit.login' => 'Anmeldung', 'audit.employee.created' => 'Personalakte angelegt', 'audit.employee.updated' => 'Personalakte geändert',
    'audit.absence.requested' => 'Abwesenheit beantragt', 'audit.absence.approved' => 'Abwesenheit genehmigt', 'audit.absence.rejected' => 'Abwesenheit abgelehnt',
    'audit.absence.pending_hr' => 'Abwesenheit an HR weitergegeben', 'audit.absence.cancelled' => 'Abwesenheit storniert',
    'audit.time.corrected' => 'Zeit korrigiert', 'audit.time.added' => 'Zeit nachgetragen', 'audit.time.correction_requested' => 'Zeitkorrektur beantragt',
    'audit.time.correction_rejected' => 'Zeitkorrektur abgelehnt', 'audit.time.exported' => 'Zeiten exportiert',
    'audit.consent.city_given' => 'Einwilligung Stadt-Modus', 'audit.consent.city_withdrawn' => 'Widerruf Stadt-Modus', 'audit.privacy.export' => 'Datenauskunft',
    'audit.news.published' => 'Neuigkeit veröffentlicht', 'audit.settings.changed' => 'Einstellungen geändert', 'audit.location.saved' => 'Standort gespeichert',
    'audit.department.saved' => 'Abteilung gespeichert', 'audit.user.created' => 'Zugang angelegt', 'audit.user.updated' => 'Zugang geändert',
    'audit.task.created' => 'Aufgabe angelegt', 'audit.retention.run' => 'Löschfristen ausgeführt',
];
