<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:audit-donnees', description: 'Mesure la couverture des scrutins et des votes importés.')]
final class AuditDonneesCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Couverture des données');
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT chambre, COUNT(*) AS scrutins, MIN(date_scrutin) AS premier,
                   MAX(date_scrutin) AS dernier, MAX(importe_at) AS dernier_import,
                   SUM(CASE WHEN vulgarisation IS NOT NULL THEN 1 ELSE 0 END) AS resumes,
                   SUM(CASE WHEN pour_officiel IS NOT NULL AND contre_officiel IS NOT NULL AND abstentions_officielles IS NOT NULL THEN 1 ELSE 0 END) AS decomptes_officiels
            FROM texte GROUP BY chambre ORDER BY chambre
            SQL);
        $io->table(['Chambre', 'Scrutins', 'Premier', 'Dernier', 'Dernier import connu', 'Résumés', 'Décomptes officiels'], $rows);

        $votes = $this->connection->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) AS total, SUM(CASE WHEN groupe_politique_id IS NULL THEN 1 ELSE 0 END) AS sans_groupe
            FROM vote
            SQL);
        $io->text(sprintf('Votes enregistrés : %d ; sans groupe associé : %d.', $votes['total'] ?? 0, $votes['sans_groupe'] ?? 0));
        $io->note('Les dates couvrent les scrutins présents en base, pas nécessairement tous les scrutins publiés. Les dates d’import antérieures à ce suivi sont inconnues.');

        return Command::SUCCESS;
    }
}
