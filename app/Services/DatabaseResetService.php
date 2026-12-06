<?php

namespace App\Services;

use App\Models\Caisse;
use App\Models\CaisseMouvement;
use App\Models\Event;
use App\Models\Expense;
use App\Models\ExpenseFundingSource;
use App\Models\FinancialReport;
use App\Models\Group;
use App\Models\InventaireMagasin;
use App\Models\InventairePatrimoine;
use App\Models\Inventory;
use App\Models\Member;
use App\Models\Paroisse;
use App\Models\Revenue;
use App\Models\RevenueCategory;
use App\Models\RevenueType;
use App\Models\Sacrament;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DatabaseResetService
{
    public const CONFIRMATION_PHRASE = 'VIDER';

    /**
     * @return array<string, int>
     */
    public function preview(?int $paroisseId = null): array
    {
        return $this->counts($paroisseId);
    }

    /**
     * @return array<string, int>
     */
    public function resetOperationalData(?int $paroisseId = null, ?int $userId = null): array
    {
        $before = $this->counts($paroisseId);

        DB::transaction(function () use ($paroisseId): void {
            $this->purge($paroisseId);
        });

        Log::warning('Réinitialisation des écritures métier', [
            'paroisse_id' => $paroisseId,
            'user_id' => $userId,
            'counts' => $before,
        ]);

        return $before;
    }

    /**
     * @return array<string, int>
     */
    private function counts(?int $paroisseId): array
    {
        $expenseIds = $this->expenseIds($paroisseId);

        return [
            'revenues' => $this->scoped(Revenue::withTrashed(), $paroisseId)->count(),
            'expenses' => $expenseIds->count(),
            'expense_funding_sources' => ExpenseFundingSource::query()->whereIn('expense_id', $expenseIds)->count(),
            'caisse_mouvements' => $this->scoped(CaisseMouvement::query(), $paroisseId)->count(),
            'financial_reports' => $this->scoped(FinancialReport::withTrashed(), $paroisseId)->count(),
            'events' => $this->scoped(Event::query(), $paroisseId)->count(),
            'groups' => $this->scoped(Group::query(), $paroisseId)->count(),
            'sacraments' => $this->scoped(Sacrament::query(), $paroisseId)->count(),
            'members' => $this->scoped(Member::query(), $paroisseId)->count(),
            'inventories' => $this->scoped(Inventory::withTrashed(), $paroisseId)->count(),
            'inventaire_magasin' => $this->scoped(InventaireMagasin::query(), $paroisseId)->count(),
            'inventaire_patrimoine' => $this->scoped(InventairePatrimoine::query(), $paroisseId)->count(),
        ];
    }

    private function purge(?int $paroisseId): void
    {
        $expenseIds = $this->expenseIds($paroisseId);
        $eventIds = $this->scoped(Event::query(), $paroisseId)->pluck('id');
        $groupIds = $this->scoped(Group::query(), $paroisseId)->pluck('id');
        $memberIds = $this->scoped(Member::query(), $paroisseId)->pluck('id');

        $this->scoped(CaisseMouvement::query(), $paroisseId)->update(['contrepartie_mouvement_id' => null]);
        $this->scoped(CaisseMouvement::query(), $paroisseId)->delete();

        ExpenseFundingSource::query()->whereIn('expense_id', $expenseIds)->delete();
        $this->scoped(Expense::withTrashed(), $paroisseId)->forceDelete();
        $this->scoped(Revenue::withTrashed(), $paroisseId)->forceDelete();
        $this->scoped(FinancialReport::withTrashed(), $paroisseId)->forceDelete();

        Event::query()->whereIn('id', $eventIds)->get()->each(function (Event $event): void {
            $event->participants()->detach();
            $event->delete();
        });

        Group::query()->whereIn('id', $groupIds)->get()->each(function (Group $group): void {
            $group->membres()->detach();
            $group->delete();
        });

        $this->scoped(Sacrament::query(), $paroisseId)->delete();
        $this->scoped(Inventory::withTrashed(), $paroisseId)->forceDelete();
        $this->scoped(InventaireMagasin::query(), $paroisseId)->delete();
        $this->scoped(InventairePatrimoine::query(), $paroisseId)->delete();

        if (Schema::hasTable('baptisms') && $memberIds->isNotEmpty()) {
            DB::table('baptisms')->whereIn('membre_id', $memberIds)->delete();
        }

        if ($paroisseId) {
            Paroisse::query()->where('id', $paroisseId)->update(['cure_id' => null]);
        } else {
            Paroisse::query()->update(['cure_id' => null]);
        }

        $this->scoped(Member::query(), $paroisseId)->delete();
    }

    /**
     * @return Collection<int, int>
     */
    private function expenseIds(?int $paroisseId): Collection
    {
        return $this->scoped(Expense::withTrashed(), $paroisseId)->pluck('id');
    }

    private function scoped(Builder $query, ?int $paroisseId): Builder
    {
        if ($paroisseId) {
            $query->where('paroisse_id', $paroisseId);
        }

        return $query;
    }

    /**
     * @return array{caisses: int, users: int, revenue_categories: int, revenue_types: int}
     */
    public function retainedCounts(?int $paroisseId = null): array
    {
        return [
            'caisses' => $this->scoped(Caisse::query(), $paroisseId)->count(),
            'users' => User::query()
                ->when($paroisseId, fn (Builder $query) => $query->where('paroisse_id', $paroisseId))
                ->count(),
            'revenue_categories' => $this->scoped(RevenueCategory::query(), $paroisseId)->count(),
            'revenue_types' => $this->scoped(RevenueType::query(), $paroisseId)->count(),
        ];
    }
}
