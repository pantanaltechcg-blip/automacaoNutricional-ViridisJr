<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\RegulatoryBaseSeederService;
use Illuminate\Console\Command;

class SeedRegulatoryBase extends Command
{
    protected $signature = 'nutrition:seed-regulatory-base {--without-supplementary-nutrients : Não cria nutrientes complementares (Açúcares totais e Gorduras trans)}';

    protected $description = 'Carrega os perfis regulatórios oficiais ANVISA (RDC 429/2020 e IN 75/2020) e nutrientes complementares obrigatórios.';

    public function handle(RegulatoryBaseSeederService $seeder): int
    {
        $result = $seeder->seed(
            includeSupplementaryNutrients: ! (bool) $this->option('without-supplementary-nutrients'),
        );

        $this->info('Base regulatória ANVISA (RDC 429/2020 + IN 75/2020) sincronizada com sucesso.');
        $this->line("Nutrientes complementares criados: {$result['nutrients_created']}");
        $this->line("Perfil regulatório ID: {$result['regulatory_profile_id']}");
        $this->line("Perfil de declaração ID: {$result['regulatory_declaration_profile_id']}");

        return self::SUCCESS;
    }
}
