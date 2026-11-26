<?php

namespace App\Tests\Service;

use App\Entity\CustomerOrder;
use App\Entity\Menu;
use App\Service\StatsMongoService;
use PHPUnit\Framework\TestCase;

/**
 * StatsMongoService — mode inactif garanti (aucune variable MONGODB_URI) :
 * l'application doit fonctionner normalement, sans levée d'erreur, et le
 * fallback MySQL reste actif côté route admin.
 *
 * Les tests vident MONGODB_URI AVANT d'instancier le service puis restaurent
 * l'environnement (tearDown) pour ne pas impacter les autres tests de la
 * suite (notamment l'intégration MongoDB réelle qui nécessite la variable).
 */
final class StatsMongoServiceTest extends TestCase
{
    private mixed $mongoEnv = null;

    protected function setUp(): void
    {
        $this->mongoEnv = $_ENV['MONGODB_URI'] ?? getenv('MONGODB_URI');
        $_ENV['MONGODB_URI'] = '';
        $GLOBALS['MONGODB_URI'] = '';
        putenv('MONGODB_URI=');
    }

    protected function tearDown(): void
    {
        $valeur = (false === $this->mongoEnv || null === $this->mongoEnv) ? '' : (string) $this->mongoEnv;
        $_ENV['MONGODB_URI'] = $valeur;
        $GLOBALS['MONGODB_URI'] = $valeur;
        putenv('MONGODB_URI=' . $valeur);

        parent::tearDown();
    }

    public function testServiceInactifSansMongodbUri(): void
    {
        $service = new StatsMongoService(null);

        self::assertFalse($service->estActif());
        self::assertNotSame('', $service->raisonInactive());
    }

    public function testEnregistrementNeLeveJamaisDErreurEnModeInactif(): void
    {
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
        $service = new StatsMongoService(null);

        self::assertSame([], $service->statistiquesParMenu());
    }
}
