#!/usr/bin/env node
// ─────────────────────────────────────────────────────────────────────────────
// Vérifie que tout `var(--qp-…)` référencé existe VRAIMENT.
//
// Pourquoi ce script existe : au relevé du 2026-08-08, l'app référençait
// `--qp-warn`, `--qp-frost`, `--qp-info`, `--qp-success` et `--qp-text-faint`
// à trente endroits — dont des templates Twig. Aucun de ces jetons n'était
// déclaré. Chaque appel affichait donc silencieusement son REPLI en dur, une
// couleur recopiée à la main qui doublonnait un jeton existant sous un autre
// nom (`--qp-level-warning` valait déjà exactement `#e2a038`).
//
// C'est un défaut que ni le compilateur Sass ni le navigateur ne signalent :
// `var()` avec repli est une écriture parfaitement valide. Seule une
// vérification dédiée peut l'attraper — et elle doit couvrir les TEMPLATES,
// que stylelint ne sait pas lire.
//
// Deux contrôles :
//   1. référence à un jeton déclaré NULLE PART → erreur ;
//   2. repli sur un jeton déclaré en `:root` → erreur : ce repli est mort, et
//      un repli mort dérive sans que personne ne le voie (c'est exactement
//      comme ça que `--qp-text-muted` s'est retrouvé en deux valeurs).
//
// Un repli reste LÉGITIME sur une propriété à portée locale, posée par une
// classe d'état ou sous condition — `--qp-alert-accent` (posé par
// `.qp-alert.is-critical`) ou `--qp-safe-bottom` (posé sous 1024px seulement).
// Le script les distingue par leur lieu de déclaration.
// ─────────────────────────────────────────────────────────────────────────────

import { readFileSync } from 'node:fs';
import { globSync } from 'node:fs';
import { join, relative } from 'node:path';

const ROOT = new URL('../..', import.meta.url).pathname;
const TOKENS_FILE = 'backend/assets/styles/base/_tokens.scss';

const SOURCES = [
    'backend/assets/styles/**/*.scss',
    'backend/templates/**/*.twig',
];

// Retire commentaires Sass (`//`, `/* */`) et Twig (`{# #}`) : un jeton cité en
// prose n'est ni une déclaration ni une référence.
// Les sauts de ligne du commentaire sont CONSERVÉS, sinon tout ce qui suit un
// commentaire de bloc est rapporté à la mauvaise ligne.
const blank = (match) => match.replace(/[^\n]/g, ' ');

function stripComments(code) {
    return code
        .replace(/\/\*[\s\S]*?\*\//g, blank)
        .replace(/\{#[\s\S]*?#\}/g, blank)
        .replace(/(^|\s)\/\/.*$/gm, blank);
}

const files = SOURCES.flatMap((pattern) => globSync(pattern, { cwd: ROOT }));

const declaredAnywhere = new Set();
const declaredAtRoot = new Set();
const references = []; // { name, hasFallback, file, line }

for (const file of files) {
    const raw = readFileSync(join(ROOT, file), 'utf8');
    const code = stripComments(raw);

    for (const [, name] of code.matchAll(/(--qp-[a-z0-9-]+)\s*:/g)) {
        declaredAnywhere.add(name);
        if (file === TOKENS_FILE) declaredAtRoot.add(name);
    }

    code.split('\n').forEach((text, index) => {
        for (const match of text.matchAll(/var\(\s*(--qp-[a-z0-9-]+)\s*(,?)/g)) {
            references.push({
                name: match[1],
                hasFallback: match[2] === ',',
                file,
                line: index + 1,
            });
        }
    });
}

const undeclared = references.filter((r) => !declaredAnywhere.has(r.name));
const deadFallbacks = references.filter((r) => r.hasFallback && declaredAtRoot.has(r.name));

let failed = false;

if (undeclared.length > 0) {
    failed = true;
    console.error(`\n✖ ${undeclared.length} référence(s) à un jeton JAMAIS déclaré :\n`);
    for (const r of undeclared) {
        console.error(`  ${r.file}:${r.line}  var(${r.name})`);
    }
    console.error('\n  → déclarer le jeton dans base/_tokens.scss, ou pointer le nom canonique.');
}

if (deadFallbacks.length > 0) {
    failed = true;
    console.error(`\n✖ ${deadFallbacks.length} repli(s) MORT(s) — le jeton existe en :root :\n`);
    for (const r of deadFallbacks) {
        console.error(`  ${r.file}:${r.line}  var(${r.name}, …)`);
    }
    console.error('\n  → retirer le repli : il ne sert jamais et finira par diverger du jeton.');
}

if (!failed) {
    const count = new Set(references.map((r) => r.name)).size;
    console.log(`✔ jetons : ${count} référencés, tous déclarés, aucun repli mort.`);
}

process.exit(failed ? 1 : 0);
