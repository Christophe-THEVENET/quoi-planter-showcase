# Quoi planter ? — Showcase technique
### SaaS de jardinage : quoi semer aujourd'hui, chez vous, selon le climat, la météo et la lune

> **Extrait technique d'un projet privé.** Ce dépôt n'est pas l'application : c'est une
> sélection de code réel — un flux métier complet, les garde-fous de qualité et la chaîne
> d'intégration — destinée à montrer comment le projet est construit.

<br>

🌐 **[quoiplanter.fr](https://quoiplanter.fr)** — déployé en production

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

**Suite de tests** : 1 316 tests, 4 506 assertions, vertes.

---

## L'architecture, et pourquoi

### API-first, une seule origine

Backend Symfony servant une **API JSON** et un **front web Twig same-origin** (Symfony UX :
Turbo + Stimulus + Live Components). Une application mobile React Native est prévue en v2
**sur la même API** — c'est elle qui a dicté le découpage.

### Twig + Symfony UX plutôt qu'un SPA — et pourquoi ici

Le produit vit du **référencement** : cent fiches de culture qui doivent être lues par un
moteur de recherche, et un parcours public sans friction. Le rendu serveur y est un avantage
direct, pas un compromis.

Le point qui a tranché : un SPA séparé et des pages publiques Twig ne peuvent pas partager
le même en-tête sans dérive visuelle ni fuite de cascade CSS. Deux fronts, deux vérités, et
chaque évolution de charte faite deux fois — la seconde toujours en retard.

Turbo rend la navigation sans rechargement, Stimulus les interactions, Live Components les
écrans réactifs. On garde le confort d'un SPA sans en payer la double maintenance.

> Ce n'est pas une position de principe contre React : mon autre vitrine,
> **[boulio-showcase](https://github.com/Christophe-THEVENET/boulio-showcase)**, est un
> React 19 + TypeScript assumé. Le bon outil dépend du produit — là-bas un fil temps réel,
> ici un catalogue à référencer.

### 🔴 Ce que ça a coûté : le SPA a été bâti, puis retiré

La décision ci-dessus n'a pas été prise sur le papier. Le projet a d'abord tourné avec un SPA
Vite + React, et c'est **à l'usage** que la double cascade s'est révélée intenable. Le retrait
a demandé une migration en quatre étapes.

Je l'écris parce que c'est le genre d'arbitrage que je revendique : **retirer du code qui
fonctionne parce qu'il coûtera plus cher plus tard**. Beaucoup de gens ajoutent ; peu
retranchent.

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

### Un contrat d'API que le code ne peut pas casser en silence

Le domaine potager est servi par cinq contrôleurs découpés par responsabilité — les cultures,
l'état du jour, le journal des gestes, le chat, les photos. Le découpage est **interne** : les
routes, elles, sont un contrat, et le mobile de la v2 vise exactement les mêmes.

C'est le rôle de `GardenRouteContractTest` (inclus ici) : il porte la liste **exhaustive** —
nom, chemin, méthodes — et **un ajout la fait échouer autant qu'un retrait**. Ajouter une
route à une API que va consommer un client natif est une décision : elle se prend en
connaissance de cause et se relit dans un diff. Un second test vérifie que toute route servie
figure au document de contrat que lira le développeur mobile.

Les deux ont déjà fait échouer la suite le jour où une route avait été ajoutée sans mettre le
contrat à jour. C'est exactement leur travail.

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

### Le back — ce qui doit être vert

**PHPUnit — 1 316 tests, 4 506 assertions, 149 fichiers.** La répartition dit où va l'effort :
**58 fichiers sur les services** (la logique métier) et **47 sur les contrôleurs** (le
comportement réel des endpoints et des pages), le reste sur les entités, commandes,
repositories, listeners et extensions Twig.

| Outil | Rôle |
|---|---|
| `ApiTestCase` (API Platform) | Tests d'API sur les endpoints réels |
| `WebTestCase` | Pages Twig : garde d'accès, rendu, drapeaux exposés aux contrôleurs Stimulus |
| **DAMA DoctrineTestBundle** | Chaque test dans une transaction annulée : base propre, sans rejouer le schéma |
| **Foundry** | Fabriques d'entités lisibles, sans fixtures figées |

**Tous les services externes sont bouchonnés** — Gemini, Open-Meteo, Vigilance Météo-France,
VigiEau, Stripe. **Aucun appel réseau en CI** : une suite qui dépend d'un tiers n'est pas une
suite, c'est un pari.

Deux règles de travail, pas négociables :

> Un lot n'est « fait » que si sa suite est **verte**. Les tests s'écrivent **dans** le lot,
> jamais après.

> Couverture prioritaire et **exhaustive** sur le moteur déterministe et la matrice de règles
> météo, en tests table-driven. C'est là que se joue la justesse du produit.

**PHPStan niveau 6**, bloquant, avec les extensions Doctrine, Symfony et PHPUnit. Une
**baseline de 149 entrées** gèle l'existant — pour l'essentiel des types de colonnes Doctrine
et des valeurs d'itérables non typées. C'est un **inventaire**, pas une permission : elle se
réécrit explicitement, et son diff doit se relire, pas se subir.

**`composer audit`** à chaque exécution : les avis de sécurité des dépendances installées font
échouer la CI, pas une note de bas de page dans un rapport que personne n'ouvre.

### Le front — trois vérifications écrites pour ce projet

**Le design system — [`quality/stylelint.config.js`](quality/stylelint.config.js)**

Couleurs hors jetons, rayons hors des cinq crans, seuils responsive écrits à la main,
espacements impairs, demi-pixels, polices redéclarées dans une feuille de page. Au relevé qui
a motivé ces règles : **146 couleurs en dur, une trentaine de rayons hors échelle, 9 seuils
responsive**. La règle « une couleur vient d'un jeton » existait depuis le début — rien ne
l'appliquait.

Le fichier porte aussi un **inventaire de dette** explicite : les feuilles qui violaient déjà
la règle au moment où elle a été posée sont listées, avec leur motif. La liste a vocation à
se vider, et rien ne peut s'y ajouter par mégarde — un fichier neuf n'y est pas, donc la
règle mord.

**Les jetons référencés — [`quality/scripts/check-design-tokens.mjs`](quality/scripts/check-design-tokens.mjs)**

Un `var(--qp-inexistant, #fff)` est du CSS parfaitement valide : le navigateur affiche le
repli sans rien dire, et ni Sass ni stylelint ne le signalent. Le script relève **cinq jetons
référencés à trente endroits qui n'étaient déclarés nulle part**, dont certains dans des
templates Twig que stylelint ne lit pas. Il vérifie aussi qu'aucun repli n'est *mort* — un
repli qui ne sert jamais dérive sans que personne ne le voie.

**Le plafond de lignes — [`quality/scripts/check-file-size.mjs`](quality/scripts/check-file-size.mjs)**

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

**Conçu, arbitré et recetté en solo. Développement assisté par IA** (Claude / Claude Code
d'Anthropic).

**Deux mois de développement**, seul, avec un **abonnement Claude Pro** — le premier palier.
Pas d'équipe, pas d'outillage coûteux, pas de sous-traitance.

Mon rôle est celui de la conception et des arbitrages :

- **Le produit** — le périmètre, le modèle économique, la frontière du gratuit et du premium.
- **L'architecture** — API-first pour préparer le mobile, Twig plutôt qu'un SPA, le découpage
  du domaine potager, et la décision qui tient tout le reste : **l'IA ne produit jamais un
  fait horticole**.
- **Le moteur** — j'ai établi et validé la recette de la recommandation et de la matrice de
  règles météo. C'est le cœur du produit, et c'est du métier avant d'être du code : savoir
  qu'éclaircir un semis ne décale pas la récolte alors que le repiquer si, ça ne se déduit
  d'aucune documentation technique.
- **Le design** — la charte, l'échelle typographique, les rôles, et les règles que
  l'outillage de `quality/` fait maintenant respecter à ma place.
- **La recette fonctionnelle**, écran par écran, à chaque livraison.

Cette dernière ligne est celle qui se voit le moins et qui compte le plus. Une part
importante des corrections de ce projet part d'un défaut que j'ai constaté à l'écran, isolé
et caractérisé avant qu'il soit corrigé. Le code répare ; encore faut-il voir, et savoir dire
pourquoi c'est faux.

C'est ce mode de travail qui permet de sortir seul, en deux mois, une application de cette
taille avec une suite de tests verte, une architecture documentée et des garde-fous qui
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
