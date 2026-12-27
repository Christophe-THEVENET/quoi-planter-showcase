/*
 * PARLER À NOTRE SERVEUR — l'invariant, écrit une fois.
 *
 * Dix-huit contrôleurs Stimulus refaisaient leur `fetch` à la main, trente-sept fois. Ce
 * n'est pas la répétition qui pose problème, c'est que trois décisions s'y rejouaient à
 * chaque fois, et qu'aucune ne se voit quand elle manque :
 *
 * 1. `credentials: 'same-origin'`. Trente-sept appels sur trente-sept le portaient — ce
 *    n'est donc pas une option, c'est la règle. L'authentification du site est un cookie
 *    HttpOnly : sans cette ligne, le navigateur ne l'envoie pas, le serveur répond 401, et
 *    le contrôleur affiche « indisponible » à quelqu'un qui est parfaitement connecté.
 *
 * 2. `Accept: application/json`. Sans lui, un REFUS revient en page d'erreur HTML par
 *    négociation de format, et le champ `detail` — le seul qui dise la vraie raison, « date
 *    à venir », « plafond atteint », « chaîne de dates incohérente » — est perdu :
 *    l'utilisateur n'a plus que le message de repli. Le piège était documenté QUATRE fois
 *    dans `garden_controller.js`, et absent des huit autres écritures de l'app. Un piège
 *    qu'on documente quatre fois est un piège qu'il faut supprimer, pas décrire.
 *    Il reste surchargeable : deux appels demandent du `text/html` (fragments Twig).
 *
 * 3. La sérialisation du corps. `Content-Type: application/json` + `JSON.stringify`, SAUF
 *    pour un `FormData` — l'envoi de photo doit laisser le navigateur poser lui-même la
 *    frontière multipart, et un `Content-Type` écrit à la main la rend introuvable.
 *
 * Ce module ne décide RIEN d'autre. Les statuts (401, 402, 422, 429…) se lisent chez
 * l'appelant, parce que chaque page en fait quelque chose de différent.
 */

/**
 * Requête vers notre serveur, avec les trois invariants ci-dessus. Renvoie la `Response`
 * telle quelle : c'est l'appelant qui juge du statut.
 *
 * `options` accepte tout ce que `fetch` accepte — `signal`, `keepalive`… — plus :
 *   - `body` : un objet (sérialisé en JSON) ou un `FormData` (passé tel quel) ;
 *   - `headers` : fusionnés APRÈS les nôtres, donc ils l'emportent.
 */
export function api(url, { method = 'GET', body, headers, ...rest } = {}) {
    const isForm = body instanceof FormData;
    const hasBody = undefined !== body && null !== body;

    return fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            ...(hasBody && !isForm ? { 'Content-Type': 'application/json' } : {}),
            ...headers,
        },
        body: hasBody && !isForm ? JSON.stringify(body) : body,
        ...rest,
    });
}
