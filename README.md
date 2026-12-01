# AGT-Kalender

Native App für **Nextcloud 35** zur Buchung von Atemschutzgeräten pro Kalenderwoche. Dieses Repository enthält den Quellcode direkt in der obersten Ebene; der Installationsordner der App muss `agtkalender` heißen.

## Funktionen

- Wochenkapazitäten und gesperrte Kalenderwochen administrativ verwalten.
- Buchungen für zugeordnete Feuerwehren über Nextcloud-Gruppen steuern.
- Gerätezahl in jeder von Abholung und Rückgabe berührten KW reservieren.
- Buchungen ändern oder mit Pflichtgrund stornieren; E-Mail an die buchende Person und die konfigurierte Adresse.
- Kalender als Leseansicht für angemeldete Nutzer ohne Feuerwehrzuordnung.
- Statistik zu Auslastung, Feuerwehren und Buchungsarten.

## Installation

1. Das Repository nach `<nextcloud>/apps-extra/agtkalender` klonen oder den mit `python3 scripts/build_release.py` erstellten ZIP-Inhalt dort entpacken. Falls `apps-extra` nicht als App-Verzeichnis eingerichtet ist, `<nextcloud>/apps/agtkalender` verwenden. Der Ordnername muss mit der App-ID `agtkalender` übereinstimmen.
2. Als Webserver-Benutzer im Nextcloud-Verzeichnis `php occ app:enable agtkalender` ausführen. Die Datenbanktabellen entstehen durch die App-Migration.
3. In Nextcloud eine Gruppe `agt-admins` anlegen und die zuständigen Personen hinzufügen. Nur Mitglieder dieser Gruppe können die App-Verwaltung und Statistik aufrufen. Ein Nextcloud-Administrator muss dieser Gruppe ebenfalls beitreten, wenn er die App verwalten soll.
4. Für jede Feuerwehr eine Nextcloud-Gruppe anlegen und ihre Gerätewarte beziehungsweise buchungsberechtigten Mitglieder hinzufügen.
5. Im Menü **AGT-Kalender → Verwaltung** die Benachrichtigungsadresse, Standardkapazität und die Feuerwehren mit **exakter Gruppen-ID** eintragen. Erst nach gültiger Benachrichtigungsadresse sind Buchungen möglich.
6. Sicherstellen, dass der Nextcloud-Mailversand konfiguriert ist und alle Buchenden eine gültige E-Mail-Adresse im Nextcloud-Konto haben.

Die Oberfläche verwendet die vorhandene Nextcloud-Anmeldung. Buchungen dürfen Mitglieder der zugeordneten Gruppe oder App-Admins anlegen. Angemeldete Personen ohne Feuerwehrzuordnung sehen nur die Wochenbelegung und können keine Buchungen einsehen oder bearbeiten. Buchungsberechtigte Mitglieder sehen ihre eigenen Buchungen und die allgemeine Wochenbelegung. App-Admins sehen Buchungen, Einstellungen und Statistiken. Buchende dürfen ihre eigenen aktiven Buchungen ändern oder mit Grund stornieren, solange sie buchungsberechtigt sind; App-Admins dürfen alle aktiven Buchungen ändern oder stornieren.

## Updates

Eine neue Version per `git pull` im installierten App-Verzeichnis übernehmen oder den Ordner durch den Inhalt des neuen Release-ZIPs ersetzen. Anschließend im Nextcloud-Verzeichnis als Webserver-Benutzer `php occ upgrade` ausführen und die Seite neu laden. Die Migrationsdateien unter `lib/Migration/` müssen bei Updates erhalten bleiben. Versionsänderungen stehen in [CHANGELOG.md](CHANGELOG.md).

## Regeln

- Die Anzahl der Geräte wird in **jeder berührten ISO-Kalenderwoche** reserviert. Die Rückgabezeit ist exklusiv: Eine Rückgabe am Montag um 00:00 belegt die neue Woche nicht.
- Standardmäßig stehen 20 Geräte pro neuer KW zur Verfügung. Der Standard kann angepasst werden; bereits angelegte Wochen behalten ihren Wert und können einzeln bearbeitet werden.
- Die App setzt die Rückgabe im Formular auf drei Stunden nach Abholung. Dieser Wert kann geändert werden. Buchungen sind höchstens 28 Tage lang.
- Gesperrte Wochen lassen keine neuen Buchungen zu. Bereits bestehende Buchungen bleiben erhalten.
- Die Speicherung prüft und erhöht das Wochenkontingent innerhalb einer Datenbanktransaktion mit bedingtem Update. Bei einem Fehler werden sämtliche Wochenänderungen zurückgerollt.
- Die Bestätigung geht an die im Adminbereich konfigurierte Adresse und an die E-Mail-Adresse aus dem Nextcloud-Konto. Bei Mailfehler bleibt die Buchung bestehen, der Fehler wird sichtbar und ein Admin kann die Bestätigung erneut senden.
- Stornierungen erfordern einen Grund und informieren dieselben beiden Empfänger per E-Mail. Bei einem Mailfehler kann ein App-Admin die Storno-Mail erneut senden.
- Mengenänderungen an aktiven Buchungen passen das Kontingent aller betroffenen Wochen atomar an. Eine Erhöhung in gesperrten Wochen ist nicht möglich; eine Verringerung gibt Geräte frei. Beide Empfänger erhalten eine E-Mail mit alter und neuer Menge.
- Die Statistik zeigt aktuelle Auslastung je angelegter KW sowie aktive und stornierte Buchungen und aktive Buchungen je Feuerwehr und Buchungsart. Historische Buchungen behalten den Namen der Feuerwehr, selbst wenn ihre Gruppenzuordnung entfernt wird.

## Hinweise zum Betrieb

Die Uhrzeiten werden als lokale Zeit in `Europe/Berlin` angenommen und intern als Unix-Zeit gespeichert. In der Herbst-Zeitumstellung sind doppelt vorkommende Uhrzeiten in einem einfachen `datetime-local`-Feld nicht eindeutig; für solche Termine sollte eine eindeutige Uhrzeit außerhalb der Umstellungsstunde gewählt werden.

## Entwicklung und Release-ZIP

Die App hat keine externen Composer- oder Node-Abhängigkeiten; Nextcloud lädt die PHP-Klassen der App. Die GitHub-Actions-Prüfung validiert PHP-Syntax, JavaScript-Syntax und erstellt ein Installations-ZIP als Workflow-Artefakt.

```bash
find appinfo lib templates -type f -name '*.php' -print0 | xargs -0 -n1 php -l
node --check js/app.js
python3 scripts/build_release.py
```

Das ZIP unter `dist/` enthält genau einen Ordner `agtkalender/`. Den Ordner in ein eingerichtetes Nextcloud-App-Verzeichnis legen. `dist/` gehört nicht ins Repository.

## Veröffentlichung im Nextcloud App Store

Der Workflow `.github/workflows/publish-appstore.yml` startet beim **Veröffentlichen eines GitHub Releases**. Er erwartet ein Tag `v1.0.14` für die Version `1.0.14` in `appinfo/info.xml`, prüft den Quellcode, signiert den App-Ordner, hängt `agtkalender-v1.0.14.tar.gz` an das GitHub Release und meldet das Archiv beim Nextcloud App Store an. Ein GitHub-Quellcode-Archiv oder das lokal erzeugte ZIP sind dafür nicht geeignet.

Vor dem ersten Release:

1. Mit OpenSSL einen privaten Schlüssel und einen Zertifikatsantrag für die App-ID `agtkalender` anlegen:

   ```bash
   mkdir -p ~/.nextcloud/certificates
   chmod 700 ~/.nextcloud/certificates
   openssl req -nodes -newkey rsa:4096 \
     -keyout ~/.nextcloud/certificates/agtkalender.key \
     -out ~/.nextcloud/certificates/agtkalender.csr \
     -subj '/CN=agtkalender'
   chmod 600 ~/.nextcloud/certificates/agtkalender.key
   ```

2. **Nur den Inhalt von `agtkalender.csr`** über einen Pull Request an [nextcloud/app-certificate-requests](https://github.com/nextcloud/app-certificate-requests) senden und `https://github.com/duracles/agtkalender` im PR angeben. Den privaten Schlüssel weder committen noch an Dritte senden.
3. Nach Freigabe die von Nextcloud ausgestellte Datei `agtkalender.crt` speichern und die App unter [apps.nextcloud.com/developer/apps/new](https://apps.nextcloud.com/developer/apps/new) registrieren. Dazu den Zertifikatsinhalt und die folgende Signatur der App-ID eingeben:

   ```bash
   printf %s agtkalender | openssl dgst -sha512 \
     -sign ~/.nextcloud/certificates/agtkalender.key | openssl base64 -A
   ```

4. Im GitHub-Repository unter **Settings → Secrets and variables → Actions** drei Repository-Secrets anlegen: `APP_PRIVATE_KEY` (vollständiger Inhalt der `.key`), `APP_PUBLIC_CRT` (vollständiger Inhalt der `.crt`) und `APPSTORE_TOKEN` (API-Token aus [apps.nextcloud.com/account/token](https://apps.nextcloud.com/account/token)). Personen mit Schreibrechten für das Repository können ein Release und damit den Veröffentlichungsworkflow auslösen; vergib diese Rechte entsprechend bewusst.
5. Unter **Releases → Draft a new release** ein neues Tag `v1.0.14` am passenden Commit erstellen und das Release veröffentlichen. Nach erfolgreicher GitHub Action erscheint die Version im App Store. Bei späteren Versionen zuerst die Version in `appinfo/info.xml` erhöhen und dann ein Tag mit dem gleichen Wert und `v` davor erstellen.

Für eine Vorabversion den Versionszusatz in `info.xml` setzen, etwa `1.0.15-rc.1`, und ein passendes Tag `v1.0.15-rc.1` anlegen. Der Workflow veröffentlicht Vorabversionen als reguläre App-Store-Releases mit Vorabversionsnummer, nicht als Nightly.

Die App wurde für **Nextcloud 35** vorbereitet. Vor dem produktiven Einsatz Gruppenrechte, Mailversand, parallele Buchungen und Stornierungen auf der eigenen Instanz prüfen.

## Lizenz

GNU Affero General Public License, Version 3 oder neuer ([LICENSE](LICENSE)).
