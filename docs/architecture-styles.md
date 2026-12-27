# L'architecture des styles

> Le contrat que suit chaque feuille du site, et le contrôle qui le fait tenir :
> [`quality/scripts/check-style-debt.mjs`](../quality/scripts/check-style-debt.mjs). Exemple complet :
> [`components/_due.scss`](../backend/assets/styles/components/_due.scss).

## Le problème

Une feuille de page retouchait un composant, et deux bandeaux censés être identiques ne l'étaient plus. Le relevé
a montré que ce n'était pas un accident : 243 sélecteurs visaient l'intérieur d'un autre bloc, 101 classes étaient
stylées depuis plusieurs feuilles, environ 390 durées étaient écrites en dur. Rien ne disait à qui appartenait une
classe, donc rien ne pouvait le vérifier.

## La décision

### 1. BEM : l'appartenance se lit dans le nom

| Forme | Rôle | Exemple |
|---|---|---|
| `qp-<bloc>` | Un bloc : composant, mise en page ou page | `qp-due` |
| `qp-<bloc>__<élément>` | Une partie du bloc, qui n'existe pas hors de lui | `qp-due__dismiss` |
| `qp-<bloc>--<variante>` | Une variante du bloc | `qp-btn--primary` |
| `is-<état>` | Un état posé par le script, accolé à une classe du bloc | `.qp-due__row.is-leaving` |

**Un bloc, une feuille, du même nom.** Les sélecteurs restent plats, écrits par imbrication du nom (`&__element`).

### 2. Un bloc n'en touche pas un autre

Une feuille ne nomme que les classes de son bloc. Pour agir sur un autre, il n'y a que trois voies : une
**variante** posée dans le gabarit, une **propriété personnalisée** documentée que le parent pose et que le bloc lit,
ou le **mélange BEM** (une classe du parent sur le même nœud, pour le placement seul).

### 3. Une classe ne sert qu'au style

Le JavaScript et les tests visent `data-*`, un rôle ou un texte. Renommer une classe ne casse ni un comportement ni un
test.

### 4. Rien en dur

| Valeur | Vient de |
|---|---|
| Couleur, rayon, ombre, police | Les jetons de [`base/_tokens.scss`](../backend/assets/styles/base/_tokens.scss) |
| Espacement | `sp(n)`, en crans de 4 px ; un cran hors de l'échelle arrête la compilation |
| Durée | `dur(n)`, en crans de 50 ms, et une courbe nommée (`$ease-out`) |
| Seuil d'écran | `up(tablet)` : le téléphone est le cas nominal, on agrandit |

### 5. Aucune répétition

Un groupe de déclarations vu deux fois devient un mixin ou une variante, une valeur vue deux fois un jeton, un balisage
vu deux fois un composant Twig.

## Le contrôle

Le script compte les écarts par fichier. Ceux qui existaient à sa mise en place formaient un inventaire qui ne pouvait
que baisser ; pour le site, il est aujourd'hui vide. Un écart nouveau arrête la CI.

```
npm run lint:style
```
