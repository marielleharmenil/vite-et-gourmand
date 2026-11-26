/**
 * Vite & Gourmand - Illustration JavaScript asynchrone (fetch)
 * ===========================================================
 *
 * BUT DU FICHIER
 * Ce fichier est une ILLUSTRATION PÉDAGOGIQUE pour le dossier STUDI (AT2).
 * Il n'est pas chargé par les templates en production : c'est un exemple
 * autonome et commenté de `fetch()` cohérent avec le projet.
 *
 * CIBLE RÉELLE
 * L'application expose déjà une route JSON en espace admin : `GET /admin/stats`
 * (contrôleur `src/Controller/AdminController.php`), protégée par ROLE_ADMIN.
 * Elle renvoie `{ "source": "mysql|mongodb", "statistiques": [...] }`.
 * On illustre ici comment la consommer en asynchrone côté navigateur.
 *
 * Les points pédagogiques : fetch + promesses, gestion d'erreurs (réseau et
 * HTTP), affichage des données dans le DOM, chargement/état "vide".
 *
 * À NOTER (honnêteté technique) : en conditions réelles, cette route exige une
 * session authentifiée (cookie de session ROLE_ADMIN) ; le fetch ci-dessous
 * montre l'appel côté client tel qu'il serait fait depuis une page admin.
 */

/** Affiche un message d'état dans l'élément de résultat (aria-live). */
function afficherMessageStatut(element, texte) {
    if (element) {
        element.textContent = texte;
    }
}

/**
 * Récupère les statistiques par menu depuis `/admin/stats` et les affiche.
 *
 * @param {string} url           URL de la route JSON (ex. '/admin/stats').
 * @param {HTMLElement} conteneur Élément où injecter la liste des statistiques.
 * @returns {Promise<void>}
 */
async function chargerStatistiques(url, conteneur) {
    const etat = conteneur.querySelector('[data-role="statut"]');
    const liste = conteneur.querySelector('[data-role="liste"]');

    afficherMessageStatut(etat, 'Chargement en cours...');

    try {
        // 1. Appel réseau : fetch renvoie une promesse, on attend sa résolution.
        const reponse = await fetch(url, { headers: { Accept: 'application/json' } });

        // 2. Gestion des erreurs HTTP (404, 403, 500...) : fetch ne lève une
        //    erreur QUE sur panne réseau. On vérifie donc le statut explicitement.
        if (!reponse.ok) {
            throw new Error(
                `Réponse serveur invalide (HTTP ${reponse.status})`
            );
        }

        // 3. Lecture du corps JSON (async, attendu).
        const donnees = await reponse.json();

        // 4. Présentation des données reçues.
        const statistiques = donnees.statistiques ?? [];
        if (statistiques.length === 0) {
            afficherMessageStatut(etat, 'Aucune statistique pour le moment.');
            return;
        }

        afficherMessageStatut(etat, `Source : ${donnees.source ?? 'inconnue'}`);
        liste.innerHTML = '';

        // 5. Rendu des lignes (titre, commandes, chiffre d'affaires).
        statistiques.forEach((ligne) => {
            const item = document.createElement('li');
            item.textContent =
                `${ligne.menu_titre} : ` +
                `${ligne.nb_commandes} commande(s), ` +
                `${ligne.chiffre_affaires} €`;
            liste.appendChild(item);
        });
    } catch (erreur) {
        // 6. Gestion des erreurs réseau ET des erreurs levées ci-dessus.
        afficherMessageStatut(etat, `Erreur : ${erreur.message}`);
        console.error('Impossible de charger les statistiques :', erreur);
    }
}

/* ---------------------------------------------------------------------------
 * Utilisation (seulement si une page admin l'intègre) :
 * ---------------------------------------------------------------------------
 *   <div data-admin-stats>
 *       <p data-role="statut">Prêt à charger.</p>
 *       <ul data-role="liste"></ul>
 *   </div>
 *
 *   const bloc = document.querySelector('[data-admin-stats]');
 *   if (bloc) {
 *       chargerStatistiques('/admin/stats', bloc);
 *   }
 * ------------------------------------------------------------------------- */