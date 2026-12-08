<?php

namespace Tests\Feature\Fiscal;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FiscalFixtures;
use Tests\TestCase;

/** Garante que todas as telas renderizam com a empresa configurada. */
class PagesRenderTest extends TestCase
{
    use FiscalFixtures, RefreshDatabase;

    public function test_all_pages_render(): void
    {
        $user = User::factory()->create();
        $company = $this->makeCompany($user);
        $this->withCertificate($company);
        $this->makeProfile($company);

        foreach (['/dashboard', '/companies', '/companies/create', '/company', '/members', '/certificates', '/service-profiles',
            '/sources', '/sources/create', '/revenue', '/invoices', '/taxes', '/taxes/2026-11'] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }

        $this->actingAs($user)->post('/taxes', ['competence' => '2026-11'])->assertRedirect('/taxes/2026-11');
        $this->actingAs($user)->get('/taxes/2026-11')->assertOk()
            ->assertInertia(fn ($page) => $page->component('taxes/Show')->where('assessment.tax_base_cents', 0));
    }
}
