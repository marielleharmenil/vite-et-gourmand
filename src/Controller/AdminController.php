<?php

namespace App\Controller;

use App\Repository\CustomerOrderRepository;
use App\Service\StatsMongoService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Espace administrateur minimal (statistiques NoSQL).
 *
 * Route protégée par ROLE_ADMIN (hiérarchie : ROLE_ADMIN hérite de
 * ROLE_EMPLOYEE, voir config/packages/security.yaml).
 *
 * GET /admin/stats  -> JSON des commandes par menu, prêt pour un graphique.
 *   - source "mongodb" : lecture de la collection MongoDB statistiques_menus ;
 *   - source "mysql"   : fallback de démonstration (agrégation Doctrine) quand
 *     MongoDB est inactif (MONGODB_URI absente) : la source est explicitement
 *     indiquée, MongoDB n'est jamais annoncé opérationnel sans vérification.
 */
final class AdminController extends AbstractController
{
    /**
     * Page d'administration : affiche les statistiques par menu de façon
     * asynchrone (fetch vers la route JSON /admin/stats, consommée en JS).
     *
     * La page elle-même est protégée par ROLE_ADMIN ; la route JSON appelée en
     * asynchrone est protégée de la même façon (aucun affaiblissement de
     * sécurité : une session expirée renvoie vers la connexion, sans accès).
     */
    #[Route('/admin', name: 'app_admin_index', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function statsPage(): Response
    {
        return $this->render('admin/stats.html.twig');
    }

    #[Route('/admin/stats', name: 'app_admin_stats', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function stats(
        Request $request,
        StatsMongoService $statsMongo,
        CustomerOrderRepository $orderRepository
    ): JsonResponse {
        $anneeMois = trim((string) $request->query->get('mois', ''));

        if ($statsMongo->estActif()) {
            return $this->json([
                'source' => 'mongodb',
                'parametres' => $anneeMois !== '' ? ['annee_mois' => $anneeMois] : null,
                'statistiques' => $statsMongo->statistiquesParMenu($anneeMois !== '' ? $anneeMois : null),
            ]);
        }

        // Fallback de démonstration : agrégation depuis MySQL (statuts terminée / livrée).
        $rows = $orderRepository
            ->createQueryBuilder('c')
            ->select('m.id AS menu_id', 'm.title AS menu_titre', 'COUNT(c.id) AS nb_commandes', 'SUM(c.totalPrice) AS chiffre_affaires')
            ->join('c.menu', 'm')
            ->where('c.status IN (:statutsFinaux)')
            ->setParameter('statutsFinaux', ['livrée', 'terminée'])
            ->groupBy('m.id', 'm.title')
            ->orderBy('nb_commandes', 'DESC')
            ->getQuery()
            ->getResult();

        $statistiques = array_map(static fn (array $row): array => [
            'menu_id' => (int) $row['menu_id'],
            'menu_titre' => (string) $row['menu_titre'],
            'annee_mois' => $anneeMois !== '' ? $anneeMois : 'toutes périodes',
            'nb_commandes' => (int) $row['nb_commandes'],
            'chiffre_affaires' => round((float) $row['chiffre_affaires'], 2),
        ], $rows);

        return $this->json([
            'source' => 'mysql',
            'note' => 'MongoDB inactif (MONGODB_URI non définie), agrégation MySQL de démonstration.',
            'statistiques' => $statistiques,
        ]);
    }
}
