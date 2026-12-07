# AGT-Kalender

Native App für **Nextcloud 35** zur Buchung von Atemschutzgeräten pro Kalenderwoche. Dieses Repository enthält den Quellcode direkt in der obersten Ebene; der Installationsordner der App muss `agtkalender` heißen.

## Funktionen

- Wochenkapazitäten und gesperrte Kalenderwochen administrativ verwalten.
- Anzahl der angezeigten Kalenderwochen einstellen; der Kalender ergänzt nach jeder abgelaufenen Woche automatisch die nächste.
- Buchungen für zugeordnete Feuerwehren über Nextcloud-Gruppen steuern.
- Bestehende Nextcloud-Gruppen in der Verwaltung nach Name oder ID suchen und auswählen.
- Gerätezahl in jeder von Abholung und Rückgabe berührten KW reservieren.
- Buchungen ändern oder mit Pflichtgrund stornieren; E-Mail an die buchende Person und die konfigurierte Adresse.
- Kalender als Leseansicht für angemeldete Nutzer ohne Feuerwehrzuordnung.
- Statistik zu Auslastung, Feuerwehren und Buchungsarten.

## Installation

1. Das Repository nach `<nextcloud>/apps-extra/agtkalender` klonen oder den mit `python3 scripts/build_release.py` erstellten ZIP-Inhalt dort entpacken. Falls `apps-extra` nicht als App-Verzeichnis eingerichtet ist, `<nextcloud>/apps/agtkalender` verwenden. Der Ordnername muss mit der App-ID `agtkalender` übereinstimmen.
2. Als Webserver-Benutzer im Nextcloud-Verzeichnis `php occ app:enable agtkalender` ausführen. Die Datenbanktabellen entstehen durch die App-Migration.
3. In Nextcloud eine Gruppe `agt-admins` anlegen und die zuständigen Personen hinzufügen. Nur Mitglieder dieser Gruppe können die App-Verwaltung und Statistik aufrufen. Ein Nextcloud-Administrator muss dieser Gruppe ebenfalls beitreten, wenn er die App verwalten soll.
4. Für jede Feuerwehr eine Nextcloud-Gruppe anlegen und ihre Gerätewarte beziehungsweise buchungsberechtigten Mitglieder hinzufügen.
5. Im Menü **AGT-Kalender → Verwaltung** die Benachrichtigungsadresse und Standardkapazität eintragen, die Anzahl angezeigter Kalenderwochen wählen und für jede Feuerwehr eine bestehende Nextcloud-Gruppe über die Suche auswählen. Erst nach gültiger Benachrichtigungsadresse sind Buchungen möglich.
6. Sicherstellen, dass der Nextcloud-Mailversand konfiguriert ist und alle Buchenden eine gültige E-Mail-Adresse im Nextcloud-Konto haben.

Die Oberfläche verwendet die vorhandene Nextcloud-Anmeldung. Buchungen dürfen Mitglieder der zugeordneten Gruppe oder App-Admins anlegen. Angemeldete Personen ohne Feuerwehrzuordnung sehen nur die Wochenbelegung und können keine Buchungen einsehen oder bearbeiten. Buchungsberechtigte Mitglieder sehen ihre eigenen Buchungen und die allgemeine Wochenbelegung. App-Admins sehen Buchungen, Einstellungen und Statistiken. Buchende dürfen ihre eigenen aktiven Buchungen ändern oder mit Grund stornieren, solange sie buchungsberechtigt sind; App-Admins dürfen alle aktiven Buchungen ändern oder stornieren.

## Updates

Eine neue Version per `git pull` im installierten App-Verzeichnis übernehmen oder den Ordner durch den Inhalt des neuen Release-ZIPs ersetzen. Anschließend im Nextcloud-Verzeichnis als Webserver-Benutzer `php occ upgrade` ausführen und die Seite neu laden. Die Migrationsdateien unter `lib/Migration/` müssen bei Updates erhalten bleiben. Versionsänderungen stehen in [CHANGELOG.md](CHANGELOG.md).

## Regeln

- Die Anzahl der Geräte wird in **jeder berührten ISO-Kalenderwoche** reserviert. Die Rückgabezeit ist exklusiv: Eine Rückgabe am Montag um 00:00 belegt die neue Woche nicht.
- Standardmäßig stehen 20 Geräte pro neuer KW zur Verfügung. Der Standard kann angepasst werden; bereits angelegte Wochen behalten ihren Wert und können einzeln bearbeitet werden.
- Der Kalender zeigt standardmäßig 26 Wochen ab der aktuellen ISO-KW. In der Verwaltung sind 1 bis 104 Wochen einstellbar. Nach Ablauf einer Woche beginnt die Anzeige bei der neuen aktuellen KW und umfasst wieder genau die eingestellte Anzahl. Geöffnete Ansichten aktualisieren sich beim Wochenwechsel innerhalb einer Minute oder beim erneuten Wechsel zum Browser-Tab.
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

Nach Ausstellung des Nextcloud-App-Zertifikats und Registrierung der App-ID `agtkalender` im App Store müssen unter **Settings → Secrets and variables → Actions** die Repository-Secrets `APP_PRIVATE_KEY` (vollständige `.key`), `APP_PUBLIC_CRT` (vollständige `.crt`) und `APPSTORE_TOKEN` (API-Token aus dem Nextcloud App Store) hinterlegt sein. Den privaten Schlüssel niemals committen.

Ein veröffentlichtes GitHub-Release mit Tag `v1.0.14` startet normalerweise den Workflow **Publish to Nextcloud App Store**. Wenn ein bereits veröffentlichtes Release noch keinen Workflow-Lauf hat: Unter **Actions → Publish to Nextcloud App Store → Run workflow** den Branch `main` und als Eingabe `tag` den bestehenden Release-Tag `v1.0.14` wählen. Der Workflow checkt den Tag aus, prüft die Version aus `appinfo/info.xml`, signiert die App, hängt ein `.tar.gz` an das bestehende Release und reicht dieses im Store ein. Kein zweites Release mit demselben Tag erstellen.

Bei zukünftigen Releases die Version in `appinfo/info.xml` erhöhen und ein dazu passendes GitHub-Release mit Tag `v<version>` veröffentlichen. Der private Schlüssel und das Zertifikat müssen zusammenpassen.

Die App wurde für **Nextcloud 35** vorbereitet. Vor dem produktiven Einsatz Gruppenrechte, Mailversand, parallele Buchungen und Stornierungen auf der eigenen Instanz prüfen.

## Lizenz

GNU Affero General Public License, Version 3 oder neuer ([LICENSE](LICENSE)).
