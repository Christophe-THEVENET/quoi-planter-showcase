# Quoi planter ? — Showcase technique
### SaaS de jardinage : quoi semer aujourd'hui, chez vous, selon le climat, la météo et la lune

> **Extrait technique d'un projet privé.** Ce dépôt n'est pas l'application : c'est une
> sélection de code réel — un flux métier complet, les garde-fous de qualité et la chaîne
> d'intégration — destinée à montrer comment le projet est construit.

<br>

![PHP](https://img.shields.io/badge/PHP_8.3-777BB4?style=flat&logo=PHP&logoColor=white)
![Symfony](https://img.shields.io/badge/Symfony_7.4_LTS-000000?style=flat&logo=Symfony&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL_16-4169E1?style=flat&logo=PostgreSQL&logoColor=white)
![Redis](https://img.shields.io/badge/Redis_7-DC382D?style=flat&logo=Redis&logoColor=white)
![Twig](https://img.shields.io/badge/Twig-1F1F1F?style=flat&logo=Twig&logoColor=white)
![Stimulus](https://img.shields.io/badge/Stimulus-77E8B9?style=flat&logo=stimulus&logoColor=black)
![Turbo](https://img.shields.io/badge/Turbo-5CD8E5?style=flat)
![Sass](https://img.shields.io/badge/Sass-CC6699?style=flat&logo=Sass&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-2496ED?style=flat&logo=Docker&logoColor=white)
![Coolify](https://img.shields.io/badge/Coolify-6C47FF?style=flat)
![PHPUnit](https://img.shields.io/badge/PHPUnit-366488?style=flat&logo=php&logoColor=white)
![PHPStan](https://img.shields.io/badge/PHPStan_niveau_6-1F8FBF?style=flat)

---

## Le projet

Un jardinier débutant qui ouvre un calendrier de semis générique tombe sur la même colonne
« mars-avril » qu'il habite à Dunkerque ou à Perpignan. C'est faux dans les deux cas.

« Quoi planter ? » répond à une seule question, mais correctement : **que semer ou planter
aujourd'hui, à cette commune précise**, en croisant la zone climatique, la météo réelle des
prochains jours, le calendrier lunaire et les alertes officielles (Vigilance Météo-France,
restrictions d'eau VigiEau). S'y ajoutent un suivi de potager personnel et une formule
premium.

**Chiffres du catalogue** : 111 espèces et 124 variétés, fiches rédigées à la main,
rattachées à des zones climatiques et à des fenêtres de culture.

**État** : développement avancé, suite de tests verte, première mise en production en cours
de préparation.

---

## L'architecture, et pourquoi

### API-first, une seule origine

Backend Symfony servant une **API JSON** et un **front web Twig same-origin** (Symfony UX :
Turbo + Stimulus + Live Components). Une application mobile React Native est prévue en v2
**sur la même API** — c'est elle qui a dicté le découpage.

### 🔴 Le SPA React a été retiré en cours de route

Le projet a commencé avec un SPA Vite + React séparé. Il a été **supprimé** au profit de Twig
+ Symfony UX. La raison est concrète, pas idéologique : un SPA sur son origine et des pages
Twig ne pouvaient pas partager le même header sans dérive visuelle ni fuite de cascade CSS.
Deux fronts, deux vérités, un seul designer.

Ce que ça a coûté : une migration en quatre étapes. Ce que ça a rendu : un seul rendu, une
seule cascade, une navigation sans rechargement quand même (Turbo), et le référencement qui
va avec le rendu serveur.

### Déterministe d'abord, l'IA ne fait que la mise en forme

C'est **l'invariant central du produit** :

> Le moteur de recommandation et la modulation météo sont du **calcul pur** (seuils et
> règles). L'IA (Gemini Flash) ne fait **que la présentation d'un texte** portant sur des
> plantes déjà filtrées valides. **Jamais de donnée horticole factuelle.**

Un garde-fou déterministe rejette toute reformulation qui contredirait le verdict calculé :
une culture jugée « à reporter » ne peut pas ressortir avec « c'est le moment ». Sans lui, un
modèle de langage finit toujours par encourager un semis que le moteur venait de refuser.

Cette règle a une conséquence assumée : le diagnostic de maladie par photo, techniquement à
portée, a été **écarté**. Produire un fait horticole par IA sur une décision qui engage la
récolte de quelqu'un, sans filet déterministe, sort du contrat.

### Un contrôleur de 1 066 lignes découpé en cinq façades

`GardenController` portait 17 routes et 15 dépendances. Il a été scindé en cinq contrôleurs
par domaine — les cultures, l'état du jour, le journal des gestes, le chat, les photos —
**sans qu'aucune route ne change** : elles sont au contrat d'API et le mobile de la v2 vise
la même. Un test dédié (`GardenRouteContractTest`, inclus ici) épingle la liste complète :
un ajout la fait échouer autant qu'un retrait.

---

## Les garde-fous

C'est la partie du projet dont je suis le plus satisfait : **des règles écrites en prose dans
les commentaires ne tiennent pas.** Ce qui tient, c'est ce qui casse la CI.

### La chaîne, à chaque livraison

```
branche de travail  →  push  →  GitHub Actions  →  PR vers dev  →  PR vers main
                                (2 jobs bloquants)                 (28 PR à ce jour)
```

Aucun commit direct sur `main` : chaque livraison passe par une pull request depuis `dev`,
et la CI doit être verte. **28 pull requests fusionnées** à ce jour.

### Ce que la CI vérifie — [`quality/ci.yml`](quality/ci.yml)

| Job | Contenu | Pourquoi il existe |
|---|---|---|
| **Styles** (~20 s) | stylelint + 2 scripts maison | Il tombe le premier quand c'est une dérive de style, avant les 40 s de PHPUnit |
| **Back** | PHPUnit + PHPStan niveau 6 + `composer audit` | La suite métier, l'analyse statique, les avis de sécurité des dépendances |

**1 316 tests, 4 506 assertions**, tous services externes bouchonnés (Gemini, Open-Meteo,
Vigilance, VigiEau, Stripe) : aucun appel réseau en CI.

### Trois vérifications mécaniques écrites pour ce projet

**1. Le design system — [`quality/stylelint.config.js`](quality/stylelint.config.js)**

Couleurs hors jetons, rayons hors des cinq crans, seuils responsive écrits à la main,
espacements impairs, demi-pixels, polices redéclarées dans une feuille de page. Au relevé qui
a motivé ces règles : **146 couleurs en dur, une trentaine de rayons hors échelle, 9 seuils
responsive**. La règle « une couleur vient d'un jeton » existait depuis le début — rien ne
l'appliquait.

Le fichier porte aussi un **inventaire de dette** explicite : les feuilles qui violaient déjà
la règle au moment où elle a été posée sont listées, avec leur motif. La liste a vocation à
se vider, et rien ne peut s'y ajouter par mégarde — un fichier neuf n'y est pas, donc la
règle mord.

**2. Les jetons référencés — [`quality/scripts/check-design-tokens.mjs`](quality/scripts/check-design-tokens.mjs)**

Un `var(--qp-inexistant, #fff)` est du CSS parfaitement valide : le navigateur affiche le
repli sans rien dire, et ni Sass ni stylelint ne le signalent. Le script relève **cinq jetons
référencés à trente endroits qui n'étaient déclarés nulle part**, dont certains dans des
templates Twig que stylelint ne lit pas. Il vérifie aussi qu'aucun repli n'est *mort* — un
repli qui ne sert jamais dérive sans que personne ne le voie.

**3. Le plafond de lignes — [`quality/scripts/check-file-size.mjs`](quality/scripts/check-file-size.mjs)**

La règle « ~150 lignes par partiel, jamais de feuille fourre-tout » était appliquée
sérieusement… quand on y pensait. Au relevé : **32 partiels sur 87 avaient repassé les 150
lignes, douze les 300.** Le script distingue deux cas — un fichier neuf trop gros, et un
fichier déjà connu **qui grandit encore** — et échoue dans les deux. Un grossissement assumé
se réinscrit explicitement : le geste est délibéré et se relit dans le diff.

---

## Ce que contient ce dépôt

Un **flux métier complet** — le suivi d'une culture dans « Mon potager » — de la route au
test, plus les garde-fous ci-dessus.

```
backend/
  Controller/GardenEntryController.php      Les cultures : lister, ajouter, corriger, retirer
  Controller/GardenFragmentController.php   Les fragments Twig re-rendus après une écriture
  Dto/Garden/                               DTO d'entrée et de sortie (jamais d'entité exposée)
  Entity/GardenEntry.php                    Le modèle du suivi de culture
  Service/Garden/
    GardenJournal.php                       Assemblage et groupement, droits inclus
    GardenAllowance.php                     Le plafond du forfait gratuit
    GardenEntryWriter.php                   Les écritures
    CultureProgress.php                     Les règles de cycle : étapes, dates dérivées
frontend/
  controllers/harvest_controller.js         Contrôleur Stimulus (retrait optimiste + annulation)
  templates/_harvest.html.twig              Le gabarit correspondant
tests/
  GardenHarvestReminderTest.php             Tests fonctionnels d'une fonctionnalité complète
  GardenRouteContractTest.php               Le contrat de routes, épinglé
quality/                                    CI, stylelint, les deux scripts de vérification
devops/docker-compose.yml                   L'environnement de développement
docs/architecture.md                        Les décisions et leurs raisons
```

### Deux choses à regarder en particulier

**Les commentaires.** Ils expliquent *pourquoi*, pas *quoi* — et souvent ils racontent un
défaut réel et sa cause. Exemples présents dans cet extrait : pourquoi écarter un rappel de
récolte n'est pas déclarer une récolte ; pourquoi `expiresIn` se lit sur le claim JWT et
jamais sur le cookie ; pourquoi une lecture de potager est mémoïsée mais n'est pas un cache.

**Les tests.** Ils décrivent une règle métier, pas un appel de méthode. Le nom dit la règle :
`testMovingTheHarvestDateBringsTheReminderBack`, `testALockedCultureCanStillSilenceItsReminder`.

---

## Stack technique

### Backend
| Technologie | Rôle |
|---|---|
| PHP 8.3 / Symfony 7.4 LTS | Framework, API JSON et rendu web |
| Doctrine ORM / PostgreSQL 16 | Persistance — 88 migrations |
| Redis 7 | Cache des recommandations par zone climatique, limiteurs de débit |
| API Platform | CRUD du référentiel ; la logique métier reste en contrôleurs custom |
| LexikJWT + refresh token | Authentification, cookies HttpOnly côté web, jetons en corps côté mobile |
| Gemini Flash | Présentation de texte uniquement (cf. l'invariant plus haut) |
| Messenger + Scheduler | Alertes quotidiennes, digest hebdomadaire |

### Front web
| Technologie | Rôle |
|---|---|
| Twig + Symfony UX | Turbo, Stimulus, Live Components — navigation sans rechargement |
| AssetMapper | Aucun build Node : les assets passent par PHP |
| Sass (binaire Dart) | **132 partiels** compilés en une seule feuille ; l'ordre des `@use` **est** l'ordre de cascade |
| CSP stricte | Nonce généré côté application ; le CSS passe par `<link>`, jamais importé en JS |

> **Node ne construit rien ici.** Il ne sert qu'à l'outillage de vérification (stylelint et
> les deux scripts). Les images Docker, de développement comme de production, n'en
> contiennent pas.

### Services et infrastructure
Open-Meteo (auto-hébergé), Vigilance Météo-France, VigiEau, geo.api.gouv.fr, Stripe, Resend,
Sentry · Docker, Coolify, VPS Hetzner.

---

## Méthode de travail

Projet mené **en solo**, en développement assisté par IA (Claude / Claude Code d'Anthropic).

Mon rôle : la conception et les arbitrages. J'ai défini le produit et son modèle économique,
tranché l'architecture — API-first, retrait du SPA React, découpage en façades, frontière
entre le déterministe et l'IA —, établi et validé la recette du moteur de recommandation et
la matrice de règles météo, arrêté la charte graphique et le design system, et fait la recette
fonctionnelle écran par écran.

Cette dernière partie est celle qui se voit le moins et qui compte le plus : une grande
partie des corrections de ce projet part d'un défaut que j'ai constaté à l'écran et
caractérisé — un jambage de titre rogné par un `overflow`, un décalage de cinq pixels sur
l'accueil, une barre de recherche qui venait coller le bloc au-dessus d'elle. Le code les
corrige ; encore faut-il les voir, et savoir dire pourquoi c'est faux.

C'est le mode de travail qui m'a permis de sortir seul, en quelques mois, une application de
cette taille avec une suite de tests verte, une architecture documentée et des garde-fous qui
tiennent sans moi.

---

## Autres projets

- **[boulio-showcase](https://github.com/Christophe-THEVENET/boulio-showcase)** — plateforme
  communautaire dédiée à la pétanque (Symfony 7.4 + React 19, Mercure, déployée en production)

---

## Contact

**Christophe Thevenet** — développeur full-stack freelance
Symfony · React / TypeScript · PostgreSQL · Docker

---

<sub>Code publié à titre de consultation dans le cadre d'une démarche professionnelle.
Extrait d'un projet privé, tous droits réservés. Aucune licence d'utilisation, de
reproduction ou de réutilisation n'est accordée.</sub>
