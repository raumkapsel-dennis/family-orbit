# Family Orbit

Spielerische Familienorganisation: Aufgaben sind kleine Planeten, die frei durch einen gemeinsamen Weltraum schweben. Wer eine Aufgabe übernimmt, zieht sie in die Umlaufbahn des eigenen Familienplaneten.

**Live-Prototyp:** [GitHub Pages](https://raumkapsel-dennis.github.io/family-orbit/)

## Stand vom 18.12.2026

- Frei schwebende Aufgaben mit zufälliger Farbe, Größe und Erscheinung; Aufgabenname im Karten-Overlay beim Berühren bzw. Überfahren.
- Aufgaben per großem Plus erstellen und per Drag-and-drop zuweisen.
- Persönliche Planeten treiben sanft im Raum; langes Drücken erlaubt freies Verschieben mit sanftem Auslaufen.
- Tippen auf einen Planeten öffnet Aufgaben, erledigte Aufgaben und Sternenkonto.
- Familienmitglieder hinzufügen, umbenennen und entfernen. Beim Entfernen werden offene Aufgaben wieder freigegeben; Sterne und Verlauf der entfernten Person werden nach Bestätigung gelöscht. Der letzte Planet bleibt geschützt.
- Jede erledigte Aufgabe gibt einen Stern. Belohnungen können gegen Sterne eingelöst werden; der Kontostand wird entsprechend reduziert.
- Mobile und Desktop-Bedienung. HTML, Canvas und JavaScript ohne Build-Schritt; auf Kompatibilität mit älteren Browsern ausgelegt, tatsächliches iPad-2-Verhalten noch separat prüfen.

## Betrieb und Daten

- GitHub Pages veröffentlicht den `main`-Branch, Verzeichnis `/`.
- Im aktuellen Prototyp werden Aufgaben, Mitgliedernamen, Planetenpositionen, erledigte Aufgaben und Belohnungen lokal im Browser gespeichert. Sie werden noch nicht zwischen Geräten synchronisiert. Die Daten gehören zur jeweiligen Browser-Origin.
- `sync.js` enthält den optionalen Synchronisierungsclient; serverseitige Familienanmeldung und PHP/MySQL-Synchronisierung wurden vorbereitet. `sync-config.js` bleibt absichtlich ohne API-Adresse, bis ein getesteter HTTPS-Endpunkt zur Verfügung steht.
- Die eigene Domain ist vorgesehen; bei der letzten Prüfung war ihre Registrierung beim Anbieter noch in Bearbeitung.
- Zugangsdaten, konkrete Datenbankverbindung und reale Familiendaten gehören **nicht** in dieses öffentliche Repository.

## Nächste Schritte

1. Domainfreigabe prüfen, DNS mit GitHub Pages verbinden und HTTPS verifizieren.
2. PHP/MySQL-API separat über HTTPS hosten, Datenbankschema einrichten und serverseitige Zugangsdaten außerhalb des öffentlichen Repositorys verwalten.
3. Anmeldung, geräteübergreifende Synchronisierung, Konflikte bei Aufgaben/Profilen und Einlösen von Belohnungen mit Testkonten prüfen; erst danach API-Adresse aktivieren.
4. Übernahme vorhandener lokaler Daten beim Wechsel auf die eigene Domain bewusst testen, da Browser-Speicher nicht automatisch domainübergreifend übernommen wird.
5. Bedienung und Performance auf dem tatsächlichen Tablet testen.

## Entwicklung

`index.html` lokal im Browser öffnen; Änderungen über `main` veröffentlichen. Keine echten Familiendaten oder Kennwörter committen.
