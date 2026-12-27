#!/usr/bin/env node
// ─────────────────────────────────────────────────────────────────────────────
// L'ARCHITECTURE DES STYLES, VÉRIFIÉE (docs/architecture-styles.md).
//
// Pourquoi ce script existe : le 2026-12-21, le bandeau de la connexion et celui du
// parcours n'avaient pas la même forme (une surcharge de page sur un composant).
// Le premier contrôle ne mesurait que cette forme-là ; le relevé du même jour en a
// trouvé partout ailleurs (243 sélecteurs qui visent l'intérieur d'un autre bloc,
// ~390 durées en dur…). Le contrat est dans `docs/architecture-styles.md` ;
// une règle que rien ne vérifie est une intention.
//
// Ce qui est compté, par fichier :
//   site (`style-debt/site.mjs`)  : naming, foreign, literal, duplicate, spacing, matter ;
//   script et tests (`hooks.mjs`) : hook, une classe de style lue par le JS ou un test.
//
// LE CLIQUET (`style-debt-baseline.json`) : la dette constatée est un INVENTAIRE,
// pas une permission. Un fichier ne peut que baisser ; un fichier neuf, ou une
// catégorie neuve dans un fichier, doit être à zéro. Après un nettoyage,
// `--update` réinscrit les comptes : le geste se relit dans le diff. Un compte
// assumé porte un `why` dans l'inventaire, gardé par `--update`.
// ─────────────────────────────────────────────────────────────────────────────

import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { siteDebt } from './style-debt/site.mjs';
import { hookDebt } from './style-debt/hooks.mjs';

const ROOT = new URL('../..', import.meta.url).pathname;
const BASELINE = join(ROOT, 'quality/scripts/style-debt-baseline.json');

const current = { ...siteDebt(ROOT), ...hookDebt(ROOT) };

const raw = JSON.parse(readFileSync(BASELINE, 'utf8'));
const reasons = Object.fromEntries(Object.entries(raw).filter(([, v]) => v.why).map(([f, v]) => [f, v.why]));

if (process.argv.includes('--update')) {
    const next = Object.fromEntries(Object.keys(current).sort().map((f) => [f, reasons[f] ? { ...current[f], why: reasons[f] } : current[f]]));
    writeFileSync(BASELINE, `${JSON.stringify(next, null, 4)}\n`);
    const total = Object.values(current).reduce((n, c) => n + Object.values(c).reduce((a, b) => a + b, 0), 0);
    console.log(`✔ inventaire réécrit : ${Object.keys(next).length} fichier(s), ${total} écart(s).`);
    process.exit(0);
}

const grown = [];
for (const [file, counts] of Object.entries(current)) {
    for (const [kind, n] of Object.entries(counts)) {
        const recorded = raw[file]?.[kind] ?? 0;
        if (n > recorded) grown.push(`  ${file} · ${kind} : ${n} (inventaire : ${recorded})`);
    }
}

const sum = (debt) => Object.values(debt).reduce((n, c) => n + Object.entries(c).filter(([k]) => k !== 'why').reduce((a, [, b]) => a + b, 0), 0);

if (grown.length) {
    console.error('✘ style : écart AJOUTÉ au contrat d\'architecture (docs/architecture-styles.md) :');
    console.error(grown.join('\n'));
    console.error('→ classe BEM dans la feuille de son bloc ; un autre bloc par sa variante ou sa propriété personnalisée ;');
    console.error('  un jeton (`sp(n)`, `dur(n)`, `$ease-*`, `z()`) ; un mixin plutôt qu\'une répétition ; `data-*` pour le JS et les tests.');
    process.exit(1);
}

const before = sum(raw);
const now = sum(current);
console.log(`✔ style : ${now} écart(s) inventorié(s), aucun ajout${now < before ? ` (${before - now} de moins : lancer --update)` : ''}.`);
