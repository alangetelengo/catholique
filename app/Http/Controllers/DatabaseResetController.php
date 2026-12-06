<?php

namespace App\Http\Controllers;

use App\Helpers\FlashAlert;
use App\Http\Requests\ResetOperationalDataRequest;
use App\Models\Paroisse;
use App\Services\DatabaseResetService;
use App\Traits\LogsErrors;
use Illuminate\Http\RedirectResponse;
use Throwable;

class DatabaseResetController extends Controller
{
    use LogsErrors;

    public function __construct(
        protected DatabaseResetService $databaseResetService
    ) {}

    public function store(ResetOperationalDataRequest $request): RedirectResponse
    {
        $paroisseId = $request->filled('paroisse_id') ? $request->integer('paroisse_id') : null;

        try {
            $counts = $this->databaseResetService->resetOperationalData(
                $paroisseId,
                $request->user()?->id
            );

            $total = array_sum($counts);
            $scope = $paroisseId
                ? 'la paroisse « '.(Paroisse::query()->find($paroisseId)?->nom ?? '#'.$paroisseId).' »'
                : 'toutes les paroisses';

            FlashAlert::success(sprintf(
                'Écritures métier vidées pour %s (%s élément(s) supprimé(s)). Les utilisateurs, rôles, caisses et référentiels ont été conservés.',
                $scope,
                number_format($total, 0, ',', ' ')
            ));
        } catch (Throwable $e) {
            $this->logError($e, 'Erreur lors de la réinitialisation des écritures métier');
            FlashAlert::error('La réinitialisation a échoué. Les données n\'ont pas été modifiées.');
        }

        return redirect()->route('application-configuration.index', ['tab' => 'maintenance']);
    }
}
