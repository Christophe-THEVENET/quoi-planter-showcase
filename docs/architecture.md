# Architecture — les décisions et leurs raisons

> Ce document ne décrit pas l'application ligne à ligne. Il liste les **décisions
> structurantes**, ce qu'elles ont coûté et ce qu'elles ont rendu. Une décision d'architecture
> qui n'explique pas ce qu'elle refuse n'est pas une décision, c'est une préférence.

---

## 1. API-first, shell unifié, une seule origine

**Décision.** Un backend Symfony sert à la fois une API JSON (`/api/…`) et un front web Twig
sur la **même origine**. Le mobile React Native de la v2 consommera la même API.

**Ce que ça refuse.** Une API dédiée au mobile et une autre au web. Deux surfaces, deux
formats d'erreur, deux jeux de règles d'accès qui divergent au premier correctif appliqué d'un
seul côté.

**Conséquence concrète.** Le gating premium est **côté serveur** — quotas, `402` sur une
culture hors forfait, `#[IsGranted('PREMIUM')]`. Le front le reflète, il ne le décide pas.
Griser un bouton sans refuser la requête serait cosmétique : il suffirait de la rejouer.

---

## 2. Twig + Symfony UX plutôt qu'un SPA

**Décision.** Tout le front web passe par Twig + Symfony UX (Turbo, Stimulus, Live
Components), sur la même origine que l'API.

**Pourquoi ici.** Le produit vit du référencement : une centaine de fiches de culture qui
doivent être lues par un moteur, et un parcours public sans friction. Le rendu serveur y est
un avantage direct.

**Ce que ça refuse.** Un SPA séparé coexistant avec des pages publiques Twig. Les deux ne
peuvent pas partager le même en-tête sans dérive visuelle ni fuite de cascade CSS : chaque
évolution de charte est faite deux fois, et la seconde est toujours en retard.

**Ce que ça coûte.** Les interactions riches s'écrivent en Stimulus, pas en React — plus
verbeux sur les écrans très dynamiques. C'est le prix payé, en connaissance de cause.

**Comment on l'a su.** Pas sur le papier : le projet a d'abord tourné avec un SPA Vite +
React, et c'est à l'usage que la double cascade s'est révélée intenable. Le retrait a demandé
une migration en quatre étapes. Retirer du code qui fonctionne parce qu'il coûtera plus cher
plus tard est un arbitrage que je revendique.

**Règle qui en découle.** *Tout JS qui touche un template passe par un contrôleur Stimulus.*
Pas de `<script>` ad hoc. Une seule exception, documentée à l'endroit où elle est écrite : la
mesure de la largeur de la barre de défilement, qui doit tomber avant la première peinture —
un contrôleur Stimulus démarre après, par construction, et la page se recalait de 5 px sous
les yeux de l'utilisateur.

---

## 3. Déterministe d'abord — la frontière avec l'IA

**L'invariant.** Le moteur de recommandation et la modulation météo sont du calcul pur :
seuils et règles. L'IA ne fait **que la présentation d'un texte** portant sur des plantes déjà
filtrées valides. **Jamais de donnée horticole factuelle.**

**Pourquoi.** Deux raisons, dans cet ordre :

1. **L'exactitude.** Une recommandation de semis engage la saison de quelqu'un. Un modèle de
   langage qui invente une profondeur de semis ou une date de récolte est indétectable pour
   l'utilisateur, et faux.
2. **Le coût.** Un appel par plante et par jour, sur un catalogue de plus de cent espèces,
   n'est pas soutenable. Le déterministe est gratuit et instantané.

**Le garde-fou.** Le prompt reçoit le **verdict calculé**, et un contrôle déterministe rejette
toute reformulation positive posée sur un état défavorable. Une culture jugée « à reporter »
ne peut pas ressortir avec « c'est le moment ». En cas de rejet, on retombe sur le texte
déterministe — jamais sur rien.

**Ce que ça écarte, explicitement.** Le diagnostic de maladie par photo. Gemini est
multimodal, la tentation est réelle, et c'est exactement produire un fait horticole par IA
sans filet. Si le sujet revient, il faudra d'abord un référentiel de diagnostic déterministe.

---

## 4. Le cache, là où il est juste

| Donnée | Traitement | Raison |
|---|---|---|
| Recommandations | **Cachées par zone climatique** (~50 combinaisons) | Le calcul est identique pour toutes les communes d'une même zone |
| Météo | **Jamais cachée**, calculée en direct au point commune | Une alerte de gel servie avec dix minutes de retard n'est plus une alerte |
| Textes IA | Cachés par **signature de situation** | La même situation produit le même texte : le régénérer serait payer deux fois |

---

## 5. DTO en entrée et en sortie, jamais d'entité

Toutes les écritures passent par un DTO validé (anti *mass-assignment*), toutes les lectures
par un DTO de réponse. Une entité Doctrine n'est jamais sérialisée telle quelle.

Un détail qui compte, visible dans `GardenEntryResponse` : **ce DTO ne décide rien**. Il a
porté un temps cinq méthodes statiques publiques qui étaient la règle du cycle de culture, et
que trois autres classes appelaient dessus pour obtenir des réponses de domaine. Les copies
ont divergé. Les règles sont remontées dans un service (`CultureProgress`) ; le DTO est
redevenu un objet de transport.

---

## 6. Le rendu des fragments — ce que le serveur écrit, le serveur le réécrit

Les mutations partent en `fetch` sur l'API JSON. Ce qu'elles renvoient au front, en revanche,
c'est du **HTML re-rendu par les mêmes gabarits Twig**, servi par un contrôleur de fragments
dédié.

**Pourquoi pas du JSON reconstruit côté client.** Parce que ça avait été fait, et que ça
donnait 900 lignes de balisage fabriqué par concaténation de chaînes dans un contrôleur
Stimulus — la seule page du site dont le HTML ne passait ni par Twig ni par son échappement
automatique. Une carte de culture ne s'écrit plus qu'à un seul endroit.

⚠️ Les routes de fragments appartiennent au **web**, pas à l'API : `/api/…` rend du JSON et le
rendra toujours, c'est un contrat, et le mobile tape la même. Chaque fragment est scopé au
propriétaire — un fragment de HTML divulguerait le potager d'autrui aussi sûrement qu'un JSON.

---

## 7. Le design system, tenu par l'outillage

**Le constat de départ.** Les règles étaient écrites, en prose, dans les commentaires des
rôles. Rien ne les appliquait. Relevé : 146 couleurs en dur, une trentaine de rayons hors
échelle, 9 seuils responsive écrits à la main, 63 déclarations d'encre peintes en vert pâle
par un renommage de jetons appliqué deux fois en cascade.

**La décision.** Tout ce qui peut être vérifié mécaniquement l'est, et c'est bloquant en CI.
Le reste est dans des **rôles centralisés** — titres, boutons, kicker, prose, largeurs — qu'une
feuille de page n'a pas le droit de redéclarer.

**Le principe qui s'en dégage, et qui vaut au-delà du CSS :**

> Une règle qu'on documente quatre fois est une règle qu'il faut faire respecter par la
> machine, pas décrire une cinquième.

Les vérifications sont dans `quality/` et `stylelint.config.js`. Elles ont chacune attrapé, en
production de code, un défaut qu'aucune relecture humaine n'avait vu.

**La suite.** Contrôler les valeurs ne suffisait pas : une page pouvait encore retoucher
l'intérieur d'un composant. Le nommage BEM a rendu l'appartenance d'une classe vérifiable :
[`architecture-styles.md`](architecture-styles.md).

---

## 8. Le contrat d'API, épinglé par un test

`GardenRouteContractTest` (inclus dans ce dépôt) porte la liste **exhaustive** des routes du
domaine potager : nom, chemin, méthodes. Un ajout la fait échouer autant qu'un retrait.

C'est volontaire. Ajouter une route à une API que va consommer un client mobile est une
décision, elle se prend en connaissance de cause et se relit dans un diff. Un second test
vérifie que toute route servie figure dans le document de contrat d'API — celui que lira le
développeur mobile.

Ces deux tests ont fait échouer la suite le jour où une route a été ajoutée sans mettre le
contrat à jour. C'est exactement leur travail.

---

## 9. Ce qui n'est pas dans ce dépôt, et pourquoi

- **La matrice de règles météo (R1–R13)** et les seuils du moteur : c'est le savoir-faire
  métier du produit.
- **Le catalogue** — espèces, variétés, cycles, fenêtres de culture, compagnonnage : c'est la
  donnée, et la donnée *est* le produit.
- **Les fiches rédigées et les photos** : elles ne sont même pas dans le dépôt privé. Elles
  vivent en base et sur le volume d'uploads, et se publient par transfert — un déploiement ne
  les emporte pas.
- **La configuration de sécurité**, le chemin du back-office, les runbooks d'infrastructure.

Un extrait de vitrine doit montrer *comment* c'est construit, pas permettre de le reconstruire.
