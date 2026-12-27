#!/usr/bin/env node
// ─────────────────────────────────────────────────────────────────────────────
// Vérifie qu'aucun fichier ne dépasse le plafond de lignes de son type.
//
// Pourquoi ce script existe : la règle « ~150 lignes max, jamais de feuille de
// styles fourre-tout » est écrite depuis le début. Le dépôt l'a appliquée quatre
// fois, sérieusement — `pages/_garden.scss` est passé de 1 193 lignes à sept
// feuilles, `_context-banner.scss` de 337 à quatre, et `app.scss` documente
// l'ordre de cascade de chaque morceau. La méthode marche.
//
// Elle marche quand on y pense. Au relevé du 2026-08-28, 32 partiels sur 87
// avaient repassé les 150 lignes et douze les 300. Côté PHP et JS, la règle
// n'avait même jamais été chiffrée : `garden_controller.js` est à 1 338 lignes
// après avoir été ramené de 2 317, et personne ne peut dire quand il a franchi
// quel seuil.
//
// COMMENT LIRE UN ÉCHEC. Deux cas, deux gestes :
//
//   « dépasse le plafond »  → le fichier est neuf, ou il vient de franchir la
//                             limite. Le scinder, comme les quatre précédents.
//
//   « a grossi »            → le fichier est déjà connu, il grandit encore.
//                             C'est le moment de le découper plutôt que d'y
//                             ajouter une ligne de plus. Si le grossissement est
//                             assumé, `--update` réinscrit le nouveau compte :
//                             le geste est délibéré et se relit dans le diff.
//
// La baseline (`file-size-baseline.json`) est un INVENTAIRE de dette, pas une
// permission. Chaque entrée porte le compte du jour où elle a été constatée ;
// un fichier toléré qui grandit échoue comme les autres, et un fichier qui
// maigrit assez pour repasser sous le plafond doit sortir de la liste.
// ─────────────────────────────────────────────────────────────────────────────

import { readFileSync, writeFileSync, globSync } from 'node:fs';
import { join } from 'node:path';

const ROOT = new URL('../..', import.meta.url).pathname;
const BASELINE = join(ROOT, 'quality/scripts/file-size-baseline.json');

/**
 * Plafond par type de fichier.
 *
 * 150 pour un partiel Sass : c'est la règle du projet, et l'expérience des quatre
 * scissions montre qu'au-delà le fichier porte deux sujets.
 *
 * 400 pour le reste. Ce n'est pas 150 : une classe PHP a des accolades, des
 * signatures et une docblock par méthode, un gabarit Twig a du balisage. 400 est
 * le seuil au-delà duquel, dans CE dépôt, un fichier a toujours fini par être
 * découpé — `GardenController` (1 066), `RecommendationBuilder` (569),
 * `alerts_controller.js` (331 → 80).
 *
 * Les documents de suivi ont le leur : sans contrôle, ils regrossissent. `docs/todo.md` ne porte que ce
 * qui reste à faire (il avait atteint 16 002 lignes) ; ce qui est fini se résume dans `docs/journal/`.
 */
const LIMITS = { scss: 150, php: 400, js: 400, twig: 400, todo: 300, actions: 150, journal: 400, map: 150 };

const SOURCES = {
    scss: ['backend/assets/styles/**/*.scss'],
    php: ['backend/**/*.php', 'tests/**/*.php'],
    js: ['backend/assets/**/*.js'],
    twig: ['backend/templates/**/*.twig'],
    todo: ['docs/todo.md'],
    actions: ['docs/actions_prod.md'],
    journal: ['docs/journal/*.md'],
    map: ['CLAUDE.md'],
};

/** L'historique d'avant la règle, repris mot pour mot : jamais recoupé. */
const FROZEN_JOURNAL = /^docs\/journal\/(2026-\d\d|actions_prod)\.md$/;

/** Les tests JS accompagnent leur sujet ; leur longueur est celle des cas couverts. */
const IGNORED = /\.test\.js$/;

/**
 * Les fichiers dont la longueur EST le travail, et que scinder rendrait pires.
 *
 * `app.scss` est le manifeste de cascade : il grandit à chaque fois qu'on découpe un
 * partiel, c'est-à-dire précisément quand on applique la règle. Le compter comme une
 * dette pénaliserait le bon geste. `base/_tokens.scss` est la liste des jetons : sa
 * taille dit qu'il fait son travail à un seul endroit, ce que le projet lui demande.
 */
const STRUCTURAL = new Set([
    'backend/assets/styles/app.scss',
    // Le manifeste du back-office, compilé à part : même rôle qu'`app.scss`.
    'backend/assets/styles/admin.scss',
    'backend/assets/styles/base/_tokens.scss',
]);

/**
 * Une entrée de baseline est soit un NOMBRE (le compte du jour), soit un objet
 * `{ lines, why }` quand le dépassement est une DÉCISION et non un chantier en attente.
 * La raison vit alors avec le chiffre, et se relit à côté de lui.
 */
const raw = JSON.parse(readFileSync(BASELINE, 'utf8'));
const baseline = Object.fromEntries(
    Object.entries(raw).map(([file, v]) => [file, typeof v === 'number' ? v : v.lines]),
);
const reasons = Object.fromEntries(
    Object.entries(raw).filter(([, v]) => typeof v === 'object' && v.why).map(([file, v]) => [file, v.why]),
);
const update = process.argv.includes('--update');

const sizes = {};

for (const [ext, patterns] of Object.entries(SOURCES)) {
    for (const pattern of patterns) {
        for (const file of globSync(pattern, { cwd: ROOT })) {
            if (IGNORED.test(file) || STRUCTURAL.has(file) || FROZEN_JOURNAL.test(file)) continue;
            // Compté comme `wc -l` : le nombre de sauts de ligne. Sinon un fichier
            // terminé par un saut — c'est-à-dire tous — pèse une ligne de trop.
            const text = readFileSync(join(ROOT, file), 'utf8');
            const lines = text.length === 0 ? 0 : text.split('\n').length - (text.endsWith('\n') ? 1 : 0);
            sizes[file] = { lines, limit: LIMITS[ext] };
        }
    }
}

if (update) {
    const next = {};
    for (const [file, { lines, limit }] of Object.entries(sizes)) {
        if (lines > limit) next[file] = lines;
    }
    const sorted = Object.fromEntries(Object.keys(next).sort().map(
        (k) => [k, reasons[k] ? { lines: next[k], why: reasons[k] } : next[k]],
    ));
    writeFileSync(BASELINE, `${JSON.stringify(sorted, null, 4)}\n`);
    console.log(`✔ baseline réécrite : ${Object.keys(sorted).length} fichier(s) au-dessus du plafond.`);
    process.exit(0);
}

/** En deçà, on ne réclame pas de mise à jour : le fichier vit, il gagne et perd des lignes. */
const SLIMMED_ENOUGH = 20;

const fresh = [];   // dépasse le plafond et n'est pas dans la baseline
const grown = [];   // dans la baseline, mais plus gros qu'inscrit
const shrunk = [];  // dans la baseline, repassé sous le plafond
const slimmed = []; // dans la baseline, nettement plus petit, mais encore au-dessus

for (const [file, { lines, limit }] of Object.entries(sizes)) {
    const recorded = baseline[file];

    if (recorded === undefined) {
        if (lines > limit) fresh.push({ file, lines, limit });
        continue;
    }

    if (lines <= limit) shrunk.push({ file, lines, limit });
    else if (lines > recorded) grown.push({ file, lines, recorded });
    // Un fichier qui maigrit franchement sans repasser sous le plafond garderait
    // sinon son ANCIEN plafond hérité, et pourrait regrossir jusque-là sans un mot.
    // Constaté au lot 4 : `Onboarding.php` est passé de 579 à 472 lignes en silence.
    else if (recorded - lines >= SLIMMED_ENOUGH) slimmed.push({ file, lines, recorded });
}

for (const file of Object.keys(baseline)) {
    if (sizes[file] === undefined) shrunk.push({ file, lines: 0, limit: 0, gone: true });
}

let failed = false;

if (fresh.length > 0) {
    failed = true;
    console.error(`\n✖ ${fresh.length} fichier(s) dépassent le plafond de leur type :\n`);
    for (const { file, lines, limit } of fresh) {
        console.error(`  ${file}  ${lines} lignes (plafond ${limit})`);
    }
    console.error('\n  → scinder le fichier. Pour un partiel Sass, déclarer les morceaux dans');
    console.error('    app.scss à la position de cascade d\'origine (cf. les quatre précédents).');
}

if (grown.length > 0) {
    failed = true;
    console.error(`\n✖ ${grown.length} fichier(s) déjà trop gros ont encore grossi :\n`);
    for (const { file, lines, recorded } of grown) {
        console.error(`  ${file}  ${recorded} → ${lines} lignes (+${lines - recorded})`);
    }
    console.error('\n  → c\'est le moment de le découper plutôt que d\'y ajouter une ligne.');
    console.error('    Si le grossissement est assumé : node scripts/check-file-size.mjs --update');
}

if (shrunk.length > 0) {
    failed = true;
    console.error(`\n✖ ${shrunk.length} dette(s) résorbée(s) que la baseline ignore :\n`);
    for (const { file, lines, limit, gone } of shrunk) {
        console.error(gone
            ? `  ${file}  le fichier n'existe plus`
            : `  ${file}  ${lines} lignes, sous le plafond de ${limit}`);
    }
    console.error('\n  → node scripts/check-file-size.mjs --update, pour que la liste cesse');
    console.error('    de protéger un fichier qui n\'en a plus besoin.');
}

if (slimmed.length > 0) {
    failed = true;
    console.error(`\n✖ ${slimmed.length} fichier(s) ont bien maigri sans que la baseline suive :\n`);
    for (const { file, lines, recorded } of slimmed) {
        console.error(`  ${file}  ${recorded} → ${lines} lignes (−${recorded - lines})`);
    }
    console.error('\n  → node scripts/check-file-size.mjs --update, pour que le terrain gagné');
    console.error('    soit tenu : sans quoi le fichier peut regrossir jusqu\'à son ancien compte.');
}

if (!failed) {
    const watched = Object.keys(sizes).length;
    const debt = Object.keys(baseline).length;
    const assumed = Object.keys(reasons).length;
    console.log(
        `✔ taille : ${watched} fichiers sous plafond, ${debt} dette(s) connue(s)`
        + (assumed > 0 ? ` dont ${assumed} assumée(s)` : '')
        + ', aucune aggravation.',
    );
}

process.exit(failed ? 1 : 0);
