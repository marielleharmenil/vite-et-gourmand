<?php

namespace App\Tests\Service;

use App\Entity\CustomerOrder;
use App\Entity\Menu;
use App\Service\StatsMongoService;
use PHPUnit\Framework\TestCase;

/**
 * StatsMongoService — mode inactif garanti (aucun pilote MongoDB installé,
 * aucune variable MONGODB_URI) : l'application doit fonctionner normalement,
 * sans levée d'erreur, et le fallback MySQL reste actif côté route admin.
 */
final class StatsMongoServiceTest extends TestCase
{
    public function testServiceInactifSansMongodbUri(): void
    {
        $service = new StatsMongoService(null);
        $_ENV['MONGODB_URI'] = '';
        putenv('MONGODB_URI=');

        self::assertFalse($service->estActif());
        self::assertNotSame('', $service->raisonInactive());
    }

    public function testEnregistrementNeLeveJamaisDErreurEnModeInactif(): void
    {
        $_ENV['MONGODB_URI'] = '';
        putenv('MONGODB_URI=');
        $service = new StatsMongoService(null);

        $menu = new Menu();
        $menu->setTitle('Menu Élégance');

        $commande = new CustomerOrder();
        $commande->setMenu($menu);
        $commande->setStatus('terminée');
        $commande->setTotalPrice(125.0);

        self::assertFalse($service->enregistrerCommandeTerminee($commande));
    }

    public function testStatistiquesVidesEnModeInactif(): void
    {
        $_ENV['MONGODB_URI'] = '';
        putenv('MONGODB_URI=');
        $service = new StatsMongoService(null);

        self::assertSame([], $service->statistiquesParMenu());
    }
}
