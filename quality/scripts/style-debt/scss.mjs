// ─────────────────────────────────────────────────────────────────────────────
// Lecture d'une feuille SCSS pour le contrôle de style : les règles, avec leurs
// sélecteurs RÉSOLUS (l'imbrication Sass `&__element`, `&--variante`, les
// descendants) et leurs déclarations. Pas un compilateur : assez pour savoir
// quelles classes un sélecteur nomme et quelles déclarations il porte.
//   - `@media`, `@supports`, `@include … { }` sont transparents : leur contenu
//     garde le sélecteur du parent (un mixin d'état comme `home-view` pose son
//     contexte devant `&`, ce qui ne change pas le bloc visé) ;
//   - `@keyframes` et `@function`/`@mixin` sont ignorés (ni sélecteurs ni règles).
// ─────────────────────────────────────────────────────────────────────────────

const blank = (m) => m.replace(/[^\n]/g, ' ');

/** Commentaires retirés, sauts de ligne gardés (les numéros de ligne restent justes). */
export const stripComments = (code) =>
    code.replace(/\/\*[\s\S]*?\*\//g, blank).replace(/(^|[^:])\/\/.*$/gm, (m, p) => p + blank(m.slice(p.length)));

const splitList = (raw) => raw.split(/,(?![^(]*\))/).map((s) => s.trim()).filter(Boolean);

function resolve(parent, raw) {
    const parts = splitList(raw);
    if (!parent) return parts;
    const out = [];
    for (const p of parent) for (const s of parts) out.push(s.includes('&') ? s.replace(/&/g, p) : `${p} ${s}`);
    return out;
}

/**
 * Les règles d'une feuille : `{ selectors: string[], decls: [prop, value][], line }`.
 * Une règle sans déclaration directe (qui ne fait qu'imbriquer) est rendue quand même.
 */
export function parseRules(code) {
    const rules = [];
    const stack = [{ selectors: null, decls: [], skip: false }];
    let buf = '';
    let line = 1;
    let start = 1;
    const declare = () => {
        const top = stack.at(-1);
        const text = buf.trim();
        buf = '';
        if (top.skip || !top.selectors || !text || text.startsWith('@') || text.startsWith('$')) return;
        const m = text.match(/^([a-z-]+)\s*:\s*([\s\S]+)$/);
        if (m) top.decls.push([m[1], m[2].replace(/\s+/g, ' ').replace(/\s*!important$/, '')]);
    };
    for (const ch of code) {
        if (buf.trim() === '') start = line;
        if (ch === '{') {
            const raw = buf.trim();
            buf = '';
            const parent = stack.at(-1);
            if (parent.skip || /^@(keyframes|-webkit-keyframes|function|mixin|font-face)\b/.test(raw)) {
                stack.push({ selectors: null, decls: [], skip: true });
            } else if (raw.startsWith('@') || /^[a-z-]+\s*:/.test(raw) || raw.includes('#{') && !raw.includes('.')) {
                // @media, @include { }, propriété imbriquée : transparent.
                stack.push({ selectors: parent.selectors, decls: parent.decls, skip: false, transparent: true });
            } else {
                const frame = { selectors: resolve(parent.selectors, raw), decls: [], skip: false, line: start };
                stack.push(frame);
                rules.push(frame);
            }
        } else if (ch === ';') {
            declare();
        } else if (ch === '}') {
            declare();
            if (stack.length > 1) stack.pop();
        } else {
            buf += ch;
        }
        if (ch === '\n') line += 1;
    }
    return rules.map(({ selectors, decls, line: l }) => ({ selectors, decls, line: l }));
}

const CLASS = /\.(qp-[a-z0-9_-]+)/g;

/** Les classes `qp-` d'un sélecteur, y compris dans `:not()`, `:has()`, `:is()`. */
export const classesOf = (selector) => [...selector.matchAll(CLASS)].map((m) => m[1]);

/** Les classes du SUJET d'un sélecteur (son dernier composé), hors pseudo-classes fonctionnelles. */
export function subjectClasses(selector) {
    const flat = selector.replace(/:(?:not|has|is|where)\((?:[^()]|\([^()]*\))*\)/g, '');
    const last = flat.split(/\s*[\s>+~]\s*/).filter(Boolean).at(-1) ?? '';
    return classesOf(last);
}
