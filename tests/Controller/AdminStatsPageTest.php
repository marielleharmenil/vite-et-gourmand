<?php

namespace App\Tests\Controller;

use App\Controller\AdminController;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Page d'administration des statistiques (GET /admin) - sprint 27/11/2026.
 *
 * Ce test vérifie le RENDU de la page : conteneur data-admin-stats et code
 * fetch (chargement asynchrone de la route JSON /admin/stats).
 *
 * La SÉCURITÉ (route protégée ROLE_ADMIN, redirection sans session) est déjà
 * couverte par AdminStatsAccessTest (302 non authentifié, 405 en POST) et par
 * la hiérarchie des rôles (security.yaml) : pas de duplication ici.
 *
 * Le rendu est testé via le contrôleur réel en peuplant la RequestStack
 * (la Request fournit app.request, requis par base.html.twig), parce que
 * l'authentification HTTP complète (loginUser) exige une base
 * (EntityUserProvider) absente de l'environnement de test. La couverture HTTP
 * de bout en bout est documentée comme test manuel à reproduire avec une base.
 */
final class AdminStatsPageTest extends KernelTestCase
{
    public function testContenuDeLaPageStatsAdmin(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        // Peupler la RequestStack : la Request rend app.request disponible
        // dans base.html.twig (ligne "frankenphp_hot_reload") sans base SQL.
        $request = Request::create('/admin', 'GET');
        $requestStack = $container->get(RequestStack::class);
        $requestStack->push($request);

        /** @var AdminController $controller */
        $controller = $container->get(AdminController::class);
        $response = $controller->statsPage();

        self::assertSame(200, $response->getStatusCode());
        $html = $response->getContent();

        self::assertStringContainsString('data-admin-stats', $html);
        self::assertStringContainsString('data-role="statut"', $html);
        self::assertStringContainsString('data-role="liste"', $html);
        self::assertStringContainsString('fetch(', $html, 'La page doit contenir un appel fetch asynchrone.');
    }
}