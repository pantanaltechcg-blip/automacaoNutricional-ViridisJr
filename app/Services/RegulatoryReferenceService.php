<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\NutritionCalculation;
use App\Models\PortionAuthorization;
use App\Models\RegulatoryDeclarationProfile;
use App\Models\RegulatoryEnergyApplicability;
use App\Models\RegulatoryProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegulatoryReferenceService
{
    public function __construct(
        private ServingRegulatoryGateService $servingGates,
        private DeclaredValuesRegulatoryGateService $declarationGates,
    ) {}

    /**
     * Lista pares autorizados de perfil regulatório (porção/%VD) e perfil de declaração.
     *
     * @return list<array{
     *   regulatory_profile: array{
     *     id: int,
     *     code: string,
     *     version: string,
     *     title: string,
     *     normative_source: string,
     *     normative_version: string,
     *     energy_components: list<array{id: int, ene_code: string, component_name: string, map_code: ?string, factor: string, default_status: string}>
     *   },
     *   declaration_profile: array{
     *     id: int,
     *     code: string,
     *     version: string,
     *     title: string
     *   }
     * }>
     */
    public function listAvailableReferences(): array
    {
        $profiles = RegulatoryProfile::query()
            ->where('technical_status', 'AUTHORIZED')
            ->with(['energyComponents.mapping'])
            ->orderByDesc('id')
            ->get()
            ->filter(fn (RegulatoryProfile $p): bool => $this->servingGates->profileAuthorized($p));

        $declarationProfiles = RegulatoryDeclarationProfile::query()
            ->where('technical_status', 'AUTHORIZED')
            ->whereNull('scope_recipe_id')
            ->whereNull('scope_nutrition_calculation_id')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (RegulatoryDeclarationProfile $dp): bool => $this->declarationGates->profileAuthorized($dp));

        $pairs = [];

        foreach ($profiles as $profile) {
            /** @var ?RegulatoryDeclarationProfile $matchingDecl */
            $matchingDecl = $declarationProfiles->first(static fn (RegulatoryDeclarationProfile $dp): bool => $dp->regulatory_profile_code === $profile->code
                && $dp->regulatory_profile_version === $profile->version
                && $dp->normative_source === $profile->normative_source
                && $dp->normative_version === $profile->normative_version);

            if (! $matchingDecl instanceof RegulatoryDeclarationProfile) {
                continue;
            }

            $energyComponents = $profile->energyComponents
                ->sortBy('ene_code')
                ->values()
                ->map(static function ($component): array {
                    $num = (string) $component->factor_numerator;
                    $den = (string) $component->factor_denominator;
                    $factor = $den === '1' ? $num : "{$num}/{$den}";

                    return [
                        'id' => (int) $component->id,
                        'ene_code' => $component->ene_code,
                        'component_name' => $component->component_name,
                        'map_code' => $component->mapping?->map_code,
                        'factor' => "{$factor} {$component->factor_output_unit}/{$component->factor_input_unit}",
                        'default_status' => $component->ene_code === 'ENE-004' ? 'NOT_APPLICABLE' : 'APPLICABLE',
                    ];
                })
                ->all();

            $pairs[] = [
                'regulatory_profile' => [
                    'id' => (int) $profile->id,
                    'code' => $profile->code,
                    'version' => $profile->version,
                    'title' => $profile->title,
                    'normative_source' => $profile->normative_source,
                    'normative_version' => $profile->normative_version,
                    'energy_components' => $energyComponents,
                ],
                'declaration_profile' => [
                    'id' => (int) $matchingDecl->id,
                    'code' => $matchingDecl->code,
                    'version' => $matchingDecl->version,
                    'title' => $matchingDecl->title,
                ],
            ];
        }

        return $pairs;
    }

    /**
     * Registra autorização técnica de porção e aplicabilidade energética para uma execução 003.
     *
     * @param  array{
     *   regulatory_profile_id: int,
     *   portion_value: string,
     *   portion_unit: string,
     *   household_measure_mode: string,
     *   household_measure?: ?string,
     *   justification?: ?string,
     *   reference_code: string,
     *   reference_version: string,
     *   reference_source: string,
     *   validated_by: string,
     *   validated_on?: ?string,
     *   energy_applicabilities?: array<string, array{status: string, justification?: ?string}>
     * }  $input
     * @return array{portion_authorization: PortionAuthorization, energy_applicabilities_count: int}
     */
    public function authorizePortionAndEnergy(NutritionCalculation $calculation, array $input): array
    {
        return DB::transaction(function () use ($calculation, $input): array {
            $source = NutritionCalculation::query()->findOrFail($calculation->getKey());

            if ($source->yield_unit !== $input['portion_unit']) {
                throw ValidationException::withMessages([
                    'portion_unit' => "A unidade da porção ({$input['portion_unit']}) deve coincidir com a unidade do rendimento da receita ({$source->yield_unit}).",
                ]);
            }

            /** @var RegulatoryProfile $profile */
            $profile = RegulatoryProfile::query()
                ->with(['energyComponents.mapping'])
                ->findOrFail($input['regulatory_profile_id']);

            if (! $this->servingGates->profileAuthorized($profile)) {
                throw ValidationException::withMessages([
                    'regulatory_profile_id' => 'O perfil regulatório selecionado não está tecnicamente autorizado.',
                ]);
            }

            $refCode = trim($input['reference_code']);
            $refVersion = trim($input['reference_version']);
            $refSource = trim($input['reference_source']);
            $validatedBy = trim($input['validated_by']);
            $validatedOn = isset($input['validated_on']) && trim((string) $input['validated_on']) !== ''
                ? trim((string) $input['validated_on'])
                : now()->toDateString();

            $mode = $input['household_measure_mode'];
            $householdMeasure = $mode === 'PROVIDED' ? trim((string) ($input['household_measure'] ?? '')) : null;
            $justification = $mode === 'PROVIDED' ? null : trim((string) ($input['justification'] ?? ''));

            $portionScope = "nutrition-calculation:{$source->id}/portion:{$refCode}@{$refVersion}";

            /** @var PortionAuthorization $authorization */
            $authorization = PortionAuthorization::query()->create([
                'nutrition_calculation_id' => $source->id,
                'reference_code' => $refCode,
                'reference_version' => $refVersion,
                'reference_source' => $refSource,
                'technical_status' => 'AUTHORIZED',
                'portion_value' => $input['portion_value'],
                'portion_unit' => $input['portion_unit'],
                'household_measure_mode' => $mode,
                'household_measure' => $householdMeasure,
                'justification' => $justification,
                'evidence_reference' => "AUTH-PORT-{$source->id}-{$refCode}",
                'evidence_source' => $refSource,
                'evidence_version' => $refVersion,
                'evidence_scope' => $portionScope,
                'evidence_kind' => 'DOCUMENTED',
                'validated_by' => $validatedBy,
                'validated_on' => $validatedOn,
            ]);

            $customApps = $input['energy_applicabilities'] ?? [];
            $count = 0;

            foreach ($profile->energyComponents as $component) {
                $eneCode = $component->ene_code;
                $mapCode = $component->mapping?->map_code ?? 'missing';
                $eneScope = "profile:{$profile->code}@{$profile->version}/ene:{$eneCode}/map:{$mapCode}";
                $appScope = "nutrition-calculation:{$source->id}/{$eneScope}";

                $defaultStatus = $eneCode === 'ENE-004' ? 'NOT_APPLICABLE' : 'APPLICABLE';
                $entry = $customApps[$eneCode] ?? null;
                $status = is_array($entry) && isset($entry['status']) ? (string) $entry['status'] : $defaultStatus;
                $appJustification = null;

                if ($status === 'NOT_APPLICABLE') {
                    $providedJust = is_array($entry) ? trim((string) ($entry['justification'] ?? '')) : '';
                    $appJustification = $providedJust !== ''
                        ? $providedJust
                        : 'Carboidrato total da base TACO já inclui a fração de fibra alimentar; fibra marcada como não aplicável para evitar dupla contagem energética.';
                }

                RegulatoryEnergyApplicability::query()->updateOrCreate(
                    [
                        'nutrition_calculation_id' => $source->id,
                        'profile_id' => $profile->id,
                        'energy_component_id' => $component->id,
                    ],
                    [
                        'status' => $status,
                        'justification' => $appJustification,
                        'source_reference' => $refSource,
                        'evidence_reference' => "AUTH-ENE-{$source->id}-{$eneCode}",
                        'evidence_source' => $refSource,
                        'evidence_version' => $profile->version,
                        'evidence_scope' => $appScope,
                        'evidence_kind' => 'DOCUMENTED',
                        'validated_by' => $validatedBy,
                        'validated_on' => $validatedOn,
                    ],
                );
                $count++;
            }

            return [
                'portion_authorization' => $authorization,
                'energy_applicabilities_count' => $count,
            ];
        });
    }
}
