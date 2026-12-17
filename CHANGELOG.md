# Changelog hypetech-core

Format: neueste Version oben. Jede Version = GitHub-Release mit `hypetech-core.zip` und `update.json` (siehe README).

## 1.7.0 – 2026-12-17
- **Blindkopie für Formular-Mails:** `site.json → optionen.kopie_an` (eine oder mehrere Adressen, durch Komma getrennt) → Option `hypetech_formular_kopie`. Kontaktformular und `hypetech/formular` senden dann eine Bcc-Kopie (inkl. Anhänge). Adressen, die schon Empfänger sind, werden ausgelassen. Ohne Eintrag ändert sich nichts.

## 1.6.0 – 2026-12-14
- **Erweiterungspunkte für Zusatzplugins** (Entscheidung #31, z. B. `hypetech-buchung`): Filter `hypetech_import_site` ($log, $site, $root, $modus) am Ende des Imports, `hypetech_kunde_menue` (erlaubte Menüeinträge der Kundenrolle) und `hypetech_status` (Felder des Status-Endpunkts). Ohne Zusatzplugin ändert sich nichts.

## 1.5.0 – 2026-12-07
- **Formulare** (Entscheidung #29): neuer Block `hypetech/formular`, Definition in `site.json → formulare` (Importer → Option `hypetech_formulare`). Feldtypen text, email, tel, zahl, datum, textarea, auswahl, radio, checkbox, checkboxen, datei, hinweis; Pflicht, Hilfe, Platzhalter, halbe Breite, min/max, `antwort_an` (Reply-To), optionale Einwilligungs-Checkbox, eigener Betreff/Empfänger je Formular.
- **Schritte und Bedingungen:** mehrere Schritte mit Fortschritt, Zurück/Weiter, Prüfung je Schritt, Zusammenfassung vor dem Absenden. Bedingungen (`ist`, `nicht`, `enthaelt`, `gefuellt`, `alle`, `eine`) an Schritten und Feldern – gleiche Logik in PHP (`hypetech_form_sichtbar`) und JS (`assets/formular-logik.js`), gemeinsame Testfälle (`npm test`). Ausgeblendete Felder werden weder geprüft noch gemailt.
- **Uploads** je Formular: `anhang` (Mail-Anhang, zusammen ≤ 10 MB, sofort gelöscht) oder `link` (Ablage `uploads/hypetech-formulare/` mit `.htaccess`-Sperre bzw. `HYPETECH_FORMULAR_ABLAGE`, signierter Download-Link `/wp-json/hypetech/v1/datei/…`, Löschen nach `link_tage` per täglichem Cron). Typprüfung per Endung und Inhalt (finfo).
- Endpunkt `POST /wp-json/hypetech/v1/formular/<id>` (Honeypot, Zeit-Token, Rate-Limit 10/10 min), ohne JavaScript über `admin-post.php`. Keine Speicherung der Anfragen.
- Status-Endpunkt: `formular_ablage` (Ordner, abgelaufen, Cron); `tools/monitor.mjs` warnt bei Resten, fehlendem Cron und öffentlich erreichbarer Ablage.
- Kundenrolle darf den Block nutzen (nur Button-/Danke-Text), Formularauswahl nur für Admins. Lokales Mail-Log zeigt Anhänge.
- Release-ZIP ohne `tests/`.
- Das Kontaktformular (`hypetech/contact-form`) ist unverändert.

## 1.4.1 – 2026-11-27
- **Automatische Updates aktiv:** Update-Quelle ist jetzt das öffentliche Repo `HYPE-TECH-GmbH/hypetech-core` (vorher Platzhalter `<ORG>`, Updater war aus). Seiten mit älterem Kern brauchen einmal `npm run deploy`, danach aktualisieren sie sich selbst.

## 1.4.0 – 2026-11-27
- **Einwilligung/Cookie-Banner** (Entscheidung #25): `site.json → einwilligung` (`aktiv`, `dienste`: Vorlagen youtube, vimeo, google-maps, google-analytics, matomo oder eigene). Banner zweisprachig (Seitensprache), Einstellungen je Dienst, Widerruf über Link `#einwilligung` (Navigation-Link wird ausgeblendet, wenn das Modul aus ist).
- Zwei-Klick-Videos: Bild-Block mit Klasse `ht-video` und Link auf YouTube/Vimeo → Hinweis, dann `youtube-nocookie.com`-Player.
- `hypetech_einwilligung_skript()` für Analytics o. Ä., JS-API `window.hypetechEinwilligung`, Ereignis `hypetech:einwilligung`.
- Importer: Option `hypetech_impressum_seite` (Seite `impressum`) für den Banner-Link.
- Polylang-Cookie `pll_language` abgeschaltet (`PLL_COOKIE`), Sprache steht in der URL.
- Importer: Bild-IDs fließen in den Änderungs-Hash ein (neues Beitragsbild wird übernommen); leere Standard-Kategorien aller Sprachen werden entfernt.

## 1.3.0 – 2026-11-27
- **Beiträge für Kunden** (Entscheidung #21): mit `kunde_darf_beitraege` in site.json legt die Kundenrolle eigene Beiträge an, bearbeitet und löscht sie (frei aus den erlaubten Blöcken). Seiten bleiben gesperrt.
- Importer: `kategorien`, `beitraege` (content/beitraege/*.html, Beitragsbild, Auszug, Datum, Kategorien, Terme), `beitragsseite`; Optionen `sprache`, `zeitzone`, `permalinks`, `kategorie_basis`; SEO-Felder je Seite/Beitrag (`beschreibung`, `seo_titel`, `seo_bild`, `noindex`, `seo_typ`).
- **SEO-Modul** (Entscheidung #22): Meta-Beschreibung, Canonical (auch Archive/Blätterseiten), Robots, Open Graph/Twitter, JSON-LD (Organisation, WebSite, WebPage, Breadcrumb, BlogPosting, Service), Sitemap nur Seiten/Beiträge/Kategorien. Aus, wenn The SEO Framework aktiv ist.
- **Mehrsprachigkeit** (Entscheidung #24): Importer richtet Polylang ein (`sprachen`, je Eintrag `sprache` + `gruppe` → Übersetzungen verknüpft, Sprachpakete). SEO sprachbewusst (Startseite je Sprache, og:locale:alternate).
- Kontaktformular in der Seitensprache (`hypetech_t()`, Deutsch/Englisch), optionales Firmenfeld (`showCompany`), eigene Beschriftung/Platzhalter fürs Nachrichtenfeld.

## 1.2.2 – 2026-11-26
- Neue Plugin-Beschreibung in der WordPress-Pluginliste.

## 1.2.1 – 2026-11-26
- Cache-Control für Besucher-Seiten (5 Min. am CDN, `hypetech_cache_control`): Hostinger-CDN hielt HTML sonst 7 Tage, Deploys waren unsichtbar.

## 1.2.0 – 2026-11-26
- Importer: Videos aus `briefing/assets/medien/<name>.(mp4|webm)` über `site.json → medien`, Platzhalter `{{medien:name}}` im Inhalt.

## 1.1.0 – 25.11.2026
- **Sicherheit:** Strukturprüfung beim Speichern – Kunden können Abschnitte nicht mehr über „Vorlage bearbeiten“ entsperren und umbauen (im Pilot im echten Editor nachgewiesen).
- „Vorlage bearbeiten“ für Kunden ausgeblendet, aufgehobene Sperren werden sofort zurückgesetzt.
- **Fix:** Kunden sahen „Zur Überprüfung einreichen“ – Speichern hätte die Seite offline genommen. Jetzt „Aktualisieren“; Offline-Nehmen ist gesperrt.
- Kunden landen nach dem Login in der Seitenliste.
- XML-RPC antwortet mit 403, Hinweis „Zu viele Fehlversuche“ bleibt sichtbar, Shortlink-Header entfernt.
- Platzhalterbilder: Beschriftung oben rechts statt mittig.

## 1.0.0 – 25.11.2026
- Erste Version: Kundenrolle, Editor-Sperren (contentOnly + optional Abschnittsverwaltung), Admin-Aufräumen,
  Sicherheits-Basis, Frontend-Aufräumen, WebP-Ausgabe, SMTP, Kontaktformular-Block, Selbst-Updater, Status-Endpunkt.
