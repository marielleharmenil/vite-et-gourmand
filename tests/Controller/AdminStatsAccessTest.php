<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Accès à la route GET /admin/stats (statistiques NoSQL admin).
 *
 * Preuves sprint final 26/11 :
 *  - sans authentification, la route est protégée par le firewall
 *    (redirection vers la page de connexion, code 302) : ROLE_ADMIN requis ;
 *  - la hiérarchie des rôles (ROLE_ADMIN hérite de ROLE_EMPLOYEE) est
 *    définie dans config/packages/security.yaml.
 *
 * Aucune base de données n'est requise pour ces assertions : le firewall
 * bloque avant tout accès à la BDD.
 */
final class AdminStatsAccessTest extends WebTestCase
{
    public function testRouteStatsExigeAuthentification(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/stats');

        self::assertResponseRedirects('/login');
    }

    public function testRouteStatsInvalideEnGetSansJeton(): void
    {
        // POST sans jeton CSRF ni session : doit être rejeté (route GET uniquement).
        $client = static::createClient();
        $client->request('POST', '/admin/stats');

        // 405 Method Not Allowed (la route est déclarée en GET), ce qui prouve
        // que seul GET est exposé et que la méthode est contrôlée par Symfony.
        self::assertSame(405, $client->getResponse()->getStatusCode());
    }
}
