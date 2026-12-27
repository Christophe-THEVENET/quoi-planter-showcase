// ─────────────────────────────────────────────────────────────────────────────
// `hook` : une classe de style lue par le script ou par un test (docs/architecture-styles.md).
// Une classe `qp-` ne sert qu'au style : les contrôleurs Stimulus passent par
// `data-*-target` et `data-*`, les tests par un attribut, un rôle ou un texte.
// Chaque mention d'une classe `qp-` compte, hors commentaires. Un IDENTIFIANT `qp-…` (`#qp-…`,
// `getElementById`, `id=`, `aria-labelledby=`), une clé de stockage ou un nom de fichier temporaire n'est pas une classe.
// ─────────────────────────────────────────────────────────────────────────────

import { readFileSync, globSync } from 'node:fs';
import { join } from 'node:path';
import { stripComments } from './scss.mjs';

const SOURCES = ['backend/assets/controllers/**/*.{js,ts}', 'backend/assets/*.{js,ts}', 'tests/**/*.php'];

const NOT_A_CLASS = /_KEY\s*=|getElementById|localStorage|sessionStorage|sys_get_temp_dir|\bid\s*[=:]\s*['"`]qp-|\.id\s*=|#qp-|aria-labelledby=/;

export function hookDebt(root) {
    const debt = {};
    for (const file of SOURCES.flatMap((p) => globSync(p, { cwd: root }))) {
        let code = stripComments(readFileSync(join(root, file), 'utf8'));
        if (file.endsWith('.php')) code = code.replace(/^\s*#.*$/gm, '');
        let n = 0;
        for (const line of code.split('\n')) {
            if (NOT_A_CLASS.test(line)) continue;
            n += (line.match(/(?<![\w#-])qp-[a-z0-9][a-z0-9_-]*/g) ?? []).length;
        }
        if (n) debt[file] = { hook: n };
    }
    return debt;
}
