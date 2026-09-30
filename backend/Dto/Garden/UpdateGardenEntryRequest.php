<?php

namespace App\Dto\Garden;

use App\Enum\EntryStatus;
use App\Enum\IntermediateAction;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps de PATCH /api/potager/{id} : mise à jour partielle (avancement du statut,
 * notes, variété précisée après coup). Les champs absents (null) ne sont pas modifiés.
 */
final readonly class UpdateGardenEntryRequest
{
    public function __construct(
        #[Assert\Choice(callback: [EntryStatus::class, 'values'], message: 'Statut invalide.')]
        public ?string $status = null,

        /**
         * Geste franchi à l'étape intermédiaire, accompagne `status: transplanted` quand le
         * front a dû DEMANDER (repiquage ou éclaircissage — cf. IntermediateAction). Absent
         * partout ailleurs : le serveur déduit alors le seul geste possible.
         */
        #[Assert\Choice(callback: [IntermediateAction::class, 'values'], message: 'Geste invalide.')]
        public ?string $intermediateAction = null,

        /**
         * Correction des dates de la culture. Trois FAITS, jamais une estimation : le jour
         * du départ (semis/plantation), celui de l'étape intermédiaire et celui de la
         * récolte. Les jalons prévisionnels, eux, restent dérivés et ne se saisissent pas —
         * les corriger à la main produirait une valeur qui n'est ni le modèle ni un fait.
         *
         * La cohérence de la chaîne (départ ≤ étape ≤ récolte, rien dans le futur) se
         * vérifie dans le contrôleur : elle dépend de l'état déjà en base.
         */
        #[Assert\Date(message: 'Date invalide (attendu AAAA-MM-JJ).')]
        public ?string $plantingDate = null,

        #[Assert\Date(message: 'Date invalide (attendu AAAA-MM-JJ).')]
        public ?string $transplantedAt = null,

        #[Assert\Date(message: 'Date invalide (attendu AAAA-MM-JJ).')]
        public ?string $harvestedAt = null,

        #[Assert\Length(max: 2000)]
        public ?string $notes = null,

        /** Variété précisée après coup (T3 Lot 10) — doit appartenir à la plante du suivi. */
        #[Assert\Length(max: 120)]
        public ?string $varietySlug = null,

        /** Variété saisie à la main quand elle n'est pas dans les fiches (retouche Lot 10). */
        #[Assert\Length(min: 2, max: 80, minMessage: 'Variété trop courte (2 caractères minimum).', maxMessage: 'Variété trop longue (80 caractères maximum).')]
        public ?string $customVariety = null,

        /** true = retirer la variété du suivi (liée OU libre) — clic badge, champ vidé. */
        public ?bool $removeVariety = null,
    ) {
    }
}
