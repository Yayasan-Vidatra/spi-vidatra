<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUnitDivisionHolderRequest;
use App\Models\UnitDivision;
use App\Models\User;
use App\Services\DivisionHolders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Menambah dan melepas pemegang bidang di H-18 (US-35).
 */
class UnitDivisionHolderController extends Controller
{
    public function __construct(private DivisionHolders $divisionHolders) {}

    public function store(StoreUnitDivisionHolderRequest $request, UnitDivision $division): RedirectResponse
    {
        $user = User::query()->findOrFail($request->integer('user_id'));
        $this->divisionHolders->add($division, $user);

        Inertia::flash('success', "{$user->name} sekarang memegang bidang {$division->name}.");

        return redirect()->route('bidang-pic.index');
    }

    public function destroy(UnitDivision $division, User $user): RedirectResponse
    {
        Gate::authorize('manage', UnitDivision::class);

        $this->divisionHolders->remove($division, $user);

        Inertia::flash('success', "{$user->name} dilepas dari bidang {$division->name}.");

        return redirect()->route('bidang-pic.index');
    }
}
