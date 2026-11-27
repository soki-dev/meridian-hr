# Meridian HR – Android-App

Die App ergänzt die Weboberfläche für unterwegs:

| Bereich | Was geht in der App |
|---|---|
| **Stempeluhr** | Ein-/Ausstempeln mit Arbeitsort, Pause, Tages- und Wochenstunden, ArbZG-Hinweise |
| **Widget** | Status und Ein-/Ausstempeln mit einem Tipp direkt auf dem Startbildschirm |
| **Offline** | Ohne Netz gestempelt? Die App merkt sich Zeitpunkt und Reihenfolge und trägt nach, sobald wieder Verbindung besteht (bis 48 h, jede Stempelung genau einmal) |
| **Urlaub & Abwesenheit** | Urlaubskonto, Anträge stellen und zurückziehen; bei sensiblen Arten (z. B. Krankheit) keine Notiz |
| **Spesen** | Abrechnung anlegen (auch zu einer Dienstreise), Belege mit der Kamera fotografieren, einreichen |
| **Freigaben** | Teamleitung/HR: Urlaub, Spesen, Dienstreisen und Zeitkorrekturen genehmigen oder ablehnen |
| **Benachrichtigungen** | Liste in der App, Push aufs Handy (Firebase) oder – ohne Push – Abfrage etwa alle 15 Minuten |

Es gelten dieselben Rechte, Module und Datenschutzregeln wie im Browser. Abgeschaltete Module erscheinen nicht.

## 1. Server vorbereiten

Die App braucht **Meridian HR ab Version 1.1.0** auf dem Server:
`meridian-hr-1.1.0.zip` und die neue `install.php` hochladen, `install.php` öffnen → **Update**.

Danach steht unter *Verwaltung → App & Push*:

- die **Server-Adresse**, die in der App eingegeben wird
- der **Download-Link** der App (`…/app/meridian-hr.apk`, liegt im Update-Paket bei)
- die angemeldeten Geräte (jedes Gerät lässt sich dort abmelden)

## 2. App auf den Handys installieren

Die App ist nicht im Play Store, sondern wird direkt installiert:

1. Download-Link aus *Verwaltung → App & Push* an die Mitarbeitenden schicken (oder unter *Konto → Meine Geräte* antippen).
2. Auf dem Handy öffnen, `meridian-hr.apk` herunterladen und antippen.
3. Android fragt einmalig: **„Installation aus dieser Quelle zulassen“** → erlauben → *Installieren*.
4. App öffnen, Server-Adresse eingeben (z. B. `costotoon.com/hr`), mit E-Mail, Passwort und ggf. 2FA-Code anmelden.

Voraussetzung: Android 8.0 oder neuer.

**Widget:** Startbildschirm lange drücken → *Widgets* → *Meridian HR* → aufs Display ziehen.

**Sicherheit:**
- Verbindungen nur verschlüsselt (https). Die App speichert kein Passwort, sondern ein Geräte-Token, verschlüsselt mit dem Android-Keystore.
- Ein Passwortwechsel meldet alle Handys ab. Verlorenes Handy: unter *Konto → Meine Geräte* (oder als Admin unter *Verwaltung → App & Push*) abmelden.
- Ist für eine Rolle 2FA Pflicht, muss sie erst im Browser eingerichtet werden; vorher lässt die App keine Anmeldung zu.

## 3. Push-Benachrichtigungen einrichten (Firebase, optional)

Ohne Push funktioniert alles; neue Meldungen kommen dann beim Öffnen der App bzw. etwa alle 15 Minuten.
Für Sofort-Benachrichtigungen braucht ihr ein (kostenloses) Firebase-Projekt von Google:

1. <https://console.firebase.google.com> → **Projekt hinzufügen** (Google Analytics wird nicht benötigt).
2. Im Projekt: **Android-App hinzufügen** → Paketname **`de.meridianhr.app`** → *App registrieren*.
3. Die angebotene `google-services.json` herunterladen und mit einem Texteditor öffnen. Daraus in *Verwaltung → App & Push* eintragen:

   | Feld in Meridian | Wert in `google-services.json` |
   |---|---|
   | API-Key | `client[0].api_key[0].current_key` |
   | App-ID | `client[0].client_info.mobilesdk_app_id` |
   | Projekt-ID | `project_info.project_id` |
   | Sender-ID | `project_info.project_number` |

4. Firebase → ⚙ **Projekteinstellungen → Dienstkonten → „Neuen privaten Schlüssel generieren“** → die JSON-Datei in *Verwaltung → App & Push* bei **Dienstkonto-Schlüssel** hochladen → *Speichern*.
   Der Schlüssel wird verschlüsselt gespeichert und verlässt den Server nie.
5. **Test-Push an meine Geräte** – kommt die Nachricht an, ist alles fertig. Handys, die schon angemeldet waren, holen sich die Push-Einstellung beim nächsten Öffnen der App.

Die App braucht dafür **keine eigene Version**: Sie holt sich die Firebase-Werte von eurem Server.

**Datenschutz:** Push-Nachrichten laufen über Google-Server. Sie enthalten nur Betreff und einen kurzen Hinweis wie die E-Mails (z. B. „Dein Antrag wurde genehmigt“), nie Krankheitsgründe oder andere sensible Inhalte. Wer keinen Push möchte, schaltet ihn unter *Konto* ab. Bitte die Nutzung von Firebase in eure Datenschutzinformation aufnehmen.

## 4. Probleme?

| Meldung in der App | Lösung |
|---|---|
| „Unter dieser Adresse wurde kein Meridian HR gefunden“ | Adresse wie im Browser, ohne `/login` (z. B. `firma.de/hr`); Server auf 1.1.0 aktualisiert? |
| „Bitte melde dich erneut an“ | Passwort geändert oder Gerät abgemeldet – neu anmelden |
| Anmeldung klappt im Browser, App meldet sofort wieder ab | Sehr selten: der Hoster reicht Anmelde-Header nicht weiter. Die mitgelieferte `public/.htaccess` behebt das; prüfen, ob sie beim Hochladen mitkam |
| „Zwei-Faktor-Anmeldung ist Pflicht …“ | Erst im Browser unter *Konto* einrichten |
| Stempelung „nicht übertragen“ | Nachträge älter als 48 h oder überschneidend werden abgelehnt → im Browser eine Korrektur stellen |
| Keine Push-Nachrichten | *Verwaltung → App & Push → Test-Push*; in Android Mitteilungen für Meridian HR erlauben |

## 5. App selbst bauen (für Entwickler)

Quellcode: `android/` (Kotlin, Jetpack Compose). Voraussetzungen: JDK 17+, Android SDK (Plattform 36).

```bash
cd android
./gradlew testDebugUnitTest          # Unit-Tests + Bildschirm-Screenshots (Paparazzi)
./gradlew assembleRelease            # signierte APK (braucht keystore.properties, s. u.)
cd .. && php tools/build.php         # Server-Paket inkl. APK unter public/app/
```

**Signierschlüssel:** Updates einer installierten App müssen mit **demselben Schlüssel** signiert sein.
`android/keystore.properties` und `android/meridian-release.jks` liegen nicht im Repository – sicher aufbewahren (z. B. im Passwortmanager).
Format von `keystore.properties`:

```
storeFile=meridian-release.jks
storePassword=…
keyAlias=meridian
keyPassword=…
```

Weitere Tests: `MERIDIAN_E2E_SERVER=http://127.0.0.1:8000 ./gradlew testDebugUnitTest --tests '*ServerContractTest*'` prüft die App-Logik (Anmeldung, Stempeln, Offline-Warteschlange) gegen einen laufenden Server mit Demo-Daten (`php bin/install.php --sqlite --demo`).

Die Schnittstelle ist in `src/Api/Api.php` beschrieben (`/api/v1/…`, JSON, Bearer-Token).
