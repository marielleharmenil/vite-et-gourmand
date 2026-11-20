<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Premiers tests PHPUnit du projet Vite & Gourmand.
 *
 * Pages publiques (aucun accès à la base de données) :
 * - réponse HTTP 200 ;
 * - langue du document en français (RGAA) ;
 * - présence du titre de page.
 */
final class PublicPagesTest extends WebTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pagesPubliques(): iterable
    {
        yield 'accueil' => ['/', 'Vite & Gourmand'];
        yield 'contact' => ['/contact', 'Contact'];
        yield 'mentions légales' => ['/mentions-legales', 'Mentions légales'];
        yield 'cgv' => ['/cgv', 'Conditions générales de vente'];
    }

    /**
     * @dataProvider pagesPubliques
     */
    public function testPagePubliqueRepondEtDeclareLeFrancais(string $url, string $titreAttendu): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="fr"]', 'Le document doit déclarer la langue française (RGAA).');
        self::assertStringContainsString(
            $titreAttendu,
            $crawler->filter('title')->text(),
            'Le titre de page doit contenir le libellé attendu.'
        );
    }
}
