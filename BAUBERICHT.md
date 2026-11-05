# Baubericht: inventivo Bulk Alt Text Editor

## 1.1.0: Andockpunkte für Erweiterungen

Der Stand 1.1.0 ergänzt ausschließlich die verlangten Erweiterungspunkte. Die Aufgabenstellung spricht von elf Hooks, nennt jedoch zwölf verschiedene Namen: sieben Filter und fünf Aktionen. Alle zwölf sind umgesetzt. Plugin-Kopf, Versionskonstante und Stable tag stehen auf 1.1.0; `Tested up to` bleibt 7.1. Der JavaScript-Erfolgspfad sendet zusätzlich `bulkAltTextEditor:saved` mit `attachmentId` und `altText`. Die Übersetzungsvorlage blieb unverändert, da keine neue übersetzbare PHP-Zeichenkette hinzugekommen ist.

| Hook | Fundstelle |
|---|---|
| `bulk_alt_text_editor_columns` | `includes/class-alt-text-list-table.php:81` |
| `bulk_alt_text_editor_column_content` | `includes/class-alt-text-list-table.php:406` |
| `bulk_alt_text_editor_views` | `includes/class-alt-text-list-table.php:432` |
| `bulk_alt_text_editor_query_args` | `includes/class-alt-text-list-table.php:188` |
| `bulk_alt_text_editor_bulk_actions` | `includes/class-alt-text-list-table.php:100` |
| `bulk_alt_text_editor_row_actions` | `includes/class-alt-text-list-table.php:325` |
| `bulk_alt_text_editor_rest_sanitize_alt_text` | `includes/class-alt-text-rest.php:62` |
| `bulk_alt_text_editor_loaded` | `includes/class-bulk-alt-text-editor.php:97` |
| `bulk_alt_text_editor_before_table` | `includes/class-bulk-alt-text-editor.php:215` |
| `bulk_alt_text_editor_after_table` | `includes/class-bulk-alt-text-editor.php:217` |
| `bulk_alt_text_editor_alt_text_updated` | `includes/class-alt-text-rest.php:152` |
| `bulk_alt_text_editor_handle_bulk_action` | `includes/class-bulk-alt-text-editor.php:263` |

### Standardpfad ohne Erweiterung

| Geänderte Methode | Nachweis des unveränderten Verhaltens ohne Callback |
|---|---|
| Konstruktor der Hauptklasse | Die neue Aktion hat ohne Callback keine Wirkung; alle bestehenden Registrierungen bleiben in derselben Reihenfolge. |
| `get_columns()` und `get_bulk_actions()` | Der Spaltenfilter gibt das ursprüngliche Array zurück. Der neue Massenaktionsfilter liefert standardmäßig ein leeres Array. Deshalb wird keine `cb`-Spalte angelegt und WordPress rendert kein Massenaktions-Menü. |
| `column_cb()` | Ohne Massenaktionen wird diese Methode mangels `cb`-Spalte nicht aufgerufen; auch ein direkter Aufruf liefert leer zurück. |
| `prepare_items()` | Der Query-Filter gibt dasselbe Argument-Array zurück; `post_type` und `post_mime_type` werden anschließend auf ihre bestehenden Werte gesetzt. Die Abfrage bleibt damit gleich. |
| `column_filename()` | Der bestehende Dateiname beziehungsweise Link bleibt bytegleich. Das leere Standard-Aktionsarray ruft `row_actions()` nicht auf und erzeugt kein leeres Aktions-Markup. |
| `column_default()` | Der Standardinhalt ist weiterhin die leere Zeichenkette; `wp_kses_post( '' )` bleibt leer. |
| `get_views()` | Der Filter erhält die bisherigen Ansichten. Ohne angemeldeten Callback gibt die Methode das ursprüngliche Array unverändert zurück; bei Erweiterung werden die Werte mit `wp_kses_post()` bereinigt. |
| `sanitize_alt_text()` | Der Filter erhält den bisher bereinigten Wert. Ohne Callback wird genau dieser Wert zurückgegeben; bei Callback wird dessen Ergebnis erneut mit `sanitize_text_field()` bereinigt. |
| `update_alt_text()` | Der alte Wert wird wie bisher vor dem Schreiben gelesen. Die neue Aktion folgt nur dem bestehenden Erfolgszweig und ändert ohne Callback weder Daten noch Antwort. |
| `render_admin_page()` und `handle_bulk_action()` | Ohne Massenaktionen kehrt die Verarbeitung sofort zurück, und es wird kein Nonce-Feld ergänzt. Die beiden Tabellenaktionen erzeugen ohne Callback keine Ausgabe. Formular und Tabelle bleiben unverändert. |

Massenaktionen werden nur bei einem gültigen Nonce für `bulk-` plus Tabellenplural, `upload_files` und einem Schlüssel im gefilterten Aktionsarray weitergegeben. Die ID-Liste wird mit `absint` bereinigt, auf Bildanhänge und `edit_post` begrenzt und dedupliziert. Das Plugin schreibt dabei nichts. `tests/` und `BAUBERICHT.md` bleiben außerhalb der Auslieferung.

Prüfung: `php -l` über sämtliche sieben PHP-Dateien ohne Fehler; `php tests/test-rest.php` und `php tests/test-usage-lookup.php` erfolgreich; `node --check assets/js/admin.js` und `git diff --check` ohne Befund. Laufzeittest am 05.11.2026 nachgeholt (WordPress 7.1, PHP 8.4, Testcontainer, OPcache nach jedem Austausch per apachectl graceful zurückgesetzt): ohne Callback ist das Seiten-HTML bis auf Leerraum identisch mit 1.0.1; mit einer Test-Erweiterung greifen alle Hooks; eine Massenaktion ohne gültige Nonce löst nichts aus; ungültige IDs werden verworfen. Nachbesserungen nach Messung und Gate: Sanitize-Filter lief beim Speichern doppelt (neue Methode strip_alt_text), Massenaktions-IDs werden beim Einlesen bereinigt, Labels der Massenaktionen escaped, query_args erzwingt zusätzlich post_status inherit und entfernt fields, doppeltes Nonce-Feld entfernt (Core gibt es in display_tablenav aus).

## Ergebnis

Das Plugin stellt unter `Media > Alt Text` eine paginierte Verwaltungsseite für Bildanhänge bereit. Es bearbeitet ausschließlich das Metafeld `_wp_attachment_image_alt`. Es verarbeitet keine Bilddateien und baut keine Netzwerkverbindung auf.

## Dateien

| Datei | Zweck |
|---|---|
| `bulk-alt-text-editor.php` | Plugin-Kopf, Versionskonstante, relative Includes und Bootstrap |
| `includes/class-bulk-alt-text-editor.php` | Optionen, Hooks, Menü, Assets und Seitenrendering |
| `includes/class-alt-text-list-table.php` | `WP_List_Table`, Bildabfrage, Filter, Suche, Spalten, kurz gecachte Zähler und Paginierung |
| `includes/class-alt-text-rest.php` | Geschützte REST-Route für das Speichern des Alt-Text-Metafelds |
| `includes/class-usage-lookup.php` | Gebündelte Verwendungssuche, 12-Stunden-Transients und Invalidierung bei Beitrags- oder Anhangsänderungen |
| `assets/js/admin.js` | Inline-Speicherung über `wp.apiFetch` und Rückmeldung je Zeile |
| `assets/css/admin.css` | Plugin-eigene Admin-Darstellung und responsive Tabellenfelder |
| `languages/bulk-alt-text-editor.pot` | Übersetzungsvorlage für alle sichtbaren PHP-Zeichenketten |
| `tests/test-usage-lookup.php` | Isoliertes Query- und Cache-Harness für 50 Bild-IDs |
| `tests/test-rest.php` | Isolierte REST-Fälle für Sonderzeichen, Markup und MIME-Prüfung |
| `readme.txt` | WordPress.org-Readme für Version 1.0.1 |
| `LICENSE` | GNU GPL Version 2 |

## Plugin-Kopf

Alle Pflichtangaben stehen im Kommentarblock am Anfang von `bulk-alt-text-editor.php`:

| Feld | Wert |
|---|---|
| Plugin Name | `Bulk Alt Text Editor` |
| Plugin URI | `https://www.inventivo.de/` |
| Description | `Find images without alt text and edit alt texts directly in a filterable list. No file handling, no AI, no external services.` |
| Version | `1.0.1` |
| Requires at least | `6.5` |
| Requires PHP | `7.4` |
| Author | `inventivo` |
| Author URI | `https://www.inventivo.de/` |
| License | `GPLv2 or later` |
| License URI | `https://www.gnu.org/licenses/gpl-2.0.html` |
| Text Domain | `bulk-alt-text-editor` |

## Verwendete Hooks

| Hook | Fundstelle | Zweck |
|---|---|---|
| `init` | `includes/class-bulk-alt-text-editor.php`, Konstruktor | Übersetzungen lädt WordPress seit 4.6 selbst, `load_plugin_textdomain()` am 10.09.2026 entfernt (Plugin Check) |
| `admin_menu` | `includes/class-bulk-alt-text-editor.php`, `register_admin_page()` | Fügt `Alt Text` unter `Media` mit `upload_files` hinzu |
| `admin_enqueue_scripts` | `includes/class-bulk-alt-text-editor.php`, `enqueue_admin_assets()` | Lädt CSS, JavaScript, WordPress-REST-Nonce und plugin-eigenen Aktions-Nonce nur auf der Plugin-Seite |
| `rest_api_init` | `includes/class-bulk-alt-text-editor.php`, Konstruktor | Registriert den REST-Endpunkt |
| `posts_search` | `includes/class-alt-text-list-table.php`, `prepare_items()` und `filter_posts_search()` | Erweitert die lokale Bildsuche um Titel und Dateiname |
| `pre_post_update` | `includes/class-bulk-alt-text-editor.php`, Konstruktor | Erfasst vor dem Speichern die bisher verwendeten Bild-IDs |
| `save_post` | `includes/class-bulk-alt-text-editor.php`, Konstruktor | Verwirft Verwendungscaches betroffener alter und neuer Bild-IDs |
| `before_delete_post` | `includes/class-bulk-alt-text-editor.php`, Konstruktor und `invalidate_deleted_post_usage()` | Verwirft Verwendungscaches für Bilder eines endgültig gelöschten Beitrags |
| `add_attachment` | `includes/class-bulk-alt-text-editor.php`, Konstruktor und `invalidate_image_counts()` | Verwirft den globalen Bildzähler nach neuen Anhängen |
| `delete_attachment` | `includes/class-bulk-alt-text-editor.php`, Konstruktor, `invalidate_attachment_usage()` und `invalidate_image_counts()` | Entfernt den Verwendungs-Transient des Anhangs und verwirft den globalen Bildzähler |

## Umsetzung der Anforderungen

1. Backend-Seite: `register_admin_page()` nutzt `add_media_page()`, Titel `Alt Text` und `upload_files`.
2. Tabelle: `Bulk_Alt_Text_Editor_List_Table` erweitert `WP_List_Table`. `get_columns()` definiert Vorschau, Dateiname, Alt-Text und Verwendung. `column_thumbnail()` nutzt `wp_get_attachment_image()` mit `thumbnail`. Alle Bilder werden gelistet. Felder ohne objektspezifische Bearbeitungsberechtigung bleiben sichtbar, sind aber deaktiviert.
3. Filter und Suche: `get_views()` liefert alle drei Filter. `filter_posts_search()` sucht mit vorbereiteten SQL-Werten in Anhangstitel und `_wp_attached_file`.
4. Inline-Bearbeitung: `column_alt_text()` rendert Feld, Schaltfläche und Live-Status. `assets/js/admin.js` speichert ohne Seitenreload über `wp.apiFetch`.
5. Zähler: `get_image_counts()` ermittelt Gesamtzahl und Bilder ohne Alt-Text und speichert beide Werte fünf Minuten im Transient `bulk_alt_text_editor_image_counts`. `render_admin_page()` zeigt den Satz oberhalb der Tabelle. `updateCounter()` in `assets/js/admin.js` hält ihn nach einer erfolgreichen Leer- oder Befüllungsänderung aktuell. Reine Leerzeichen gelten in SQL, Filtern und JavaScript als leer.
6. Verwendung: `prepare_items()` übergibt alle IDs der aktuellen Seite an `preload_usage_counts()`. Die Methode lädt ihre Transients gebündelt, führt für alle fehlenden IDs genau eine `REGEXP`-Sammelabfrage aus und schreibt die neuen Transients gebündelt. `get_usage_count()` liest danach nur noch aus dem seitenweiten Speicher. Jeder Beitrag wird je Bild höchstens einmal gezählt. Anhänge, Revisionen, Navigationsobjekte, Papierkorb- und automatische Entwurfsstände sind keine eigenständigen Beiträge und werden ausgeschlossen.
7. Cache-Invalidierung: `capture_previous_usage()` und `invalidate_post_usage()` löschen bei `save_post` die Transients für hinzugefügte, bestehende und entfernte Bildreferenzen. `invalidate_deleted_post_usage()` deckt endgültig gelöschte Beiträge ab. `invalidate_attachment_usage()` entfernt den verwaisten Eintrag eines gelöschten Anhangs.
8. Optionen: `get_options()` prüft den gespeicherten Wert mit `is_array()`, nutzt `wp_parse_args()` und führt die Standardwerte 50 Zeilen sowie 12 Stunden.
9. Namensräume: Handles, Klassen, Funktionen, Optionsschlüssel, Transients, CSS-Klassen, Nonce-Nutzung und REST-Namensraum tragen den Plugin-Präfix.
10. Sicherheit: Jede PHP-Datei hat den ABSPATH-Guard. Ausgaben werden escaped. URL-Eingaben werden bereinigt und auf erlaubte Filterwerte begrenzt. Die REST-Route verlangt `upload_files` und die Objektberechtigung `edit_post` für den konkreten Anhang. WordPress prüft den technischen `wp_rest`-Nonce, der Permission-Callback zusätzlich die plugin-eigene Aktion `bulk_alt_text_editor_update_alt_text`. `sanitize_alt_text()` entfernt Markup mit `wp_strip_all_tags()`. Gespeichert wird mit `wp_slash()` ausschließlich `_wp_attachment_image_alt`.
11. Dateien und Abhängigkeiten: Alle Includes und Asset-URLs leiten sich von `__FILE__` beziehungsweise `BULK_ALT_TEXT_EDITOR_FILE` ab. Es gibt keine Fremdbibliothek, keinen Composer und keinen Build-Schritt.
12. Paginierung: `prepare_items()` nutzt `WP_Query` mit Bildanhängen, `posts_per_page` 50 und `no_found_rows => false`.
13. Dauerhinweis: `render_admin_page()` erklärt oberhalb der Tabelle, dass ein im Beitragsinhalt gespeichertes `alt`-Attribut den Mediathek-Wert überschreibt.
14. Versionsgleichheit: Plugin-Kopf, `BULK_ALT_TEXT_EDITOR_VERSION` und `Stable tag` stehen auf `1.0.1`.
15. Abgrenzung: Es gibt keine Dateioperationen, Generierung, KI, Telemetrie, Import-, Export- oder Netzwerklogik.

## Weitere technische Pflichtpunkte

| Vorgabe | Umsetzung und Fundstelle |
|---|---|
| Englische Oberfläche und Zeichenketten | Alle sichtbaren PHP-Texte in `includes/class-bulk-alt-text-editor.php`, `includes/class-alt-text-list-table.php` und `includes/class-alt-text-rest.php` sind englisch und verwenden die Textdomain. `assets/js/admin.js` erhält seine Texte aus `wp_localize_script()` in `enqueue_admin_assets()`. |
| Englische WordPress.org-Readme | `readme.txt` ist vollständig englisch. Kopfzeilen: geprüftes `Tested up to: 7.1`, fünf markenfreie Tags, `Stable tag: 1.0.1` und `Requires PHP: 7.4`. Beschreibung und FAQ nennen Dateiverzicht, keine KI, keine externen Dienste und den Vorrang eines im Beitrag gespeicherten `alt`-Attributs. Der nicht belegte Screenshot-Abschnitt wurde entfernt. |
| Übersetzungen | WordPress lädt sie automatisch über den Slug. `languages/bulk-alt-text-editor.pot` wird aus den PHP-Quellen erzeugt und enthält auch die Plugin-Kopftexte. |
| Plugin-eigene Namen | PHP-Bezeichner und Datenbankschlüssel beginnen mit `bulk_alt_text_editor_` beziehungsweise `Bulk_Alt_Text_Editor`. Handles, CSS-Klassen und HTML-IDs beginnen mit `bulk-alt-text-editor-`. Der REST-Namensraum steht in `Bulk_Alt_Text_Editor_REST::REST_NAMESPACE`. |
| Relative Plugin-Pfade | `bulk-alt-text-editor.php` lädt Includes mit `dirname( __FILE__ )`. `render_admin_page()` und `enqueue_admin_assets()` leiten Pfade und URLs von `BULK_ALT_TEXT_EDITOR_FILE` ab, dessen Wert `__FILE__` ist. Der Core-Include von `WP_List_Table` nutzt den WordPress-Pfad `ABSPATH`. |
| Kein Debug und keine freie Ausgabe | Die PHP-Dateien enthalten kein Debug-Logging. Sichtbares Markup entsteht nur in `render_admin_page()` oder wird von den `column_*()`-Ausgabefunktionen an `WP_List_Table` zurückgegeben. Der REST-Controller liefert `WP_REST_Response` beziehungsweise `WP_Error`. |
| Keine Werbung | `render_admin_page()`, `readme.txt` und sämtliche lokalisierten Zeichenketten enthalten weder Kaufaufforderung noch Premium-Werbung. Die Andockpunkte in diesem Baubericht sind nur technische Dokumentation und werden nicht im Plugin angezeigt. |
| ABSPATH-Guard | `bulk-alt-text-editor.php` und alle vier PHP-Dateien unter `includes/` beginnen nach dem Dateikommentar mit `defined( 'ABSPATH' ) || exit;`. Es gibt keinen Funktionsaufruf `exit()`. |
| Eigenimplementierung und GPL | Sämtliche Laufzeitlogik steht in den fünf eigenen PHP-/JS-Dateien. Es gibt keine Vendor-Datei, Fremdbibliothek oder Paketdefinition. `LICENSE` enthält GPL Version 2. |
| JavaScript ohne JSX und Build | `assets/js/admin.js` ist direkt ausführbares JavaScript in einer gekapselten Funktion, verwendet `wp.apiFetch` und benötigt keinen Transpiler. Es gibt keine `package.json`, Composer-Datei oder Build-Konfiguration. |
| Keine Datei- oder Netzwerkoperationen | Die Laufzeitdateien enthalten keine PHP-Datei-, Upload-, Download-, HTTP- oder Socket-Funktion. `column_thumbnail()` erzeugt nur WordPress-Medienmarkup aus Datenbankdaten. Der einzige Schreibaufruf ist `update_post_meta()` für `_wp_attachment_image_alt`; WordPress-Transients dienen ausschließlich dem vorgeschriebenen Nutzungscache. |
| Kein unbestellter Funktionsumfang | Es gibt keine KI, automatische Erzeugung aus Dateinamen, Import-, Export-, Umbenennungs-, Größenänderungs- oder Telemetriefunktion. Fundstelle ist die vollständige Laufzeitstruktur unter `includes/` und `assets/js/admin.js`. |

## Fehlerbehebungen in 1.0.1

| Punkt | Umsetzung und Fundstelle |
|---|---|
| BLOCKER 1 | `Bulk_Alt_Text_Editor_Usage_Lookup::preload_usage_counts()` lädt alle Seiteneinträge gemeinsam. `get_cached_usage_counts()` nutzt `wp_cache_get_multiple()` bei externem Objektcache und `wp_prime_option_caches()` beim Optionsspeicher. Eine SQL-Abfrage liefert die Inhalte für alle fehlenden IDs. `set_cached_usage_counts()` schreibt alle Werte und Ablaufzeiten in einer Datenbankabfrage. `prepare_items()` startet die Vorladung vor dem Rendern der Zeilen. |
| BLOCKER 2 | `Bulk_Alt_Text_Editor_REST::update_alt_text()` übergibt `wp_slash( $alt_text )` an `update_post_meta()` und vergleicht den zurückgelesenen, unslashed Wert mit dem erwarteten Alt-Text. |
| H1 | `get_image_counts()` nutzt einen Fünf-Minuten-Transient. `invalidate_image_counts()` hängt an `save_post`, `add_attachment` und `delete_attachment`. Die REST-Route verwirft ihn nach jedem erfolgreichen eigenen Speichervorgang. |
| H2 | Die Tabellenfilter nutzen Whitespace-Regulärausdrücke. Die globale SQL-Zählung nutzt `NOT REGEXP '[^[:space:]]'`. `updateCounter()` vergleicht getrimmte Zustände. |
| H3 | `before_delete_post` ruft `invalidate_deleted_post_usage()` auf und entfernt die Caches aller Bildreferenzen des endgültig gelöschten Beitrags. |
| H4 | `delete_attachment` ruft `invalidate_attachment_usage()` auf und entfernt den Transient des gelöschten Anhangs. |
| H5 | Die Tabelle fragt `post_mime_type=image` ab. Die REST-Route akzeptiert denselben MIME-Vertrag über das Präfix `image/`, auch wenn `_wp_attached_file` fehlt. |
| H6 | `sanitize_alt_text()` nutzt `wp_strip_all_tags()` und `trim()`. Einzelne Kleiner-als-Zeichen bleiben erhalten, Script- und anderes Markup wird entfernt. |
| H7 | Der Screenshot-Abschnitt wurde aus `readme.txt` entfernt, weil keine Bilddatei vorliegt. |
| Version | Plugin-Kopf, Konstante und `Stable tag` stehen auf `1.0.1`. Das Changelog und die POT-Projektversion sind aktualisiert. `Tested up to: 7.1` blieb unverändert. |

## Prüfung 1.0.1

Alle fünf Laufzeit-PHP-Dateien und beide Testskripte bestehen `php -l` unter der Mindestversion PHP 7.4.33 und unter PHP 8.4.17. `tests/test-usage-lookup.php` misst mit 50 Bild-IDs für die Verwendungsermittlung drei Datenbankabfragen bei kaltem Optionscache und eine bei warmem Optionscache. Mit externem Objektcache sind es eine bei kaltem und null bei warmem Cache. Damit liegt die Umsetzung unter den Grenzwerten fünf beziehungsweise zwei.

`tests/test-rest.php` deckt `C:\pfad\datei`, einfache und doppelte Anführungszeichen, einen Backslash am Zeilenende, `5 < 10 Prozent` und `<script>alert(1)</script>Sauber` ab. Die gespeicherten Werte stimmen mit den erwarteten unslashed Werten überein, beim Script-Fall bleibt `Sauber`. Ein Bildanhang mit Bild-MIME-Typ wird ohne lokale Dateiprüfung akzeptiert, ein Nichtbild wird abgewiesen.

Die Übersetzungsvorlage wurde mit `wp i18n make-pot` neu abgeglichen. Die lokal installierte PHPCS-Instanz enthält keinen WordPress-Coding-Standard, deshalb war ein WPCS-Lauf in dieser Umgebung nicht möglich. Es wurde kein Paket installiert.

### Reproduzierbare Prüfkommandos

```bash
find /Users/nilsharder/Documents/PhpstormProjects/_wordpress-plugins/_neu/bulk-alt-text-editor -name '*.php' -print0 | xargs -0 -n1 /Applications/MAMP/bin/php/php7.4.33/bin/php -l
/Applications/MAMP/bin/php/php7.4.33/bin/php /Users/nilsharder/Documents/PhpstormProjects/_wordpress-plugins/_neu/bulk-alt-text-editor/tests/test-usage-lookup.php
/Applications/MAMP/bin/php/php7.4.33/bin/php /Users/nilsharder/Documents/PhpstormProjects/_wordpress-plugins/_neu/bulk-alt-text-editor/tests/test-rest.php
node --check /Users/nilsharder/Documents/PhpstormProjects/_wordpress-plugins/_neu/bulk-alt-text-editor/assets/js/admin.js
/Applications/MAMP/bin/php/php7.4.33/bin/php /usr/local/bin/wp i18n make-pot /Users/nilsharder/Documents/PhpstormProjects/_wordpress-plugins/_neu/bulk-alt-text-editor /tmp/bulk-alt-text-editor-generated.pot --exclude=BAUBERICHT.md
diff -u <(rg -v '^"POT-Creation-Date:' /Users/nilsharder/Documents/PhpstormProjects/_wordpress-plugins/_neu/bulk-alt-text-editor/languages/bulk-alt-text-editor.pot) <(rg -v '^"POT-Creation-Date:' /tmp/bulk-alt-text-editor-generated.pot)
```

Erwartete Harness-Ausgaben:

```text
Usage tests passed: options cold=3 warm=1, external cold=1 warm=0
REST tests passed: 5 value cases, MIME fallback accepted
```

## Andockpunkte für spätere Premium-Funktionen

Die kostenlose Fassung enthält keine Premium-Funktion. Technische Erweiterungen können später an klar getrennten Stellen ansetzen:

* Zusätzliche Tabellenaktionen in `Bulk_Alt_Text_Editor_List_Table`, ohne die bestehende Bildabfrage auf unpaginierte Bestände umzustellen.
* Weitere autorisierte REST-Routen als eigene Controller neben `Bulk_Alt_Text_Editor_REST`.
* Zusätzliche Metadatenlogik als eigene Dienste, ohne den Vertrag zu ändern, dass Bilddateien nie verarbeitet werden.
* Neue Einstellungen über das bereits gekapselte Optionsarray in `Bulk_Alt_Text_Editor::get_options()`.

Jede spätere Schreibfunktion benötigt weiterhin eine eigene Capability-Prüfung, einen Nonce und eine gezielte Validierung der betroffenen Datensätze.

## Sicherheitsentscheidung und Restrisiko

Die Liste zeigt wie die WordPress-Mediathek alle Bilder für Benutzer mit `upload_files`. `column_alt_text()` deaktiviert das Feld, wenn `current_user_can( 'edit_post', $attachment_id )` fehlt. Der REST-Permission-Callback erzwingt dieselbe Objektberechtigung serverseitig. Erratene oder manuell gesendete fremde IDs umgehen die Sperre daher nicht.

Der Verwendungszähler umfasst auftragsgemäß auch Entwürfe, private und geplante Beiträge. Sichtbar ist ausschließlich eine aggregierte Zahl, keine Beitrags-ID, kein Titel, Status, Autor, Link oder Inhalt. Die Seite bleibt durch `upload_files` geschützt. Das geringe Restrisiko, aus dem Zähler auf eine nicht öffentliche Verwendung zu schließen, ist bewusst akzeptiert, weil ein Veröffentlichungsfilter die ausdrücklich verlangte vollständige Verwendungszahl verfälschen würde.
