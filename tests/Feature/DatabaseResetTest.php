<?php

namespace Tests\Feature;

use App\Models\Caisse;
use App\Models\CaisseMouvement;
use App\Models\Expense;
use App\Models\ExpenseType;
use App\Models\Paroisse;
use App\Models\Revenue;
use App\Models\RevenueCategory;
use App\Models\RevenueType;
use App\Models\User;
use App\Services\CaisseService;
use App\Services\DatabaseResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DatabaseResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_see_maintenance_tab(): void
    {
        $this->actingAs($this->makeSuperAdmin());

        $this->get(route('application-configuration.index', ['tab' => 'maintenance']))
            ->assertOk()
            ->assertSee('Vider les écritures métier', false)
            ->assertSee('VIDER', false)
            ->assertSee('type="submit"', false)
            ->assertSee('adventiste-btn-danger', false);
    }

    public function test_regular_user_cannot_open_maintenance_tab(): void
    {
        $paroisse = Paroisse::query()->create([
            'nom' => 'Saint Esprit',
            'code_paroisse' => 'SE-RESET-FORBID',
        ]);
        $user = User::factory()->create(['paroisse_id' => $paroisse->id]);

        $this->actingAs($user)
            ->get(route('application-configuration.index', ['tab' => 'maintenance']))
            ->assertForbidden();
    }

    public function test_regular_user_cannot_reset_operational_data(): void
    {
        $paroisse = Paroisse::query()->create([
            'nom' => 'Saint Esprit',
            'code_paroisse' => 'SE-RESET-POST',
        ]);
        $user = User::factory()->create(['paroisse_id' => $paroisse->id]);

        $this->actingAs($user)
            ->post(route('application-configuration.reset-data'), [
                'password' => 'password',
                'confirmation' => DatabaseResetService::CONFIRMATION_PHRASE,
            ])
            ->assertForbidden();
    }

    public function test_reset_requires_current_password_and_confirmation_phrase(): void
    {
        $this->actingAs($this->makeSuperAdmin());

        $this->from(route('application-configuration.index', ['tab' => 'maintenance']))
            ->post(route('application-configuration.reset-data'), [
                'password' => 'wrong-password',
                'confirmation' => 'VIDER',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('password');

        $this->from(route('application-configuration.index', ['tab' => 'maintenance']))
            ->post(route('application-configuration.reset-data'), [
                'password' => 'password',
                'confirmation' => 'NON',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('confirmation');
    }

    public function test_validation_error_keeps_selected_paroisse(): void
    {
        $user = $this->makeSuperAdmin();
        $paroisse = Paroisse::query()->create([
            'nom' => 'Sainte Anne',
            'code_paroisse' => 'SA-RESET-OLD',
        ]);

        $this->actingAs($user)
            ->from(route('application-configuration.index', ['tab' => 'maintenance']))
            ->post(route('application-configuration.reset-data'), [
                'paroisse_id' => $paroisse->id,
                'password' => 'wrong-password',
                'confirmation' => DatabaseResetService::CONFIRMATION_PHRASE,
            ])
            ->assertRedirect(route('application-configuration.index', ['tab' => 'maintenance']))
            ->assertSessionHasErrors('password');

        $html = $this->actingAs($user)
            ->get(route('application-configuration.index', ['tab' => 'maintenance']))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<option[^>]*value="'.$paroisse->id.'"[^>]*\bselected\b/i',
            $html
        );
    }

    public function test_super_admin_can_reset_operational_data_and_keep_referentials(): void
    {
        $user = $this->makeSuperAdmin();
        $paroisse = Paroisse::query()->create([
            'nom' => 'Saint Esprit',
            'code_paroisse' => 'SE-RESET-OK',
        ]);
        $user->update(['paroisse_id' => $paroisse->id]);

        $this->seedFinance($paroisse, $user);

        $tresorerie = Caisse::query()
            ->where('paroisse_id', $paroisse->id)
            ->where('code', Caisse::CODE_TRESORERIE)
            ->firstOrFail();
        $caisseCount = Caisse::query()->where('paroisse_id', $paroisse->id)->count();

        $this->actingAs($user)
            ->post(route('application-configuration.reset-data'), [
                'password' => 'password',
                'confirmation' => DatabaseResetService::CONFIRMATION_PHRASE,
            ])
            ->assertRedirect(route('application-configuration.index', ['tab' => 'maintenance']));

        $this->assertSame(0, Revenue::withTrashed()->count());
        $this->assertSame(0, Expense::withTrashed()->count());
        $this->assertSame(0, CaisseMouvement::query()->count());
        $this->assertSame($caisseCount, Caisse::query()->where('paroisse_id', $paroisse->id)->count());
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertSame(0.0, app(CaisseService::class)->getSolde($tresorerie->fresh()));
    }

    public function test_reset_can_be_limited_to_one_paroisse(): void
    {
        $user = $this->makeSuperAdmin();
        $paroisseA = Paroisse::query()->create([
            'nom' => 'Saint Esprit',
            'code_paroisse' => 'SE-RESET-A',
        ]);
        $paroisseB = Paroisse::query()->create([
            'nom' => 'Sainte Anne',
            'code_paroisse' => 'SE-RESET-B',
        ]);

        $this->seedFinance($paroisseA, $user);
        $this->seedFinance($paroisseB, $user);

        $this->actingAs($user)
            ->post(route('application-configuration.reset-data'), [
                'paroisse_id' => $paroisseA->id,
                'password' => 'password',
                'confirmation' => DatabaseResetService::CONFIRMATION_PHRASE,
            ])
            ->assertRedirect(route('application-configuration.index', ['tab' => 'maintenance']));

        $this->assertSame(0, Revenue::withTrashed()->where('paroisse_id', $paroisseA->id)->count());
        $this->assertSame(1, Revenue::withTrashed()->where('paroisse_id', $paroisseB->id)->count());
        $this->assertSame(0, CaisseMouvement::query()->where('paroisse_id', $paroisseA->id)->count());
        $this->assertGreaterThan(0, CaisseMouvement::query()->where('paroisse_id', $paroisseB->id)->count());
    }

    private function makeSuperAdmin(): User
    {
        Role::findOrCreate('super_admin', 'web');
        $user = User::factory()->create(['paroisse_id' => null]);
        $user->assignRole('super_admin');

        return $user;
    }

    private function seedFinance(Paroisse $paroisse, User $user): void
    {
        $banque = RevenueCategory::query()->create([
            'paroisse_id' => $paroisse->id,
            'code' => 'banque-'.$paroisse->id,
            'nom' => 'BANQUE',
            'actif' => true,
            'ordre' => 0,
        ]);
        $type = RevenueType::query()->create([
            'paroisse_id' => $paroisse->id,
            'revenue_category_id' => $banque->id,
            'code' => 'revenu_principal',
            'nom' => 'Revenu principal',
            'actif' => true,
            'ordre' => 1,
        ]);

        $revenue = Revenue::query()->create([
            'paroisse_id' => $paroisse->id,
            'revenue_category_id' => $banque->id,
            'revenue_type_id' => $type->id,
            'date_recette' => '2026-08-10',
            'montant' => 100000,
            'methode_paiement' => 'virement',
            'statut' => 'valide',
            'created_by' => $user->id,
        ]);

        $tresorerie = Caisse::query()
            ->where('paroisse_id', $paroisse->id)
            ->where('code', Caisse::CODE_TRESORERIE)
            ->firstOrFail();

        CaisseMouvement::query()->create([
            'paroisse_id' => $paroisse->id,
            'caisse_id' => $tresorerie->id,
            'type' => CaisseMouvement::TYPE_CREDIT_RECETTE,
            'sens' => CaisseMouvement::SENS_CREDIT,
            'montant' => 100000,
            'date_mouvement' => '2026-08-10',
            'libelle' => 'Crédit banque',
            'revenue_id' => $revenue->id,
            'created_by' => $user->id,
        ]);

        $expenseType = ExpenseType::query()->where('code', 'autre')->first()
            ?? ExpenseType::query()->create([
                'code' => 'autre',
                'nom' => 'Autre',
                'actif' => true,
                'ordre' => 99,
            ]);

        $expense = Expense::query()->create([
            'paroisse_id' => $paroisse->id,
            'expense_type_id' => $expenseType->id,
            'date_depense' => '2026-08-12',
            'montant' => 10000,
            'libelle' => 'Dépense test',
            'statut' => 'valide',
            'methode_paiement' => 'especes',
            'created_by' => $user->id,
        ]);

        $expense->fundingSources()->create([
            'caisse_id' => $tresorerie->id,
            'montant_alloue' => 10000,
        ]);
    }
}
