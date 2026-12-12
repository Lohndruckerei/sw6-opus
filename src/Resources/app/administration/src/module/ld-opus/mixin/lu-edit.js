/**
 * „Nur ansehen“ im Opus-Arbeitsplatz (Admin-Design 2.3.0, DESIGN.md 7.12): `luCanEdit` ist false, wenn der Rahmen
 * `ldd-workspace-frame` meldet, dass der Benutzer nur ansehen darf (`ld_opus.viewer` ohne `ld_opus.worker`). Dann blenden
 * die Komponenten alle Aktionen aus (Knöpfe, Scan, Sammelaktionen, Dialoge); Lesen, Suchen und die Akte bleiben.
 * Außerhalb des Rahmens immer true, dort regeln die Rechte allein. Der Server prüft unabhängig davon weiter.
 */
Shopware.Mixin.register('lu-edit', {
    inject: { lddWorkspace: { from: 'lddWorkspace', default: null } },

    computed: {
        luCanEdit() {
            return !this.lddWorkspace || this.lddWorkspace.canEdit !== false;
        },
    },
});
