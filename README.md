# Quoi planter ? — Showcase technique
### SaaS de jardinage : quoi semer aujourd'hui, chez vous, selon le climat, la météo et la lune

> **Extrait technique d'un projet privé.** Ce dépôt n'est pas l'application : c'est une
> sélection de code réel — un flux métier complet, les garde-fous de qualité et la chaîne
> d'intégration.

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

Un jardinier qui ouvre un calendrier de semis générique tombe sur la même colonne
« mars-avril » qu'il habite à Dunkerque ou à Perpignan. C'est faux dans les deux cas.

« Quoi planter ? » répond à une seule question, mais correctement : **que semer ou planter
aujourd'hui, à cette commune précise**, en croisant la zone climatique, la météo réelle des
prochains jours, le calendrier lunaire et les alertes officielles (Vigilance Météo-France,
restrictions d'eau VigiEau). S'y ajoutent un suivi de potager personnel et une formule
premium.

**111 espèces, 124 variétés**, fiches rédigées à la main · **1 316 tests, 4 506 assertions**

---

## Trois décisions d'architecture

> Le détail, et ce que chacune refuse : **[`docs/architecture.md`](docs/architecture.md)**

### API-first, une seule origine

Un backend Symfony sert à la fois l'**API JSON** et le **front web Twig**, sur la même
origine. Le mobile React Native de la v2 consommera la même API — c'est elle qui a dicté le
découpage. Conséquence : le gating premium est **côté serveur**. Le front le reflète, il ne le
décide pas.

### Twig + Symfony UX plutôt qu'un SPA

Le produit vit du **référencement** : une centaine de fiches qui doivent être lues par un
moteur. Le rendu serveur y est un avantage direct. Turbo rend la navigation sans
rechargement, Stimulus les interactions, Live Components les écrans réactifs — le confort d'un
SPA sans en payer la double maintenance. Ce que ça coûte, en connaissance de cause : les
interactions riches sont plus verbeuses en Stimulus qu'en React.

> Ce n'est pas une position de principe contre React : mon autre vitrine,
> **[boulio-showcase](https://github.com/Christophe-THEVENET/boulio-showcase)**, est un
> React 19 + TypeScript assumé. Le bon outil dépend du produit.

### 🔴 Déterministe d'abord — l'IA ne fait que la mise en forme

C'est **l'invariant central du produit** :

> Le moteur de recommandation et la modulation météo sont du **calcul pur** (seuils et
> règles). L'IA (Gemini Flash) ne fait **que la présentation d'un texte** portant sur des
> plantes déjà filtrées valides. **Jamais de donnée horticole factuelle.**

Un garde-fou déterministe rejette toute reformulation qui contredirait le verdict calculé :
une culture jugée « à reporter » ne peut pas ressortir avec « c'est le moment ».

Conséquence assumée : le diagnostic de maladie par photo, techniquement à portée, a été
**écarté**. Produire un fait horticole par IA sur une décision qui engage la récolte de
quelqu'un, sans filet déterministe, sort du contrat.

---

## Les garde-fous

> Le détail des vérifications : **[`docs/qualite.md`](docs/qualite.md)** ·
> le workflow réel : **[`quality/ci.yml`](quality/ci.yml)**

**Des règles écrites en prose dans les commentaires ne tiennent pas. Ce qui tient, c'est ce
qui casse la CI.**

```
branche de travail  →  push  →  GitHub Actions  →  PR vers dev  →  PR vers main
                                (2 jobs bloquants)                 (28 PR à ce jour)
```

Aucun commit direct sur `main` : chaque livraison passe par une pull request depuis `dev`, et
la CI doit être verte.

| Job | Ce qu'il vérifie |
|---|---|
| **Back** | **PHPUnit** — 1 316 tests · ApiTestCase, WebTestCase, DAMA, Foundry · tous services externes bouchonnés, aucun appel réseau · **PHPStan niveau 6** · **`composer audit`** |
| **Styles** (~20 s) | **stylelint** — couleurs hors jetons, rayons hors échelle, seuils responsive à la main, espacements impairs · **deux scripts maison** : les `var(--qp-…)` qui ne pointent nulle part *y compris dans les templates Twig*, et le plafond de lignes par fichier |

Deux tests épinglent le **contrat d'API** : la liste exhaustive des routes du domaine potager
— **un ajout la fait échouer autant qu'un retrait** — et la présence de chaque route servie
dans le document que lira le développeur mobile.

---

## Ce que contient ce dépôt

Un **flux métier complet** — le suivi d'une culture dans « Mon potager » — de la route au test.

```
backend/
  Controller/GardenEntryController.php      Les cultures : lister, ajouter, corriger, retirer
  Controller/GardenFragmentController.php   Les fragments Twig re-rendus après une écriture
  Dto/Garden/                               DTO d'entrée et de sortie (jamais d'entité exposée)
  Entity/GardenEntry.php                    Le modèle du suivi de culture
  Service/Garden/                           Journal, forfait, écritures, règles de cycle
  assets/controllers/harvest_controller.js  Le contrôleur Stimulus du rappel de récolte
  templates/garden/_harvest.html.twig       Le gabarit Twig correspondant
tests/                                      Tests fonctionnels + le contrat de routes épinglé
quality/                                    CI, stylelint, les deux scripts de vérification
devops/                                     L'environnement de développement (extrait)
docs/                                       Architecture et garde-fous, en détail
```

**Deux choses à regarder.** Les **commentaires** expliquent *pourquoi*, pas *quoi*, et
racontent souvent un défaut réel et sa cause. Les **tests** décrivent une règle métier, pas un
appel de méthode : `testMovingTheHarvestDateBringsTheReminderBack`.

---

## Stack

| | |
|---|---|
| **Backend** | PHP 8.3 · Symfony 7.4 LTS · Doctrine / PostgreSQL 16 (88 migrations) · Redis 7 · API Platform (CRUD) · LexikJWT + refresh token · Messenger + Scheduler |
| **Front web** | Twig · Turbo · Stimulus · Live Components · AssetMapper · Sass (132 partiels → une feuille) · CSP stricte à nonce |
| **IA** | Gemini Flash — présentation de texte uniquement (cf. l'invariant plus haut) |
| **Services** | Open-Meteo auto-hébergé · Vigilance Météo-France · VigiEau · geo.api.gouv.fr · Stripe · Resend · Sentry |
| **Infra** | Docker · Coolify · VPS Hetzner |

> **Node ne construit rien ici.** AssetMapper passe par PHP, Sass par le binaire Dart. Node ne
> sert qu'à l'outillage de vérification ; les images Docker n'en contiennent pas.

---

## Méthode de travail

**Conçu, arbitré et recetté en solo. Développement assisté par IA** (Claude / Claude Code
d'Anthropic). **Deux mois**, avec un **abonnement Claude Pro** — le premier palier. Pas
d'équipe, pas de sous-traitance.

Mon rôle est celui de la conception et des arbitrages : le **produit** (périmètre, modèle
économique, frontière gratuit / premium) · l'**architecture** (API-first, Twig plutôt qu'un
SPA, le découpage du domaine, et la décision qui tient tout le reste — l'IA ne produit jamais
un fait horticole) · le **moteur**, dont j'ai établi et validé la recette · le **design
system** · et la **recette fonctionnelle**, écran par écran, à chaque livraison.

Le moteur est du métier avant d'être du code : savoir qu'éclaircir un semis ne décale pas la
récolte alors que le repiquer si, ça ne se déduit d'aucune documentation technique.

---

## Autres projets

**[boulio-showcase](https://github.com/Christophe-THEVENET/boulio-showcase)** — plateforme
communautaire dédiée à la pétanque (Symfony 7.4 + React 19, Mercure, déployée en production).

## Contact

**Christophe Thevenet** — développeur full-stack freelance
Symfony · React / TypeScript · PostgreSQL · Docker
GitHub : [Christophe-THEVENET](https://github.com/Christophe-THEVENET)

---

<sub>Code publié à titre de consultation dans le cadre d'une démarche professionnelle. Extrait
d'un projet privé, tous droits réservés. Aucune licence d'utilisation, de reproduction ou de
réutilisation n'est accordée.</sub>
