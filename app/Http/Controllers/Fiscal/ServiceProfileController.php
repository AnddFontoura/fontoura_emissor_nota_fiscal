<?php

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Controller;
use App\Models\ServiceProfile;
use App\Sources\SisbrasfuteDatabaseDriver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ServiceProfileController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('service-profiles/Index', [
            'profiles' => ServiceProfile::query()->orderByDesc('is_default')->orderBy('name')->get(),
            'revenueTypes' => $this->types(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-company');
        $this->save(new ServiceProfile, $request);

        return back();
    }

    public function update(Request $request, ServiceProfile $serviceProfile): RedirectResponse
    {
        Gate::authorize('manage-company');
        $this->save($serviceProfile, $request);

        return back();
    }

    public function destroy(ServiceProfile $serviceProfile): RedirectResponse
    {
        Gate::authorize('manage-company');
        $serviceProfile->delete();

        return back();
    }

    private function save(ServiceProfile $profile, Request $request): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'national_tax_code' => ['required', 'digits:6'],
            'municipal_tax_code' => ['nullable', 'digits:3'],
            'nbs_code' => ['nullable', 'digits:9'],
            'description_template' => ['required', 'string', 'max:2000'],
            'iss_rate' => ['required', 'numeric', 'between:0,5'],
            'iss_withheld' => ['boolean'],
            'revenue_types' => ['nullable', 'array'],
            'revenue_types.*' => ['string', 'in:'.implode(',', array_keys($this->types()))],
            'is_default' => ['boolean'],
        ]);
        $data['revenue_types'] = ($data['revenue_types'] ?? []) ?: null;

        DB::transaction(function () use ($profile, $data) {
            if (! empty($data['is_default'])) {
                ServiceProfile::query()->whereKeyNot($profile->id ?? 0)->update(['is_default' => false]);
            }
            $profile->fill($data)->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perfil de serviço salvo.']);
    }

    private function types(): array
    {
        return SisbrasfuteDatabaseDriver::TYPES;
    }
}
