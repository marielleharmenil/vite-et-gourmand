<?php

namespace App\Tests\Controller;

use App\Controller\AdminController;
use App\Repository\CustomerOrderRepository;
use App\Service\StatsMongoService;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Preuve de STRUCTURE du fallback MySQL de GET /admin/stats (source "mysql").
 *
 * Le fallback s'exécute quand MongoDB est inactif (MONGODB_URI absente) :
 * le contrôleur agrège les commandes « livrée » / « terminée » via Doctrine.
 * Contrôleur RÉEL (résolu par le conteneur de test) : c'est bien la méthode
 * stats() de production qui est exercée, avec un repository simulé pour
 * éviter toute dépendance à une base MySQL.
 *
 * L'exécution SQL RÉELLE est documentée dans le handoff (test manuel avec une
 * base MySQL locale) : ce test vérifie ici uniquement le contrat de sortie
 * JSON du fallback (source, note, statistiques). La requête SQL paramétrée
 * elle-même est contrôlée par la lecture du code
 * (setParameter('statutsFinaux', ['livrée', 'terminée'])).
 */
final class AdminStatsFallbackTest extends KernelTestCase
{
    private mixed $envMongo = null;

    protected function setUp(): void
    {
        // Sauvegarde de la valeur définie par .env.test.local (le cas échéant).
        $this->envMongo = $_ENV['MONGODB_URI'] ?? getenv('MONGODB_URI');
    }

    protected function tearDown(): void
    {
        // Restauration : ne pas polluer l'environnement pour les tests suivants.
        $valeur = (false === $this->envMongo || null === $this->envMongo) ? '' : (string) $this->envMongo;
        $_ENV['MONGODB_URI'] = $valeur;
        $GLOBALS['MONGODB_URI'] = $valeur;
        putenv('MONGODB_URI=' . $valeur);

        parent::tearDown();
    }

    public function testFallbackRenvoieSourceMysqlEtStructureJSON(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        // Service forcé inactif (équivalent production sans MONGODB_URI),
        // passé explicitement en argument pour court-circuiter le conteneur.
        // .env.test.local définit MONGODB_URI : on la vide temporairement pour
        // reproduire un environnement de production sans Mongo, puis tearDown()
        // restaure l'état initial (les tests suivants doivent retrouver l'env).
        $_ENV['MONGODB_URI'] = '';
        $GLOBALS['MONGODB_URI'] = '';
        putenv('MONGODB_URI=');
        $statsMongo = new StatsMongoService(null);
        self::assertFalse($statsMongo->estActif());

        // Lignes agrégées simulées (même forme que le QueryBuilder Doctrine).
        $lignes = [
            ['menu_id' => 1, 'menu_titre' => 'Menu Élégance', 'nb_commandes' => 3, 'chiffre_affaires' => 356.5],
            ['menu_id' => 2, 'menu_titre' => 'Menu Terroir', 'nb_commandes' => 1, 'chiffre_affaires' => 89.0],
        ];

        // Query simulé : getResult() renvoie les lignes sans base réelle.
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn($lignes);

        // QueryBuilder simulé : chaînage fluide retournant $this.
        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('select')->willReturnSelf();
        $qb->method('join')->willReturnSelf();
        $qb->method('where')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('groupBy')->willReturnSelf();
        $qb->method('orderBy')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $repository = $this->createMock(CustomerOrderRepository::class);
        $repository->method('createQueryBuilder')->willReturn($qb);

        /** @var AdminController $controller */
        $controller = $container->get(AdminController::class);
        $response = $controller->stats(new Request(), $statsMongo, $repository);

        self::assertSame(200, $response->getStatusCode());
        $json = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('mysql', $json['source'] ?? null);
        self::assertArrayHasKey('note', $json);
        self::assertStringContainsString('MongoDB inactif', $json['note']);
        self::assertCount(2, $json['statistiques']);
        self::assertSame(1, $json['statistiques'][0]['menu_id']);
        self::assertSame('Menu Élégance', $json['statistiques'][0]['menu_titre']);
        self::assertSame(3, $json['statistiques'][0]['nb_commandes']);
        self::assertSame(356.5, $json['statistiques'][0]['chiffre_affaires']);
        self::assertSame('toutes périodes', $json['statistiques'][0]['annee_mois']);
    }
}
