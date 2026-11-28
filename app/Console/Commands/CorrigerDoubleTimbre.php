<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Corrige les encaissements où le droit de timbre a été facturé deux fois.
 *
 * Un encaissement ne doit porter qu'un seul timbre de 100 F, même lorsqu'il
 * combine un dossier principal et un dossier lié (ex. Duplicata + Post).
 * Historiquement, les deux paiements recevaient le timbre par défaut (100 F),
 * d'où un total de 200 F.
 *
 * La correction conserve le timbre sur le paiement principal et le retire des
 * paiements liés. Le montant du paiement lié est diminué d'autant afin que
 * `montant - timbre` (la part réellement affectée aux services) reste
 * inchangée et que la ventilation déjà enregistrée reste cohérente.
 */
class CorrigerDoubleTimbre extends Command
{
    protected $signature = 'paiements:corriger-timbre
        {--dry-run : Simule sans écrire en base}
        {--dossier= : Ne traite qu\'un dossier principal (ID)}';

    protected $description = 'Corrige les paiements où le timbre de 100 F a été facturé deux fois (dossier principal + dossier lié)';

    private const TIMBRE_UNIQUE = 100;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $query = DB::table('dossiers')
            ->whereNotNull('id_dossier_lier')
            ->where('id_dossier_lier', '<>', 0)
            ->orderBy('id');

        if ($this->option('dossier')) {
            $query->where('id', (int) $this->option('dossier'));
        }

        $principaux = $query->get();

        if ($principaux->isEmpty()) {
            $this->info('Aucun dossier combiné à corriger.');
            return self::SUCCESS;
        }

        $this->info(sprintf(
            '%s : %d dossier(s) combiné(s) à analyser.',
            $dryRun ? 'SIMULATION' : 'CORRECTION',
            $principaux->count()
        ));

        $corriges = 0;
        $ignores = 0;

        foreach ($principaux as $principal) {
            $lier = DB::table('dossiers')->where('id', $principal->id_dossier_lier)->first();

            if (!$lier) {
                $this->line(sprintf(
                    'Dossier #%d %s : dossier lié #%d introuvable, ignoré.',
                    $principal->id,
                    $principal->num_chrono,
                    $principal->id_dossier_lier
                ));
                $ignores++;
                continue;
            }

            $paiements = DB::table('paiements')
                ->whereIn('id_dossier', [$principal->id, $lier->id])
                ->where(function ($q) {
                    $q->whereNull('paiements.statut')->orWhere('paiements.statut', '<>', 2);
                })
                ->orderByDesc('id')
                ->get();

            $totalTimbre = (float) $paiements->sum('timbre');

            if ($totalTimbre <= self::TIMBRE_UNIQUE) {
                $ignores++;
                continue;
            }

            $excedent = $totalTimbre - self::TIMBRE_UNIQUE;

            // On retire d'abord le timbre des paiements du dossier lié, puis,
            // si nécessaire, des paiements du dossier principal (en commençant
            // par les plus récents). Le paiement principal conserve ainsi son
            // timbre dans le cas normal.
            $ordonnes = $paiements
                ->filter(fn ($p) => (int) $p->id_dossier === (int) $lier->id)
                ->sortByDesc('id')
                ->concat(
                    $paiements
                        ->filter(fn ($p) => (int) $p->id_dossier === (int) $principal->id)
                        ->sortByDesc('id')
                )
                ->values();

            foreach ($ordonnes as $paiement) {
                if ($excedent <= 0) {
                    break;
                }

                $retirer = min((float) $paiement->timbre, $excedent);

                if ($retirer <= 0) {
                    continue;
                }

                $nouveauTimbre = (float) $paiement->timbre - $retirer;
                $nouveauMontant = max(0, (float) $paiement->montant - $retirer);

                $this->line(sprintf(
                    '%s Paiement #%d (dossier %s) : timbre %s -> %s, montant %s -> %s',
                    $dryRun ? '[simulation]' : '[correction]',
                    $paiement->id,
                    $paiement->id_dossier === $principal->id ? $principal->num_chrono : $lier->num_chrono,
                    $this->format($paiement->timbre),
                    $this->format($nouveauTimbre),
                    $this->format($paiement->montant),
                    $this->format($nouveauMontant)
                ));

                if (!$dryRun) {
                    DB::table('paiements')
                        ->where('id', $paiement->id)
                        ->update([
                            'timbre' => $nouveauTimbre,
                            'montant' => $nouveauMontant,
                            'updated_at' => now(),
                        ]);
                }

                $excedent -= $retirer;
            }

            if ($excedent > 0) {
                $this->warn(sprintf(
                    'Dossier #%d %s : %s F de timbre en trop n\'ont pas pu être retirés.',
                    $principal->id,
                    $principal->num_chrono,
                    $this->format($excedent)
                ));
            }

            $corriges++;
        }

        $this->info(sprintf(
            'Terminé : %d dossier(s) %s, %d ignoré(s).',
            $corriges,
            $dryRun ? 'simulé(s)' : 'corrigé(s)',
            $ignores
        ));

        return self::SUCCESS;
    }

    private function format($value): string
    {
        return number_format((float) $value, 0, ',', ' ');
    }
}
