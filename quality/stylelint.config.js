// ─────────────────────────────────────────────────────────────────────────────
// Le design system, en règles VÉRIFIABLES.
//
// Toutes les règles ci-dessous étaient déjà écrites — en prose, dans les
// commentaires des rôles et le README des styles. Une règle que rien ne vérifie
// est une intention : au dernier relevé, il restait 146 couleurs en dur, ~30
// rayons hors échelle et 9 seuils responsive écrits à la main, malgré les
// « YOU MUST » posés partout. C'est ce fichier qui les rend opposables.
//
// Volontairement SANS `extends` : les configs standard apportent des centaines
// de remarques cosmétiques qui noient les quelques règles qui portent le sens du
// projet. On n'ajoute une règle ici que si sa violation est un vrai défaut.
//
// `make lint-css` en local, job bloquant en CI. Pas de Node dans le BUILD (les
// styles sont compilés par le binaire Dart Sass de sass-bundle) : Node ne sert
// qu'à l'outillage de développement, comme Vitest.
// ─────────────────────────────────────────────────────────────────────────────

export default {
    customSyntax: 'postcss-scss',

    rules: {
        // ── Couleurs ────────────────────────────────────────────────────────
        // Aucun hexadécimal hors de `base/_tokens.scss`. C'est la règle qui a le
        // plus dérivé : le lime du projet a été retapé à la main alors que
        // `--qp-lime` existait, et le gris `--qp-text-muted` avait deux valeurs
        // concurrentes à deux points d'écart.
        'color-no-hex': [true, {
            message: 'Couleur en dur : la déclarer dans base/_tokens.scss et utiliser var(--qp-…).',
        }],

        // La règle ci-dessus ne voit que les HEXADÉCIMAUX, et c'est la moitié du
        // problème : `rgba(155, 187, 62, 0.16)` est une couleur en dur comme une
        // autre. C'est même par là que le lime du registre SOMBRE (#9BBB3E) a
        // survécu à la bascule en clair — vingt fois, dans dix feuilles, sous une
        // teinte qui n'existe plus nulle part dans la charte, et qu'aucune
        // compilation ne pouvait signaler.
        // `color-mix()` tombe sous la même règle : il FABRIQUE une couleur au point
        // d'emploi, avec un dosage choisi à l'œil. Il y en avait dix — 7, 14, 16,
        // 18, 22, 28, 32, 40, 45, 55 % — pour trois gestes (un lavis de survol, un
        // filet, un anneau). Une échelle de dix crans que personne n'a décidée.
        // Ce qui manque, ce n'est jamais la valeur : c'est le JETON. Les sept
        // ajoutés au nettoyage sont dans `base/_tokens.scss`.
        'function-disallowed-list': [
            ['rgb', 'rgba', 'hsl', 'hsla', 'color-mix'],
            { message: 'Couleur en dur ou calculée : la déclarer dans base/_tokens.scss et utiliser var(--qp-…).' },
        ],

        // ── Responsive ──────────────────────────────────────────────────────
        // Aucun seuil écrit à la main : tout passe par `up()` / `down()`
        // (abstracts/_breakpoints.scss). Avant, 9 seuils distincts cohabitaient,
        // dont `720px` en `min-width` ET en `max-width` — les deux blocs
        // s'appliquaient à 720px pile.
        'media-feature-name-disallowed-list': [
            ['min-width', 'max-width', 'min-height', 'max-height'],
            { message: 'Seuil en dur : utiliser @include up(md) / down(sm) (abstracts/_breakpoints.scss).' },
        ],

        // ── Rôles ───────────────────────────────────────────────────────────
        'declaration-property-value-allowed-list': {
            // Cinq crans de rayon, et rien d'autre. `calc(var(--qp-r-lg) - 1px)`
            // reste permis : il RÉFÉRENCE l'échelle au lieu de la contourner.
            // Les LONGHANDS sont couverts aussi (`border-top-left-radius`…) : le
            // calendrier arrondissait ses extrémités de piste à 7px par ce biais,
            // hors de toute échelle et hors de portée d'une règle sur le raccourci.
            '/^border(-[a-z]+){0,2}-radius$/': ['/var\\(--qp-r/', '0', 'inherit', '50%'],
        },

        'declaration-property-value-disallowed-list': {
            // Une police se prend dans les jetons. `inherit` reste permis : c'est
            // ce qu'écrit un <button> ou un <input> pour retrouver la police du
            // corps, et c'est le bon geste.
            'font-family': ['/^(?!var\\(--qp-font|inherit$)/'],
            // Une taille de texte se choisit au PIXEL. Les huit demi-pixels de
            // l'app (8.5, 9.5, 10.5, 11.5, 13.5…) n'étaient pas des décisions :
            // cinq n'apparaissaient qu'une fois. Les trois qui portaient un rôle
            // sont nommés — `var(--qp-fs-note|value|body)`, cf. base/_tokens.scss.
            'font-size': ['/\\d+\\.\\d+px/'],
            // ESPACEMENTS : grille de 2px, donc aucune valeur impaire.
            //
            // Pas d'échelle `--qp-sp-*` : elle serait de la décoration. Le relevé
            // des 500+ espacements du projet montre une grille de 2px déjà
            // respectée partout (12px ×69, 8px ×65, 14px ×61, 10px ×57, 6px ×52…) ;
            // ce qui manquait, ce n'était pas des noms, c'étaient les 81 valeurs
            // impaires posées à l'œil (7px ×16, 9px ×16, 13px ×15, 11px ×11…).
            // Une échelle nommée que rien n'oblige à employer serait exactement la
            // « règle écrite que personne ne vérifie » qu'on est en train de retirer.
            //
            // `1px` reste permis : c'est l'unité du filet, pas un espacement — un
            // badge se cale à `1px 6px` parce qu'il longe une bordure.
            // Pas préféré au-delà de 24px : 4px (24, 28, 32, 40, 48, 64).
            '/^(padding|margin|gap|row-gap|column-gap|inset)/': ['/(^|[^0-9.])(?!1px)\\d*[13579]px/'],
        },

        // ── Hygiène ─────────────────────────────────────────────────────────
        // `!important` est un aveu de cascade mal ordonnée. `app.scss` EST le
        // manifeste de cascade : c'est là qu'on règle un problème d'ordre.
        'declaration-no-important': [true, {
            message: '!important : régler l\'ordre dans app.scss plutôt que forcer.',
        }],
        'no-duplicate-selectors': true,
        'no-descending-specificity': null,
    },

    overrides: [
        {
            // ── LA POLICE SE PREND DANS UN RÔLE, PAS DANS UNE FEUILLE ───────
            // La règle globale ci-dessus vérifie la VALEUR (un jeton, jamais une
            // pile de polices écrite à la main). Elle ne dit rien du LIEU, et le
            // relevé du 2026-08-28 a compté 83 `font-family: var(--qp-font…)`
            // hors de `roles/` — 29 dans des feuilles de page. Toutes conformes,
            // et toutes fautives au regard de la règle du projet : « ne jamais
            // re-déclarer police/taille/fond/rayon dans une feuille de page,
            // ajouter au rôle ».
            //
            // C'est de là que vient la première famille de duplications du
            // relevé : 21 réécritures du triplet police + taille + graisse,
            // c'est-à-dire un rôle de texte recopié propriété par propriété.
            // Chacune est un endroit de plus où l'échelle typographique peut
            // diverger sans que rien ne le signale.
            //
            // `inherit` reste permis : c'est ce qu'écrit un <button> ou un
            // <input> pour retrouver la police du corps, et c'est le bon geste.
            files: [
                'backend/assets/styles/pages/**/*.scss',
                'backend/assets/styles/components/**/*.scss',
                'backend/assets/styles/layout/**/*.scss',
            ],
            rules: {
                'declaration-property-value-disallowed-list': {
                    'font-family': ['/^var\\(--qp-font/'],
                    'font-size': ['/\\d+\\.\\d+px/'],
                    '/^(padding|margin|gap|row-gap|column-gap|inset)/': ['/(^|[^0-9.])(?!1px)\\d*[13579]px/'],
                },
            },
        },
        {
            // LA DETTE DU 2026-08-28 : les 52 feuilles qui déclaraient déjà une
            // police quand la règle ci-dessus a été posée. La liste est un
            // inventaire, pas une permission — elle a vocation à se vider, et rien
            // ne peut s'y ajouter par mégarde : un fichier neuf n'y est pas, donc la
            // règle mord.
            //
            // ⚠️ CETTE LISTE N'EST PAS UNE LISTE DE FAUTES, et c'est la mesure qui le dit.
            // Sur les 36 déclarations de `pages/`, 32 nomment la police du CORPS que `body`
            // pose déjà : ce ne sont pas des rôles recopiés mais des redites d'héritage.
            // Sept étaient carrément NÉCESSAIRES (un `<button>` n'hérite pas `font-family`),
            // et une règle de reset les a remplacées. Les autres doivent RESTER : « hérite de
            // body » ne se lit pas dans la feuille — le `<small>` de « /mois » vit sous un
            // prix en police d'affichage, retirer sa ligne le ferait hériter du parent.
            //
            // Trier les survivantes a été tenté au navigateur, en comparant la police calculée
            // de chaque élément à celle de son parent. La méthode marche mais ne conclut que
            // pour la page ouverte : un `.qp-btn` posé sous un bloc en police d'affichage
            // aurait besoin de sa déclaration là où il n'en a pas besoin ailleurs. Couvrir
            // toutes les pages, connectées comprises, pour environ 800 octets de CSS n'a pas
            // paru un bon échange. La règle garde donc son vrai rôle : empêcher qu'une
            // feuille NEUVE en ajoute.
            //
            // Les dernières entrées sont des MORCEAUX de feuilles déjà inscrites,
            // détachées à la scission du 2026-08-28. C'est la règle qui les a réclamées :
            // un morceau n'hérite pas de l'exemption de son parent, et c'est très bien —
            // scinder un fichier ne doit pas être un moyen de faire voyager sa dette
            // sans que rien ne le dise.
            files: [
                'backend/assets/styles/components/_auth-form-google-fields.scss',
                'backend/assets/styles/components/_auth-form-google.scss',
                'backend/assets/styles/components/_auth-form.scss',
                'backend/assets/styles/components/_back-pill.scss',
                'backend/assets/styles/components/_button.scss',
                'backend/assets/styles/components/_calendar.scss',
                'backend/assets/styles/components/_chip.scss',
                'backend/assets/styles/components/_city-picker.scss',
                'backend/assets/styles/components/_context-block.scss',
                'backend/assets/styles/components/_context-pills.scss',
                'backend/assets/styles/components/_context-weather.scss',
                'backend/assets/styles/components/_controls-choice.scss',
                'backend/assets/styles/components/_controls-progress.scss',
                'backend/assets/styles/components/_controls-switch.scss',
                'backend/assets/styles/components/_controls.scss',
                'backend/assets/styles/components/_datepicker.scss',
                'backend/assets/styles/components/_garden-button.scss',
                'backend/assets/styles/components/_moon-badge.scss',
                'backend/assets/styles/components/_photo-card-thumb.scss',
                'backend/assets/styles/components/_photo-card.scss',
                'backend/assets/styles/components/_reco-card-actions.scss',
                'backend/assets/styles/components/_reco-card-body.scss',
                'backend/assets/styles/components/_reco-card.scss',
                'backend/assets/styles/components/_reco-overlay.scss',
                'backend/assets/styles/components/_reco-sections.scss',
                'backend/assets/styles/components/_split-page-panel-facts.scss',
                'backend/assets/styles/components/_split-page-panel.scss',
                'backend/assets/styles/components/_split-page.scss',
                'backend/assets/styles/components/_states.scss',
                'backend/assets/styles/layout/_footer.scss',
                'backend/assets/styles/layout/_header.scss',
                'backend/assets/styles/layout/_mobile-nav.scss',
                'backend/assets/styles/pages/_admin-security-banners.scss',
                'backend/assets/styles/pages/_admin-security-panel.scss',
                'backend/assets/styles/pages/_admin-security.scss',
                'backend/assets/styles/pages/_catalog-range-legend.scss',
                'backend/assets/styles/pages/_catalog-range.scss',
                'backend/assets/styles/pages/_catalog.scss',
                'backend/assets/styles/pages/_error.scss',
                'backend/assets/styles/pages/_garden-card-milestone.scss',
                'backend/assets/styles/pages/_garden-card-states.scss',
                'backend/assets/styles/pages/_garden-card-title.scss',
                'backend/assets/styles/pages/_garden-card.scss',
                'backend/assets/styles/pages/_garden-chat.scss',
                'backend/assets/styles/pages/_garden-journal.scss',
                'backend/assets/styles/pages/_garden.scss',
                'backend/assets/styles/pages/_home-signature.scss',
                'backend/assets/styles/pages/_home.scss',
                'backend/assets/styles/pages/_onboarding-city.scss',
                'backend/assets/styles/pages/_premium.scss',
                'backend/assets/styles/pages/_results.scss',
            ],
            rules: {
                'declaration-property-value-disallowed-list': {
                    'font-family': ['/^(?!var\\(--qp-font|inherit$)/'],
                    'font-size': ['/\\d+\\.\\d+px/'],
                    '/^(padding|margin|gap|row-gap|column-gap|inset)/': ['/(^|[^0-9.])(?!1px)\\d*[13579]px/'],
                },
            },
        },
        {
            // Le seul fichier qui a le droit d'écrire une couleur.
            files: ['backend/assets/styles/base/_tokens.scss'],
            rules: { 'color-no-hex': null, 'function-disallowed-list': null },
        },
        {
            // Le seul fichier qui a le droit d'écrire un seuil.
            files: ['backend/assets/styles/abstracts/_breakpoints.scss'],
            rules: { 'media-feature-name-disallowed-list': null },
        },
        {
            // `prefers-reduced-motion` coupe les animations : c'est justement le
            // cas où il faut passer devant tout le reste.
            files: ['backend/assets/styles/base/_motion.scss'],
            rules: { 'declaration-no-important': null },
        },
        {
            // @font-face déclare la police, il ne la consomme pas.
            files: ['backend/assets/styles/base/_fonts.scss'],
            rules: { 'declaration-property-value-disallowed-list': null },
        },
        {
            // Le back-office est compilé à part et pilote les variables de
            // Bootstrap/EasyAdmin, dont les noms et les formats ne sont pas les
            // nôtres. Il LIT les mêmes jetons (cf. admin/_tokens.scss) — c'est ce
            // qui compte ; le reste est de l'interopérabilité.
            files: ['backend/assets/styles/admin.scss', 'backend/assets/styles/admin/**/*.scss'],
            rules: {
                'color-no-hex': null,
                'declaration-property-value-allowed-list': null,
                'declaration-property-value-disallowed-list': null,
                'function-disallowed-list': null,
            },
        },
    ],
};
