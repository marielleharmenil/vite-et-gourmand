<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use MongoDB\Client as MongoClient;

/**
 * Statistiques administrateur Vite & Gourmand (MongoDB).
 *
 * Conforme à la conception : documents/ STATISTIQUES_NOSQL_conception.md
 *   - les données sources restent dans MySQL (source de vérité métier) ;
 *   - une collection MongoDB reçoit des documents d'agrégation dénormalisés ;
 *   - l'espace admin lit ces statistiques pour le graphique.
 *
 * Mode de fonctionnement (identique au mini-module AT2 Learning OS SRS) :
 *   - si la variable d'environnement MONGODB_URI n'est pas définie, le service
 *     est INACTIF : enregistrerCommandeTerminee() ne fait rien, aucune levée
 *     d'erreur, l'application fonctionne normalement ;
 *   - si le pilote mongodb/mongodb n'est pas installé (extension ext-mongodb
 *     absente), le service est INACTIF de la même façon ;
 *   - l'activation se fait en deux étapes seulement : composer require
 *     mongodb/mongodb (avec ext-mongodb) puis définition de MONGODB_URI.
 *
 * Garantie : aucune donnée personnelle cliente n'est écrite dans MongoDB,
 * uniquement menu, montant agrégé et période.
 */
final class StatsMongoService
{
    private ?MongoClient $client = null;

    /** Raison du mode inactif, pour le diagnostic (jamais un secret). */
    private string $raisonInactive = '';

    public function __construct(?string $mongodbUri = null)
    {
        $env = $_ENV['MONGODB_URI'] ?? getenv('MONGODB_URI');
        $uri = trim((string) ($mongodbUri ?? $env));

        if ($uri === '') {
            $this->raisonInactive = 'MONGODB_URI non définie';

            return;
        }

        if (!class_exists(MongoClient::class)) {
            $this->raisonInactive = 'pilote mongodb/mongodb non installé (ext-mongodb absente)';

            return;
        }

        try {
            $this->client = new MongoClient($uri, ['serverSelectionTimeoutMS' => 2000]);
        } catch (\Throwable $e) {
            // Connexion impossible (mode hors ligne attendu) : on reste inactif.
            $this->client = null;
            $this->raisonInactive = 'connexion MongoDB impossible : ' . $e->getMessage();
        }
    }

    public function estActif(): bool
    {
        return $this->client !== null;
    }

    public function raisonInactive(): string
    {
        return $this->raisonInactive;
    }

    /**
     * Comptabilise une commande dans les statistiques agrégées par menu.
     *
     * À appeler uniquement quand la commande passe au statut « terminée »
     * ou « livrée » (voir EmployeeController), pour ne pas comptabiliser
     * les commandes annulées.
     *
     * Anti double comptage : un document { _id: commandeId } est inséré dans
     * la collection commandes_decomptees ; s'il existe déjà, la commande est
     * ignorée (une commande ne peut être comptée qu'une seule fois, même si
     * elle change plusieurs fois de statut).
     */
    public function enregistrerCommandeTerminee(CustomerOrder $commande): bool
    {
        if (!$this->client || null === $commande->getMenu() || null === $commande->getId()) {
            return false;
        }

        try {
            $db = $this->client->selectDatabase('vite_gourmand');

            // Garde anti double comptage.
            $decomptes = $db->selectCollection('commandes_decomptees');

            try {
                $decomptes->insertOne(['_id' => $commande->getId(), 'date' => date('c')]);
            } catch (\MongoDB\Driver\Exception\WriteException) {
                // Clé dupliquée : commande déjà comptée, on ne lève pas d'erreur.
                return false;
            }

            $mois = $commande->getCreatedAt()
                ? $commande->getCreatedAt()->format('Y-m')
                : date('Y-m');

            $stats = $db->selectCollection('statistiques_menus');
            $stats->updateOne(
                [
                    'menu_id' => $commande->getMenu()->getId(),
                    'annee_mois' => $mois,
                ],
                [
                    '$inc' => [
                        'nb_commandes' => 1,
                        'chiffre_affaires' => $commande->getTotalPrice(),
                    ],
                    '$set' => [
                        'menu_titre' => $commande->getMenu()->getTitle(),
                        'dernier_statut' => $commande->getStatus(),
                        'derive_de' => 'MySQL (vite_gourmand)',
                    ],
                ],
                ['upsert' => true]
            );

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Statistiques par menu, prêtes pour un graphique administrateur.
     *
     * @return array<int, array{menu_id: int, menu_titre: string, annee_mois: string, nb_commandes: int, chiffre_affaires: float}>
     */
    public function statistiquesParMenu(?string $anneeMois = null): array
    {
        if (!$this->client) {
            return [];
        }

        $filtre = [];
        if ($anneeMois !== null && $anneeMois !== '') {
            $filtre['annee_mois'] = $anneeMois;
        }

        try {
            $stats = $this->client
                ->selectDatabase('vite_gourmand')
                ->selectCollection('statistiques_menus')
                ->find($filtre, [
                    'sort' => ['annee_mois' => -1, 'menu_id' => 1],
                ]);

            $resultats = [];
            foreach ($stats as $doc) {
                $resultats[] = [
                    'menu_id' => (int) $doc['menu_id'],
                    'menu_titre' => (string) ($doc['menu_titre'] ?? ''),
                    'annee_mois' => (string) $doc['annee_mois'],
                    'nb_commandes' => (int) $doc['nb_commandes'],
                    'chiffre_affaires' => (float) $doc['chiffre_affaires'],
                ];
            }

            return $resultats;
        } catch (\Throwable) {
            return [];
        }
    }
}
