# Les garde-fous, en détail

> Le principe qui les gouverne tous : **des règles écrites en prose dans les commentaires ne
> tiennent pas.** Ce qui tient, c'est ce qui casse la CI.

---

## La chaîne, à chaque livraison

```
dev  →  push  →  GitHub Actions  →  main  →  GitHub Actions  →  make deploie
```

La mise en ligne part d'une commande, jamais d'un push : `make deploie` attend que la CI de `main`
soit verte, sauvegarde la base, déploie, puis contrôle le site.

Le job **Styles** (~20 s) tourne à côté du job **Back** (~2 min) : il tombe le premier quand
c'est une dérive de style, sans attendre PHPUnit.

---

## Le back

### PHPUnit — 3 348 tests, 287 fichiers (26 décembre 2026)

L'effort va d'abord aux **services** (la logique métier) et aux **contrôleurs** (le comportement
réel des endpoints et des pages), le reste aux entités, commandes, repositories, listeners et
extensions Twig.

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

### PHPStan niveau 6

Bloquant, avec les extensions Doctrine, Symfony et PHPUnit. Une **baseline de 138 entrées**
gèle l'existant — pour l'essentiel des types de colonnes Doctrine et des valeurs d'itérables
non typées. C'est un **inventaire**, pas une permission : elle se réécrit explicitement, et son
diff doit se relire, pas se subir.

### PSR-12, et une base qui correspond au code

PHP-CS-Fixer vérifie le style. La base de test se construit par les migrations, comme sur un
serveur neuf, puis `doctrine:schema:validate` la compare au code.

### `composer audit`

À chaque exécution. Les avis de sécurité des dépendances installées font échouer la CI, pas une
note de bas de page dans un rapport que personne n'ouvre.

---

## Le front — quatre vérifications

### 1. Le design system — [`../stylelint.config.js`](../stylelint.config.js)

Couleurs hors jetons, rayons hors des cinq crans, seuils responsive écrits à la main,
espacements impairs, demi-pixels, polices redéclarées dans une feuille de page.

Au relevé qui a motivé ces règles : **146 couleurs en dur, une trentaine de rayons hors
échelle, 9 seuils responsive**. La règle « une couleur vient d'un jeton » existait depuis le
début — rien ne l'appliquait.

Le fichier porte aussi un **inventaire de dette** explicite : les feuilles qui violaient déjà
la règle au moment où elle a été posée sont listées, avec leur motif. La liste a vocation à se
vider, et rien ne peut s'y ajouter par mégarde — un fichier neuf n'y est pas, donc la règle
mord.

### 2. Les jetons référencés — [`../quality/scripts/check-design-tokens.mjs`](../quality/scripts/check-design-tokens.mjs)

Un `var(--qp-inexistant, #fff)` est du CSS parfaitement valide : le navigateur affiche le repli
sans rien dire, et ni Sass ni stylelint ne le signalent.

Le script a relevé **cinq jetons référencés à trente endroits qui n'étaient déclarés nulle
part**, dont certains dans des templates Twig que stylelint ne lit pas. Il vérifie aussi
qu'aucun repli n'est *mort* — un repli qui ne sert jamais dérive sans que personne ne le voie.

### 3. Le plafond de lignes — [`../quality/scripts/check-file-size.mjs`](../quality/scripts/check-file-size.mjs)

La règle « ~150 lignes par partiel, jamais de feuille fourre-tout » était appliquée
sérieusement… quand on y pensait. Au relevé : **32 partiels sur 87 avaient repassé les 150
lignes, douze les 300.**

Le script distingue deux cas — un fichier neuf trop gros, et un fichier déjà connu **qui
grandit encore** — et échoue dans les deux. Un grossissement assumé se réinscrit explicitement :
le geste est délibéré et se relit dans le diff.

### 4. L'architecture BEM — [`../quality/scripts/check-style-debt.mjs`](../quality/scripts/check-style-debt.mjs)

Une feuille ne nomme que les classes de son bloc, aucune durée ni aucun `z-index` ne s'écrit en
dur, aucun groupe de déclarations ne se répète, et ni le JavaScript ni les tests ne lisent une
classe de style. Le contrat complet : [`architecture-styles.md`](architecture-styles.md).

### Et les tests JavaScript

Les pages Twig se testent côté serveur. Vitest ne couvre que les contrôleurs Stimulus qui portent
de la logique : `harvest_controller.test.js` vérifie qu'un rappel écarté peut revenir, que rien ne
part au serveur avant, et que fermer la page n'oublie rien.

---

## Le contrat d'API, épinglé par un test

`GardenRouteContractTest` (inclus dans ce dépôt) porte la liste **exhaustive** des routes du
domaine potager : nom, chemin, méthodes. **Un ajout la fait échouer autant qu'un retrait.**

C'est volontaire. Ajouter une route à une API que va consommer un client mobile est une
décision : elle se prend en connaissance de cause et se relit dans un diff. Un second test
vérifie que toute route servie figure au document de contrat que lira le développeur mobile.

Les deux ont déjà fait échouer la suite le jour où une route avait été ajoutée sans mettre le
contrat à jour. C'est exactement leur travail.
