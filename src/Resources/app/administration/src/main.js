// Admin-Design: generiert aus ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design (dort ändern, nicht hier)
import './ld-admin-design';
import './module/ld-opus';

// Snippets (snippet/de-DE.json, en-GB.json) nicht importieren: Shopware liefert sie beim Start über
// GET /api/_admin/snippets aus (SnippetFinder sucht in src/ jedes Plugins). Ein Import legte die ~150 KB Texte
// zusätzlich in den Einstieg, den jede Admin-Seite lädt – auch außerhalb von Opus.
