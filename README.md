# KLXM Studio – Mitgliederbereich (`members`)

Geschützte Bereiche für Websites mit [KLXM Studio](https://studio.klxm.de): Seiten, Datentabellen und Medien nur für angemeldete
Mitglieder – mit Anmeldung per Passwort, **Passkey** oder Anmelde-Link, Einladungen, Anträgen, Gruppen und Profilen. Dazu
**Download-Links**: Dateien der Mediathek per Link an Personen ohne Konto weitergeben.

## Installation

```bash
composer require klxm/studio-members        # oder Repository nach extensions/members klonen
php bin/console extensions:publish
```

Aktivieren je Website unter **Administration → Funktionen & Erweiterungen** oder `'extensions' => ['members']` in
`config/sites/{key}.php`. Benötigt KLXM Studio ≥ 1.0.0 mit `Core\PageAccess` und geschützten Medien-Pools.

## Funktionen

| Bereich | Was |
|---|---|
| Geschützte Seiten | Verwaltung → Mitglieder → Geschützte Seiten: Seite im Struktur-Browser wählen, gilt für die Seite und ihre Unterseiten oder nur für die Seite; freigegeben für alle Mitglieder oder Gruppen. Auch in den Seiteneinstellungen (Karte „Mitgliederbereich“) und im Seitenbaum (Schloss). |
| Geschützte Datentabellen | Detailseiten verlangen die Anmeldung; auf öffentlichen Seiten bleiben Listen, Kalender und Feeds der Tabelle leer. |
| Anmeldung | `/mitglieder/anmelden`: Passkey, Passwort oder Anmelde-Link (15 Min., einmal). Sitzung getrennt von der Verwaltung (Mitglieder kommen nie in `/admin`). |
| Einladungen & Anträge | Redaktion legt Mitglieder an – gleich mit Einladung (Link 14 Tage) oder erst ohne Zugang und lädt später ein; Text der Einladungs-E-Mail unter Einstellungen (Platzhalter `{name}`, `{site}`, `{link}`, `{login}`, je Sprache); optional „Zugang beantragen“ (`/mitglieder/zugang`) mit Freischaltung durch die Redaktion. |
| Import (CSV) | Mitglieder → „Mitglieder importieren (CSV)“: Vorlage herunterladen oder vorhandene Liste nehmen (Spalten nach Überschrift: E-Mail, Name bzw. Vorname/Nachname, Gruppen, Profilfelder), Vorschau mit neu/vorhanden/ungültig/doppelt, dann übernehmen – vorhandene ergänzen oder überspringen, unbekannte Gruppen anlegen, optional gleich einladen. |
| Gruppen | z. B. Vorstand, Presse – für Seiten und Tabellen. |
| Profile | Datentabelle „Mitglieder“ (Name, E-Mail, Kurze Vita, optional Website, LinkedIn, Instagram, Facebook, Mastodon, Bluesky + eigene Felder) – eine Datenbasis, Import/Export unter Daten. Mitglieder pflegen ihr Profil unter „Mein Konto“ und wählen je Feld: **öffentlich**, **nur Mitglieder**, **nur Redaktion**. Zugangsdaten (Status, Passwort-Hash, Passkeys, Tokens) liegen getrennt und nie in Export, API, MCP oder Listen. |
| Profilfoto | quadratisch, ohne Metadaten, nur für Angemeldete sichtbar. |
| Zugangsdaten ändern | Passwort/Passkeys erst nach Bestätigung (Passwort, Passkey oder E-Mail-Link, 10 Min.); Hinweis-Mail nach jeder Änderung, andere Geräte werden abgemeldet. |
| Geschützte Medien | Geschützter Pool der Mediathek (Grundeinstellungen → Geteilte Medien → „Geschützt“): Dateien nur für angemeldete Mitglieder – je Pool auf Gruppen einschränkbar (Mitglieder → Einstellungen → „Geschützte Dateien“). Dateien sind über ihre Adresse erreichbar, unabhängig von der Seite, auf der sie verlinkt sind: für einzelne Gruppen einen eigenen Pool anlegen. |
| Mehrsprachig | Sprache per `?lang=`, Texte der Einstellungen je Sprache, E-Mails in der Sprache des Mitglieds. |

## Download-Links (ab 0.2.0)

Dateien der Mediathek per geheimem Link an Personen **ohne Konto** weitergeben – Presse, Partner, Kunden. Eigene Funktion
„Download-Links“ (ab Werk **aus**, einschalten unter Funktionen & Erweiterungen bzw. `'features' => ['members_links' => true]`)
und eigenes Recht „Download-Links … anlegen und verwalten“ (`members.links`) – die Mitgliederverwaltung braucht es dafür nicht.

| Wo | Was |
|---|---|
| Mediathek | Dateien auswählen → rechts „Download-Link für n Dateien …“ oder Rechtsklick „Download-Link erstellen …“. Dialog: Titel, Empfänger, E-Mail, gültig bis, Nachricht – oder „Zu bestehendem Link hinzufügen“. Danach Link zum Kopieren, auf Wunsch gleich per E-Mail. Bei einer Datei zeigt „Download-Links“ rechts, in welchen aktiven Links sie steckt; ein blauer Punkt markiert sie in der Übersicht. Funktioniert auch mit Dateien geteilter und geschützter Pools. |
| Verwaltung → Download-Links | Liste (aktiv, abgelaufen, widerrufen) mit Downloads; je Link Dateien hinzufügen/entfernen, Angaben, Regeln, Link kopieren, „Wie Empfänger ansehen“, per E-Mail senden, widerrufen, wieder aktivieren, neuen Link erzeugen, löschen, letzte Abrufe. Hinweis bei abgelaufenen Nutzungsrechten einer Datei. „Vorgaben für neue Links“: Laufzeit und Nutzungshinweis. |
| Regeln je Link | Ablaufdatum (höchstens 365 Tage), Downloads je Datei (0 = unbegrenzt), ZIP aller Dateien, Nutzungshinweis – optional vor dem Download bestätigen. |
| Seite für Empfänger | `/download/{token}` im Layout des Kits: Titel, Nachricht, Vorschaubilder, Größe, Maße, Bildnachweis (Credit der Datei), Download je Datei mit lesbarem Dateinamen, „Alle Dateien als ZIP“ (bis 2 GB), verbleibende Downloads. |

Technik: Tabellen `members_links`, `members_link_items` (Verweise `m:{id}` bzw. `p:{pool}:{id}`), `members_link_downloads`
(Abrufe, IP nur als HMAC). Token `{id}-{HMAC}` aus `app_key` und einem Salz je Link – gespeichert wird nur das Salz; „Neuen Link
erzeugen“ tauscht es. Der Link öffnet keine Sitzung und legt kein Konto an; die Bestätigung des Hinweises steht in einem signierten
Cookie nur für diesen Pfad. Unbekannte Tokens → 404 mit Mengenbegrenzung je IP, abgelaufen/widerrufen → 410. Antworten `private,
no-store`, `noindex`, `Referrer-Policy: no-referrer`, Downloads mit Sandbox-CSP und `nosniff`, fortsetzbar (Byte-Bereiche, gezählt
wird der erste Abschnitt). Mediathek-Einbindung über `CMSMedia.extend` (menu, multi, panel, badge, side) und `Extension::mediaJson`.

## Sicherheit

- Passwörter mit `password_hash`, konstante Laufzeit bei unbekannter Adresse, Mengenbegrenzung je IP und Adresse
- Einmal-Links nur als SHA-256 gespeichert, mit Ablauf; GET-Aufrufe aus E-Mails verbrauchen nichts (Mail-Scanner)
- CSRF-Token an allen POSTs, `Cache-Control: private, no-store` für alle Seiten des Bereichs
- Passkeys (WebAuthn L2) über `Core\Passkeys` mit eigener Tabelle `members_passkeys`
- Download-Links: Token mit HMAC (Vergleich in konstanter Zeit), ohne Sitzung, Kontingente serverseitig, Abrufe ohne Klartext-IP
- Selbsttest: `php bin/console members:selftest`

## Lizenz

MIT – siehe [LICENSE](LICENSE).
