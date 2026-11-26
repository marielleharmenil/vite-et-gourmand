<?php

namespace App\Tests\Controller;

use App\Controller\AdminController;
use App\Service\StatsMongoService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Intégration réelle : AdminController::stats() + StatsMongoService réel
 * + conteneur MongoDB local (mongo:7).
 *
 * Conditions requises (définies dans .env.test.local, fichier jamais versionné) :
 *  - extension ext-mongodb + pilote mongodb/mongodb installés ;
 *  - conteneur mongo:7 joignable sur MONGODB_URI.
 * Si MongoDB est inactif, le test est skippé (couvert par les tests unitaires
 * du mode inactif et par les tests manuels du fallback MySQL documentés).
 *
 * Le contrôle d'accès (firewall / #[IsGranted('ROLE_ADMIN')]) n'est pas testé
 * ici : il est couvert par AdminStatsAccessTest (302 non authentifié, 405 POST)
 * et par la hiérarchie des rôles dans security.yaml (ROLE_ADMIN → ROLE_EMPLOYEE).
 */
final class AdminStatsMongoIntegrationTest extends KernelTestCase
{
    public function testControleurStatsSourceMongodbAvecMongoActif(): void
    {
        $container = static::getContainer();

        /** @var StatsMongoService $statsMongo */
        $statsMongo = $container->get(StatsMongoService::class);

        if (!$statsMongo->estActif()) {
            self::markTestSkipped(
                'MongoDB inactif : ' . $statsMongo->raisonInactive()
                . ' (mode inactif couvert par StatsMongoServiceTest, fallback MySQL par tests manuels)'
            );
        }

        /** @var AdminController $controller */
        $controller = $container->get(AdminController::class);

        // Pré-remplir des statistiques réelles pour obtenir un JSON non vide.
        $setId = static function (object $entity, int $id): void {
            $prop = new \ReflectionProperty($entity, 'id');
            $prop->setAccessible(true);
            $prop->setValue($entity, $id);
        };

        $menu = new \App\Entity\Menu();
        $menu->setTitle('Menu Élégance');
        $setId($menu, 9021);

        $commande = new \App\Entity\CustomerOrder();
        $commande->setMenu($menu);
        $commande->setStatus('terminée');
        $commande->setTotalPrice(42.0);
        $commande->setCreatedAt(new \DateTimeImmutable('2026-11-20 12:00:00'));
        $setId($commande, 9021);

        self::assertTrue(
            $statsMongo->enregistrerCommandeTerminee($commande),
            'La commande de démonstration doit être comptabilisée.'
        );

        // Nettoyage immédiat de l'entrée de test (rejouabilité, base propre).
        $client = new \MongoDB\Client('mongodb://127.0.0.1:27017', ['serverSelectionTimeoutMS' => 3000]);
        $client->selectDatabase('vite_gourmand')->selectCollection('commandes_decomptees')->deleteOne(['_id' => 9021]);

        $request = new Request(['mois' => '2026-11']);
        $response = $controller->stats($request, $statsMongo, $container->get(\App\Repository\CustomerOrderRepository::class));

        self::assertSame(200, $response->getStatusCode());
        $json = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('mongodb', $json['source'] ?? null, 'La source doit être mongodb quand le service est actif.');
        self::assertArrayHasKey('statistiques', $json);
        self::assertIsArray($json['statistiques']);

        // La statistique de démonstration doit être présente (menu 9021, 2026-11).
        $trouve = false;
        foreach ($json['statistiques'] as $ligne) {
            if ((int) $ligne['menu_id'] === 9021 && $ligne['annee_mois'] === '2026-11') {
                $trouve = true;
                self::assertSame(1, (int) $ligne['nb_commandes']);
                self::assertSame(42.0, (float) $ligne['chiffre_affaires']);
            }
        }
        self::assertTrue($trouve, 'La statistique de démonstration 9021/2026-11 doit remonter dans le JSON.');

        // Nettoyage final des entrées de test.
        $client->selectDatabase('vite_gourmand')->selectCollection('statistiques_menus')->deleteMany(['menu_id' => 9021]);
    }
}
