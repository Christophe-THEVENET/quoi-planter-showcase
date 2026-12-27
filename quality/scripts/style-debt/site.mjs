// ─────────────────────────────────────────────────────────────────────────────
// Le contrôle du SITE (`backend/assets/styles/`), d'après docs/architecture-styles.md.
//   `naming`    classe stylée comme sujet dont le nom n'est pas BEM, ou dont le bloc
//               n'est pas celui de la feuille (`_bloc.scss`, `_bloc-partie.scss`) ;
//   `foreign`   sélecteur qui nomme une classe d'un AUTRE bloc (page comprise) ;
//   `literal`   durée, courbe `cubic-bezier()` ou `z-index` écrits en nombre ;
//   `duplicate` groupe de 3 déclarations ou plus, identique à celui d'une autre règle ;
//   `spacing`   px à la main dans padding / margin / gap / inset / top… (`sp(n)`), zéro excepté ;
//   `matter`    police, taille, couleur, fond, rayon ou ombre dans une feuille de page.
// `abstracts/` n'émet aucun CSS : il n'est pas mesuré.
// ─────────────────────────────────────────────────────────────────────────────

import { readFileSync, globSync } from 'node:fs';
import { join } from 'node:path';
import { parseRules, stripComments, classesOf, subjectClasses } from './scss.mjs';

const STYLES = 'backend/assets/styles';

const BEM = /^qp-[a-z0-9]+(?:-[a-z0-9]+)*(?:__[a-z0-9]+(?:-[a-z0-9]+)*)?(?:--[a-z0-9]+(?:-[a-z0-9]+)*)?$/;
const blockOf = (cls) => cls.match(/^qp-(.+?)(?:__|--|$)/)[1];
const stemOf = (file) => file.split('/').pop().replace(/^_|\.scss$/g, '');
/** Une feuille possède un bloc si elle porte son nom (`_bloc.scss`) ou en est une partie (`_bloc-partie.scss`). */
const owns = (file, block) => stemOf(file) === block || stemOf(file).startsWith(`${block}-`);

const SPACING_DECL = /(?:^|[{;])\s*(padding|margin|gap|row-gap|column-gap|inset|top|right|bottom|left)(-[a-z-]+)?\s*:([^;{]*)/gm;
const MATTER_DECL = /(?:^|[{;])\s*(font|font-family|font-size|line-height|color|background|background-color|background-image|border-radius|box-shadow)\s*:/gm;
const MOTION_DECL = /(?:^|[{;])\s*(transition|animation)(-[a-z-]+)?\s*:([^;{}]*)/gm;
const TIME = /(?:^|[^\w.-])(\d*\.?\d+)m?s\b/g;
const Z_INDEX = /(?:^|[{;])\s*z-index\s*:\s*(-?\d+)\s*[;}]/gm;
const DIR_ORDER = ['components', 'layout', 'roles', 'base', 'pages', 'admin'];

export function siteDebt(root) {
    const files = globSync(`${STYLES}/**/*.scss`, { cwd: root })
        .filter((f) => !f.includes('/abstracts/') && f.split('/').length > 4)
        .sort((a, b) => DIR_ORDER.indexOf(a.split('/').at(-2)) - DIR_ORDER.indexOf(b.split('/').at(-2)) || a.localeCompare(b));
    const code = Object.fromEntries(files.map((f) => [f, stripComments(readFileSync(join(root, f), 'utf8'))]));
    const rules = Object.fromEntries(files.map((f) => [f, parseRules(code[f])]));

    // À qui est une classe. BEM : à la feuille qui porte le nom de son bloc. Nom d'avant BEM : à la feuille où
    // elle est le plus souvent sujet (les autres la retouchent).
    const subjectCount = new Map();
    for (const f of files) {
        for (const { selectors } of rules[f]) {
            for (const s of selectors) {
                for (const c of new Set(subjectClasses(s))) {
                    const m = subjectCount.get(c) ?? new Map();
                    m.set(f, (m.get(f) ?? 0) + 1);
                    subjectCount.set(c, m);
                }
            }
        }
    }
    const ownerCache = new Map();
    const ownersOf = (c) => {
        if (ownerCache.has(c)) return ownerCache.get(c);
        let owners = files.filter((f) => owns(f, blockOf(c)));
        if (!owners.length && subjectCount.has(c)) {
            const best = [...subjectCount.get(c)].sort((a, b) => b[1] - a[1])[0][0];
            owners = [best];
        }
        const set = new Set(owners);
        ownerCache.set(c, set);
        return set;
    };

    // Groupes de déclarations, pour les répétitions.
    const signatures = new Map();
    for (const f of files) {
        for (const { decls } of rules[f]) {
            if (decls.length < 3) continue;
            const sig = decls.map(([p, v]) => `${p}:${v}`).sort().join(';');
            signatures.set(sig, (signatures.get(sig) ?? 0) + 1);
        }
    }

    const debt = {};
    for (const f of files) {
        const counts = {};
        const add = (kind, n) => { if (n) counts[kind] = (counts[kind] ?? 0) + n; };
        const isPage = f.includes('/pages/');

        const misnamed = new Set();
        let foreign = 0;
        let duplicate = 0;
        for (const { selectors, decls } of rules[f]) {
            for (const s of selectors) {
                for (const c of subjectClasses(s)) if (!BEM.test(c) || !owns(f, blockOf(c))) misnamed.add(c);
                if (classesOf(s).some((c) => !ownersOf(c).has(f))) foreign += 1;
            }
            if (decls.length >= 3 && signatures.get(decls.map(([p, v]) => `${p}:${v}`).sort().join(';')) > 1) duplicate += 1;
        }
        add('naming', misnamed.size);
        add('foreign', foreign);
        add('duplicate', duplicate);

        let literal = (code[f].match(/cubic-bezier\(/g) ?? []).length;
        for (const m of code[f].matchAll(MOTION_DECL)) literal += [...m[3].matchAll(TIME)].filter((t) => Number(t[1]) !== 0).length;
        for (const m of code[f].matchAll(Z_INDEX)) if (Number(m[1]) !== 0) literal += 1;
        add('literal', literal);

        let spacing = 0;
        for (const m of code[f].matchAll(SPACING_DECL)) spacing += (m[3].match(/(^|[^\w.-])-?(?!0px)\d*\.?\d+px\b/g) ?? []).length;
        add('spacing', spacing);
        if (isPage) add('matter', [...code[f].matchAll(MATTER_DECL)].length);

        if (Object.keys(counts).length) debt[f] = counts;
    }
    return debt;
}
