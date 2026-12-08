<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\CompanyRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller
{
    public function index(CurrentCompany $current): Response
    {
        return Inertia::render('members/Index', [
            'members' => $current->get()->users()->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->pivot->role,
            ]),
            'roles' => collect(CompanyRole::cases())->map(fn ($r) => ['value' => $r->value, 'label' => $r->label()]),
        ]);
    }

    public function store(Request $request, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('manage-company');
        $data = $request->validate([
            'email' => ['required', 'email', Rule::exists('users', 'email')],
            'role' => ['required', Rule::enum(CompanyRole::class)],
        ], ['email.exists' => 'Nenhum usuário com este e-mail. Peça para a pessoa criar a conta primeiro.']);

        $user = User::where('email', $data['email'])->firstOrFail();
        $current->get()->users()->syncWithoutDetaching([$user->id => ['role' => $data['role']]]);
        AuditLog::record('member.added', $user, ['role' => $data['role']]);

        return back();
    }

    public function update(Request $request, CurrentCompany $current, User $user): RedirectResponse
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['role' => ['required', Rule::enum(CompanyRole::class)]]);

        $this->guardLastOwner($current, $user, $data['role']);
        $current->get()->users()->updateExistingPivot($user->id, ['role' => $data['role']]);
        AuditLog::record('member.role_changed', $user, ['role' => $data['role']]);

        return back();
    }

    public function destroy(CurrentCompany $current, User $user): RedirectResponse
    {
        Gate::authorize('manage-company');
        $this->guardLastOwner($current, $user, null);

        $current->get()->users()->detach($user->id);
        if ($user->current_company_id === $current->id()) {
            $user->forceFill(['current_company_id' => null])->save();
        }
        AuditLog::record('member.removed', $user);

        return back();
    }

    private function guardLastOwner(CurrentCompany $current, User $user, ?string $newRole): void
    {
        $owners = $current->get()->users()->wherePivot('role', CompanyRole::Owner->value)->pluck('users.id');

        if ($owners->count() === 1 && $owners->first() === $user->id && $newRole !== CompanyRole::Owner->value) {
            abort(422, 'A empresa precisa de ao menos um proprietário.');
        }
    }
}
