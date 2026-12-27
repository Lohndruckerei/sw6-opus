import opusApi, { apiError } from '../../service/opus-api';
import { printChip } from '../../format';

const { Mixin } = Shopware;

/**
 * Suche in der Kopfleiste (GET job/search): Bestellnummer, Jobnummer oder Inhalt des QR-Codes vom Laufzettel.
 * Beschriftung nur für Vorleseprogramme, sichtbar ist der Platzhalter: Die Kopfleiste ist niedrig, oben hängt das Sandbox-Schild.
 * Ein Treffer öffnet direkt die Akte, mehrere zeigen eine Auswahl. Ein QR-Leser, der wie eine Tastatur tippt und
 * Enter sendet, funktioniert damit ohne weitere Einrichtung.
 * 0.14: Die Grundnummer findet alle Jobs der Position (normal, ND, REKLA), mit und ohne Leerzeichen („270001 - 1“,
 * „270001-1“); die Treffer zeigen den Chip der Art, abgebrochene sind gekennzeichnet.
 * 0.29 (W2): Strichcode auf dem Laufzettel = Jobnummer; ein genau passender Treffer öffnet die Akte, auch wenn die
 * Grundnummer weitere Jobs findet.
 * Ü1 (DESIGN 7.15): initialTerm kommt aus der Adresse (#/opus?term=10061-1, Sprung aus Ordo, Proba, Versand) und
 * sucht sofort. Ein Treffer öffnet die Akte und ersetzt dabei die Adresse (Zurück springt nicht erneut), sonst meldet
 * „term-handled“ die Zahl der Treffer und den Begriff, damit die Seite term aus der Adresse nimmt; die Trefferliste
 * bleibt offen. Ohne Treffer zeigt die Seite einen leeren Zustand mit „Zur Liste“ statt der Snackbar (Ü1).
 */
export default {
    template: `
<form class="lu-job-search" role="search" :aria-label="$tc('ld-opus.search.label')" :title="$tc('ld-opus.search.help')" @submit.prevent="search">
    <mt-text-field
        v-model="term"
        class="lu-job-search__field"
        :label="$tc('ld-opus.search.label')"
        :placeholder="$tc('ld-opus.search.placeholder')"
        size="small"
    />
    <mt-button variant="secondary" size="small" type="submit" :aria-label="$tc('ld-opus.search.button')" :disabled="term.trim().length < 2 || isLoading">
        <mt-icon name="regular-search" size="14px" />
        <span class="lu-job-search__button-text">{{ $tc('ld-opus.search.button') }}</span>
    </mt-button>
    <ul v-if="hits.length > 1" class="lu-job-search__hits" :aria-label="$tc('ld-opus.search.hits')">
        <li v-for="hit in hits" :key="hit.id">
            <button type="button" @click="open(hit)">
                <strong>{{ hit.jobNumber }}</strong>
                <lu-job-kind-chip :kind="hit.kind || null" :counter="hit.counter || null" :job-number="hit.jobNumber" />
                <ldd-status v-if="hit.status === 'cancelled'" state="off" :label="$tc('ld-opus.jobStatus.cancelled')" />
                <ldd-chip v-if="printChipOf(hit)" color="c4" icon="regular-printer" :label="printChipOf(hit)" :title="hit.lineItem.printLabel || printChipOf(hit)" />
                <span class="ldd-muted">{{ hit.lineItem.label }}</span>
                <span class="ldd-muted">{{ hit.currentStation ? hit.currentStation.name : $tc('ld-opus.jobStatus.' + hit.status) }}</span>
            </button>
        </li>
    </ul>
</form>`,

    mixins: [Mixin.getByName('notification')],

    props: {
        initialTerm: { type: String, default: null },
    },

    emits: ['open-job', 'term-handled'],

    data() {
        return { term: '', hits: [], isLoading: false };
    },

    watch: {
        initialTerm: {
            immediate: true,
            handler(value) {
                if (value && value.trim().length >= 2) {
                    this.term = value.trim();
                    this.search({ fromAddress: true });
                }
            },
        },
    },

    methods: {
        /** 0.15: Chip zur Druckangabe wie in der Warteschlange (nur bei Weiß oder beidseitig) */
        printChipOf(hit) {
            return printChip(hit.lineItem?.print, this.$tc.bind(this));
        },

        async search({ fromAddress = false } = {}) {
            const term = this.term.trim();
            if (term.length < 2) {
                return;
            }
            this.isLoading = true;
            let count = 0;
            try {
                const { items } = await opusApi.search(term);
                this.hits = items;
                count = items.length;
                // 0.29 (W2): gescannter Strichcode = genaue Jobnummer; passt genau ein Treffer, öffnet er auch bei mehreren
                const exact = items.filter((hit) => hit.jobNumber === term || String(hit.id).toLowerCase() === term.toLowerCase());
                if (items.length === 1 || exact.length === 1) {
                    count = 1;
                    this.open(items.length === 1 ? items[0] : exact[0], fromAddress);
                } else if (!items.length && !fromAddress) {
                    this.createNotificationInfo({ message: this.$tc('ld-opus.search.none', 0, { term }) });
                }
            } catch (error) {
                this.createNotificationError({ message: apiError(error).detail || this.$tc('ld-opus.errors.load') });
            } finally {
                this.isLoading = false;
                // Ein Treffer: Die Akte ersetzt die Adresse schon; sonst term aus der Adresse nehmen
                if (fromAddress && count !== 1) {
                    this.$emit('term-handled', count, term);
                }
            }
        },

        /** replace: Sprung aus der Adresse, die Akte ersetzt den Eintrag mit term im Verlauf. */
        open(hit, replace = false) {
            this.hits = [];
            this.term = '';
            this.$emit('open-job', hit, replace);
        },
    },
};
