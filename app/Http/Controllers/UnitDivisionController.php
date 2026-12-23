<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Requests\StoreUnitDivisionRequest;
use App\Http\Requests\UpdateUnitDivisionRequest;
use App\Models\Unit;
use App\Models\UnitDivision;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * H-18 Bidang PIC (US-35, US-36): bidang setiap unit dan pemegangnya, diatur Kepala SPI.
 */
class UnitDivisionController extends Controller
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function index(): Response
    {
        Gate::authorize('manage', UnitDivision::class);

        $units = Unit::query()
            ->with([
                'divisions' => fn (HasMany $divisions) => $divisions->orderByDesc('is_head')->orderBy('id'),
                'divisions.users' => fn (BelongsToMany $users) => $users->orderBy('name'),
                'picUsers' => fn (HasMany $users) => $users->orderBy('name'),
                'picUsers.divisions',
            ])
            ->orderBy('id')
            ->get();

        return Inertia::render('BidangPic/Index', [
            'units' => $units->map(fn (Unit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'has_head' => $unit->divisions->contains(fn (UnitDivision $division): bool => $division->is_head && $division->users->isNotEmpty()),
                'divisions' => $unit->divisions->map(fn (UnitDivision $division): array => [
                    ...$division->only(['id', 'name', 'is_head', 'is_active']),
                    'holders' => $division->users->map(fn (User $user): array => $user->only(['id', 'name', 'email'])),
                ]),
                'pics' => $unit->picUsers->map(fn (User $user): array => [
                    ...$user->only(['id', 'name', 'email']),
                    'has_active_division' => $user->divisions->contains('is_active', true),
                ]),
            ]),
        ]);
    }

    public function store(StoreUnitDivisionRequest $request): RedirectResponse
    {
        $division = DB::transaction(function () use ($request): UnitDivision {
            $division = Unit::query()->findOrFail($request->integer('unit_id'))->divisions()->create(['name' => $request->validated('name')]);
            $this->record(AuditAction::DivisionCreated, $division);

            return $division;
        });

        Inertia::flash('success', "Bidang {$division->name} ditambahkan di {$division->unit->name}.");

        return redirect()->route('bidang-pic.index');
    }

    public function update(UpdateUnitDivisionRequest $request, UnitDivision $division): RedirectResponse
    {
        DB::transaction(function () use ($request, $division): void {
            $previousName = $division->name;
            $division->update($request->validated());

            if ($division->wasChanged('name')) {
                $this->record(AuditAction::DivisionRenamed, $division, ['from' => $previousName, 'to' => $division->name]);
            }

            if ($division->wasChanged('is_active')) {
                $this->record($division->is_active ? AuditAction::DivisionActivated : AuditAction::DivisionDeactivated, $division, ['holder_count' => $division->users()->count()]);
            }
        });

        Inertia::flash('success', "Perubahan bidang {$division->name} disimpan.");

        return redirect()->route('bidang-pic.index');
    }

    public function destroy(UnitDivision $division): RedirectResponse
    {
        Gate::authorize('manage', UnitDivision::class);

        DB::transaction(function () use ($division): void {
            // Barisnya dikunci agar pemegang yang ditambahkan bersamaan tidak ikut terhapus tanpa tercatat.
            $refusal = match (true) {
                UnitDivision::query()->lockForUpdate()->findOrFail($division->id)->is_head => 'Bidang kepala unit tidak bisa dihapus.',
                DB::table('document_request_division')->where('unit_division_id', $division->id)->exists() => 'Bidang ini sudah dipakai permintaan dokumen, jadi tidak bisa dihapus. Nonaktifkan bidangnya bila tidak dipakai lagi.',
                $division->users()->exists() => 'Bidang ini masih punya pemegang. Lepas semua pemegangnya dulu.',
                default => null,
            };

            if ($refusal !== null) {
                throw ValidationException::withMessages(['division' => $refusal]);
            }

            $this->record(AuditAction::DivisionDeleted, $division);
            $division->delete();
        });

        Inertia::flash('success', "Bidang {$division->name} dihapus dari {$division->unit->name}.");

        return redirect()->route('bidang-pic.index');
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function record(AuditAction $action, UnitDivision $division, array $properties = []): void
    {
        $this->auditLogger->record($action, $division, ['name' => $division->name, 'unit' => $division->unit->code, ...$properties]);
    }
}
