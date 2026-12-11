<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Http\Controllers\Concerns\RedirectsOutsideInertia;
use App\Models\ConfidentialityStatement;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Persetujuan pernyataan kerahasiaan saat login pertama dan setiap ada versi baru dari H-13 (H-02, US-03, US-29).
 */
class ConfidentialityStatementController extends Controller
{
    use RedirectsOutsideInertia;

    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasAcceptedConfidentialityStatement()) {
            return redirect()->route('dasbor');
        }

        $statement = ConfidentialityStatement::current();

        abort_if($statement === null, 503, 'Pernyataan kerahasiaan belum tersedia.');

        return Inertia::render('Keamanan/PernyataanKerahasiaan', [
            'statement' => $statement->only(['id', 'body']),
            'isNewVersion' => $request->user()->confidentialityAcceptances()->exists(),
        ]);
    }

    public function store(Request $request, AuditLogger $auditLogger): SymfonyResponse
    {
        $user = $request->user();

        if ($user->hasAcceptedConfidentialityStatement()) {
            return redirect()->route('dasbor');
        }

        $statement = ConfidentialityStatement::current();

        abort_if($statement === null, 503, 'Pernyataan kerahasiaan belum tersedia.');

        $request->validate(
            [
                'statement_id' => ['required', 'integer', Rule::in([$statement->id])],
                'agreed' => ['accepted'],
            ],
            [
                'statement_id.*' => 'Teks pernyataan telah diperbarui. Silakan baca ulang sebelum menyetujui.',
                'agreed.accepted' => 'Centang kotak persetujuan untuk melanjutkan.',
            ],
        );

        DB::transaction(function () use ($user, $statement, $request, $auditLogger): void {
            $isNewVersion = $user->confidentialityAcceptances()->exists();

            $user->confidentialityAcceptances()->create([
                'confidentiality_statement_id' => $statement->id,
                'accepted_at' => now(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $auditLogger->record(AuditAction::ConfidentialityStatementAccepted, null, [
                'version' => ConfidentialityStatement::query()->where('id', '<=', $statement->id)->count(),
                'statement_id' => $statement->id,
                'is_new_version' => $isNewVersion,
            ]);
        });

        return $this->redirectToIntended($request);
    }
}
