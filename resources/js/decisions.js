/*
 * One-tap decisions about suggestions (film and game recommendations). A tap hides the
 * card at once; the decisions go to the server one after another, so none is lost however
 * fast they come, and the server draws nothing for them. When the taps stop the page reads
 * its lists anew, which fills the freed places. A refused decision brings its card back with
 * the reason. The last decision can be taken back from the notice (x-ui.decision-toast).
 *
 * The page component has the methods add(ref[, choice]), dismiss(ref) and undo(ref); add and
 * dismiss answer with { id } / { error }. A card is marked with data-rec="<ref>" and hidden by
 * x-bind:hidden="gone['<ref>']"; a section's cards sit in data-section="<key>" and its count
 * shows left('<key>', <count>). The buttons live in an element with data-mark, data-ref and
 * data-title and call mark($el[, choice]) or skip($el).
 *
 * The page's $wire is kept from init(): inside a method "this.$wire" is the component of the
 * tapped button, which is a nested component for its buttons and nothing once the notice is gone.
 *
 * Usage on the page's root: x-data="oneTapDecisions({ added, dismissed, failed, choices })"
 */
const IDLE = 900;

const registerOneTapDecisions = (Alpine) => Alpine.data('oneTapDecisions', (texts) => {
    let wire = null;

    return {
        gone: {},
        last: null,
        failure: null,
        chain: Promise.resolve(),
        outstanding: 0,
        decisions: 0,
        timer: null,
        stopListening: null,

        init() {
            wire = this.$wire;
            this.stopListening = window.Livewire.hook('morphed', ({ component }) => {
                if (component.id === wire.$id) {
                    this.gone = { ...this.gone };
                }
            });
        },
        destroy() {
            clearTimeout(this.timer);
            this.stopListening?.();
        },

        mark(button, choice = null) {
            const { ref, title } = button.closest('[data-mark]').dataset;
            const call = () => (choice === null ? wire.add(ref) : wire.add(ref, choice));
            this.decide({ ref, title, added: true, choice, id: null }, call);
        },
        skip(button) {
            const { ref, title } = button.closest('[data-mark]').dataset;
            this.decide({ ref, title, added: false, choice: null, id: null }, () => wire.dismiss(ref));
        },
        decide(decision, call) {
            const number = ++this.decisions;
            this.failure = null;
            this.gone[decision.ref] = true;
            this.last = { ...decision, number };
            this.send(call).then(
                (result) => this.settle(decision.ref, number, result ?? {}),
                () => this.settle(decision.ref, number, { error: texts.failed }),
            );
        },
        settle(ref, number, result) {
            const isLast = this.last?.number === number;
            if (result.error) {
                delete this.gone[ref];
                this.failure = result.error;
                this.last = isLast ? null : this.last;
            } else if (isLast) {
                this.last.id = result.id ?? null;
            }
        },
        undo() {
            const { ref } = this.last;
            this.last = null;
            this.decisions++;
            delete this.gone[ref];
            this.send(() => wire.undo(ref)).then(null, () => {
                this.failure = texts.failed;
            });
        },

        /** Runs another method of the page in its turn, e.g. closing the details a decision was made in. */
        ask(method) {
            this.send(() => wire[method]()).catch(() => null);
        },
        send(call) {
            clearTimeout(this.timer);
            this.outstanding++;
            const sent = this.chain.then(call);
            this.chain = sent.catch(() => null).then(() => {
                this.outstanding--;
                this.rest();
            });

            return sent;
        },
        rest() {
            clearTimeout(this.timer);
            if (this.outstanding === 0) {
                this.timer = setTimeout(() => this.reload(), IDLE);
            }
        },
        reload() {
            clearTimeout(this.timer);
            if (this.outstanding > 0) {
                return;
            }
            const seen = this.decisions;
            this.outstanding++;
            this.chain = this.chain.then(() => wire.$refresh()).catch(() => null).then(() => {
                this.outstanding--;
                if (seen === this.decisions) {
                    this.gone = {};
                } else {
                    this.rest();
                }
            });
        },

        left(section, count) {
            const cards = this.$root.querySelectorAll(`[data-section="${section}"] [data-rec]`);

            return count - Array.from(cards).filter((card) => this.gone[card.dataset.rec]).length;
        },
        message(decision) {
            return decision.added
                ? texts.added.replace(':title', decision.title).replace(':choice', texts.choices?.[decision.choice] ?? '')
                : texts.dismissed.replace(':title', decision.title);
        },
    };
});

if (window.Alpine) {
    registerOneTapDecisions(window.Alpine);
} else {
    document.addEventListener('alpine:init', () => registerOneTapDecisions(window.Alpine));
}
