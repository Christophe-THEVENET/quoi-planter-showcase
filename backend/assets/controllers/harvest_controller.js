import { Controller } from '@hotwired/stimulus';
import { api } from '../lib/http.js';

/** Filet : le retrait a lieu même sans `transitionend` (onglet en arrière-plan, animations réduites). */
const FADE_TIMEOUT = 400;

/** Le temps laissé pour changer d'avis. */
const UNDO_DELAY = 6000;

/*
 * « QUE RÉCOLTER MAINTENANT ? » — écarter un rappel.
 *
 * ⚠️ ÉCARTER N'EST PAS RÉCOLTER. La croix d'une pilule retire le RAPPEL, pas la culture : le
 * suivi reste en cours, avec son conseil du jour, son arrosage et ses jalons. On échelonne une
 * récolte — une carte porte souvent plusieurs pieds de salade, coupés au fil des semaines —, et
 * « j'ai récolté » clôturerait le cycle au premier pied. Le stepper de la carte reste le seul
 * endroit où l'on déclare la récolte, à la fin.
 *
 * Contrôleur SÉPARÉ de `garden` : ce geste ne touche ni au journal, ni aux filtres, ni au cycle.
 */

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    connect() {
        // Rappels ÉCARTÉS à l'écran mais pas encore partis : le DELETE attend l'expiration du
        // toast « Annuler ». Si la page se ferme dans cet intervalle, le minuteur meurt avec elle
        // et la pilule réapparaîtrait au retour : on vide donc la file au `pagehide`.
        this.pending = new Set();
        this.flush = () => {
            for (const id of this.pending) this.#silence(id, { keepalive: true });
            this.pending.clear();
        };
        window.addEventListener('pagehide', this.flush);
        // L'ordre des échéances écrit par le serveur : « Annuler » y retrouve la place d'une pilule
        this.order = [...this.element.querySelectorAll('[data-due]')];
    }

    disconnect() {
        window.removeEventListener('pagehide', this.flush);
    }

    /*
     * La pilule s'efface, la section se referme si c'était la dernière, et un toast laisse le
     * temps de revenir en arrière. Rien n'est envoyé avant son expiration : « Annuler » ne touche
     * donc jamais le serveur.
     */
    dismiss({ currentTarget: button }) {
        const { entryId: id, plantName: name } = button.dataset;
        const chip = button.closest('[data-due]');
        // Pilule DÉJÀ partante : un clavier obstiné ou un double appui tactile ouvrirait deux
        // toasts pour elle, et annuler le premier laisserait le second écarter le rappel.
        if (chip.classList.contains('is-leaving')) return;

        const departure = this.#fadeOut(chip);
        this.pending.add(id);
        this.#offerUndo(name, {
            onAction: () => {
                this.pending.delete(id);
                departure.cancel();
            },
            onExpire: () => {
                departure.finish();
                // Retiré de la file AVANT l'envoi : sans ça, une fermeture d'onglet pile pendant
                // le DELETE en rejouerait un second au `pagehide`.
                this.pending.delete(id);
                this.#silence(id);
            },
        });
    }

    /*
     * Une pilule qui disparaît d'un coup fait sauter toute la rangée, et l'œil ne sait pas
     * laquelle vient de partir : elle s'efface sur place avant de quitter le DOM. `cancel` la
     * remet où elle était, dans l'ordre des échéances.
     */
    #fadeOut(chip) {
        const list = chip.parentElement;

        const settle = () => {
            window.clearTimeout(timeout);
            chip.removeEventListener('transitionend', onFaded);
            chip.classList.remove('is-leaving');
        };
        const finish = () => {
            if (!chip.isConnected) return;
            settle();
            chip.remove();
            this.#syncSection(list);
        };
        const cancel = () => {
            settle();
            if (!chip.isConnected) list.insertBefore(chip, this.#nextInPlace(chip));
            this.#syncSection(list);
        };
        // L'opacité de la pilule elle-même : la transition d'un enfant remonte ici et ne conclut rien
        const onFaded = ({ propertyName, target }) => {
            if ('opacity' === propertyName && target === chip) finish();
        };

        const timeout = window.setTimeout(finish, FADE_TIMEOUT);
        chip.addEventListener('transitionend', onFaded);
        chip.classList.add('is-leaving');

        return { finish, cancel };
    }

    /** La première pilule encore affichée parmi celles qui suivaient : sa voisine a pu être écartée aussi. */
    #nextInPlace(chip) {
        return this.order.slice(this.order.indexOf(chip) + 1).find((card) => card.isConnected) ?? null;
    }

    /** Une section vide se referme : son titre resterait seul au-dessus de rien. */
    #syncSection(list) {
        this.element.hidden = null === list.querySelector('[data-due]');
    }

    #offerUndo(name, callbacks) {
        const detail = {
            message: `Rappel de récolte écarté : ${name}`,
            actionLabel: 'Annuler',
            duration: UNDO_DELAY,
            ...callbacks,
        };
        window.dispatchEvent(new CustomEvent('qp:toast', { detail }));
    }

    #silence(id, options = {}) {
        api(`/api/potager/${id}/rappel-recolte`, { method: 'DELETE', ...options }).catch(() => {
            /* réseau : le rappel revient au prochain chargement, le suivi n'a pas bougé */
        });
    }
}
