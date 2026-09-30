import { Controller } from '@hotwired/stimulus';
import { api } from '../lib/http.js';

/*
 * « QUE RÉCOLTER MAINTENANT ? » — écarter un rappel.
 *
 * ⚠️ ÉCARTER N'EST PAS RÉCOLTER (demande client du 2026-09-05). La croix d'une pilule
 * retire le RAPPEL, pas la culture : le suivi reste en cours, avec son conseil du jour, son
 * arrosage et ses jalons. On échelonne une récolte — une carte porte souvent plusieurs
 * pieds de salade, coupés au fil des semaines —, et « j'ai récolté » clôturerait le cycle
 * au premier pied. Le stepper de la carte reste le seul endroit où l'on déclare la récolte,
 * à la fin.
 *
 * Contrôleur SÉPARÉ de `garden`, qui pèse déjà 953 lignes : ce geste ne touche ni au
 * journal, ni aux filtres, ni au cycle. Il n'a rien à partager avec lui.
 */

/* stimulusFetch: 'lazy' */
export default class extends Controller {
    connect() {
        // Rappels ÉCARTÉS à l'écran mais pas encore partis : le DELETE n'est envoyé qu'à
        // l'expiration du toast « Annuler ». Même précaution que le retrait d'une culture
        // (cf. `garden_controller`) — si la page se ferme dans cet intervalle, le minuteur
        // meurt avec elle et la pilule réapparaîtrait au retour. On vide donc la file au
        // `pagehide`, en `keepalive`.
        this.pending = new Set();
        this.flush = () => {
            for (const id of this.pending) {
                api(`/api/potager/${id}/rappel-recolte`, { method: 'DELETE', keepalive: true });
            }
            this.pending.clear();
        };
        window.addEventListener('pagehide', this.flush);
    }

    disconnect() {
        window.removeEventListener('pagehide', this.flush);
    }

    /*
     * La pilule s'efface, la section se referme si c'était la dernière, et un toast laisse
     * ~6 s pour revenir en arrière. Rien n'est envoyé avant l'expiration : « Annuler » ne
     * touche donc jamais le serveur.
     */
    dismiss(event) {
        const button = event.currentTarget;
        const { entryId: id, plantName: name } = button.dataset;
        const chip = button.closest('.qp-pot-chip');
        // Pilule DÉJÀ partante : on ne relance rien. `pointer-events: none` l'empêche à la
        // souris, mais pas un clavier obstiné ni un double appui tactile — et deux passages
        // ici, c'est deux toasts pour une pilule : annuler le premier laisse le second
        // expirer, donc écarter quand même le rappel que l'on vient de rétablir. Mesuré.
        if (chip.classList.contains('is-leaving')) return;
        const list = chip.parentElement;
        const section = this.element;

        // Repères de restauration : ancre + parent, pour réinsérer la pilule à sa place
        // dans l'ordre des échéances plutôt qu'en fin de liste.
        const anchor = chip.nextElementSibling;

        // ── LE DÉPART EST ANIMÉ ─────────────────────────────────────────────────────────
        // Une pilule qui disparaît d'un coup fait sauter toute la rangée (les suivantes se
        // décalent) et l'œil ne sait pas laquelle vient de partir. Elle s'efface sur place
        // avant de quitter le DOM. Contrairement à une carte, on ne replie pas sa HAUTEUR :
        // c'est un élément d'une rangée qui passe à la ligne, sa hauteur n'est pas la sienne.
        let settled = false;
        const finish = () => {
            if (settled) return;
            settled = true;
            chip.classList.remove('is-leaving');
            chip.remove();
            // Section vidée : elle se referme, sinon son titre resterait seul au-dessus
            // d'une liste vide.
            if (!list.querySelector('.qp-pot-chip')) section.hidden = true;
        };
        const restore = () => {
            settled = true;
            chip.classList.remove('is-leaving');
            if (!chip.isConnected) list.insertBefore(chip, anchor);
            section.hidden = false;
        };

        chip.classList.add('is-leaving');
        // ⚠️ On n'attend QUE l'opacité, et sur la pilule elle-même : la transition d'un
        // enfant remonte ici et ne doit rien conclure (piège déjà payé sur le retrait d'une
        // culture, où un `{ once: true }` coupait le repli à 70 % de sa course).
        const onEnd = (e) => {
            if ('opacity' !== e.propertyName || e.target !== chip) return;
            chip.removeEventListener('transitionend', onEnd);
            finish();
        };
        chip.addEventListener('transitionend', onEnd);
        // Filet : sans `transitionend` (onglet en arrière-plan, « réduire les animations »),
        // le retrait doit avoir lieu quand même.
        const safety = window.setTimeout(finish, 400);

        this.pending.add(id);

        window.dispatchEvent(
            new CustomEvent('qp:toast', {
                detail: {
                    message: `Rappel de récolte écarté : ${name}`,
                    actionLabel: 'Annuler',
                    duration: 6000,
                    onAction: () => {
                        window.clearTimeout(safety);
                        this.pending.delete(id);
                        chip.removeEventListener('transitionend', onEnd);
                        restore();
                    },
                    onExpire: () => {
                        window.clearTimeout(safety);
                        finish();
                        // Retiré de la file AVANT l'envoi : sans ça, une fermeture d'onglet
                        // pile pendant le DELETE en rejouerait un second au `pagehide`.
                        this.pending.delete(id);
                        api(`/api/potager/${id}/rappel-recolte`, { method: 'DELETE' }).catch(() => {
                            /* réseau : le rappel revient au prochain chargement, le suivi n'a pas bougé */
                        });
                    },
                },
            }),
        );
    }
}
