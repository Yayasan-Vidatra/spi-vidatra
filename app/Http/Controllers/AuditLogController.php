<?php

namespace App\Http\Controllers;

use App\Enums\ApprovalType;
use App\Enums\AuditAction;
use App\Enums\FollowUpType;
use App\Enums\RoleSlug;
use App\Enums\SettingType;
use App\Http\Requests\AuditLogFilterRequest;
use App\Http\Requests\GoogleAdminLogReviewRequest;
use App\Jobs\VerifyAuditChainInBackground;
use App\Models\ApprovalRequest;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\File;
use App\Models\Folder;
use App\Models\FollowUp;
use App\Models\Holiday;
use App\Models\RequestItem;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\GoogleDriveUploader;
use App\Services\HeadHashRecipients;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * H-11 Log Audit (US-24 sampai US-27, UC-12): penelusuran dengan filter, ekspor CSV, verifikasi rantai hash, status salinan
 * harian, dan catatan tinjauan log admin Google. Isi per peran
 * mengikuti AuditLog::scopeVisibleTo. "Excel" di PRD dipenuhi CSV ber-BOM dengan pemisah ";" yang langsung terbuka di
 * Excel berbahasa Indonesia.
 */
class AuditLogController extends Controller
{
    private const int PerPage = 50;

    public function index(AuditLogFilterRequest $request): Response
    {
        $user = $request->user();
        $canOversee = $user->can('oversee', AuditLog::class);

        $logs = $request->logs()
            ->with(['user:id,name,email', 'subject' => fn (MorphTo $morphTo) => $morphTo->morphWith([
                DocumentRequest::class => ['folder:id,name'],
                Share::class => ['shareable'],
            ])])
            ->paginate(self::PerPage)
            ->withQueryString();
        $propertySubjectNames = self::propertySubjectNames($logs->getCollection());

        return Inertia::render('LogAudit/Index', [
            'logs' => $logs
                ->through(fn (AuditLog $log): array => [
                    'id' => $log->id,
                    'occurred_at' => $log->occurred_at->toIso8601String(),
                    'user' => $log->user?->name ?? 'Sistem',
                    'action' => $log->action->value,
                    'action_label' => $log->action->label(),
                    'subject' => $log->subject_type === null ? null : [
                        'type' => AuditLogFilterRequest::SubjectTypes[$log->subject_type] ?? $log->subject_type,
                        'id' => $log->subject_id,
                        'name' => self::subjectName($log->subject) ?? self::deletedSubjectName($log),
                    ],
                    'ip_address' => $log->ip_address,
                    'properties' => $log->properties,
                    'property_values' => self::propertyValues($log->properties ?? [], $propertySubjectNames),
                ]),
            'filters' => $request->filters(),
            'options' => [
                'users' => $request->userOptions(),
                'actions' => array_map(fn (AuditAction $action): array => ['value' => $action->value, 'label' => $action->label(), 'group' => $action->group()], AuditAction::cases()),
                'subjectTypes' => collect(AuditLogFilterRequest::SubjectTypes)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values(),
            ],
            'lastVerification' => $canOversee ? $this->lastVerification() : null,
            'verificationRunning' => $canOversee ? Cache::get(VerifyAuditChainInBackground::RunningCacheKey) : null,
            'dailyCopy' => $canOversee || $user->hasRole(RoleSlug::SuperAdmin) ? $this->dailyCopyStatus() : null,
            'googleReview' => $canOversee ? $this->googleReviewStatus() : null,
            'can' => ['oversee' => $canOversee],
        ]);
    }

    /**
     * CSV ber-BOM UTF-8 dengan pemisah ";" berisi semua log yang cocok dengan filter, termasuk hash untuk pemeriksaan di
     * luar aplikasi. Setiap ekspor tercatat.
     */
    public function export(AuditLogFilterRequest $request, AuditLogger $auditLogger): StreamedResponse
    {
        $logs = $request->logs();
        $auditLogger->record(AuditAction::LogExported, null, ['filters' => array_filter($request->filters()), 'rows' => (clone $logs)->count()]);
        $timezone = config('app.business_timezone');

        return response()->streamDownload(function () use ($logs, $timezone): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['ID', 'Waktu (WITA)', 'Pengguna', 'Surel', 'Aksi', 'Objek', 'ID objek', 'ID penugasan', 'IP', 'User agent', 'Properti', 'Hash sebelumnya', 'Hash'], ';', '"', '');

            foreach ($logs->with('user:id,name,email')->lazyByIdDesc(500) as $log) {
                fputcsv($output, array_map(self::safeCell(...), [
                    $log->id,
                    $log->occurred_at->setTimezone($timezone)->format('Y-m-d H:i:s'),
                    $log->user?->name ?? 'Sistem',
                    $log->user?->email,
                    $log->action->value,
                    $log->subject_type === null ? null : (AuditLogFilterRequest::SubjectTypes[$log->subject_type] ?? $log->subject_type),
                    $log->subject_id,
                    $log->assignment_id,
                    $log->ip_address,
                    $log->user_agent,
                    $log->properties === null ? null : json_encode($log->properties, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $log->previous_hash,
                    $log->hash,
                ]), ';', '"', '');
            }

            fclose($output);
        }, 'log-audit-'.now($timezone)->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Verifikasi dijalankan di antrean; H-11 menampilkan "sedang memverifikasi" lalu hasilnya saat selesai.
     */
    public function verify(Request $request): RedirectResponse
    {
        Gate::authorize('oversee', AuditLog::class);

        $isStarted = Cache::add(VerifyAuditChainInBackground::RunningCacheKey, [
            'user' => $request->user()->name,
            'started_at' => now()->toIso8601String(),
        ], now()->addMinutes(VerifyAuditChainInBackground::RunningTtlMinutes));

        if (! $isStarted) {
            Inertia::flash('warning', 'Verifikasi rantai log audit sedang berjalan. Hasilnya tampil di sini setelah selesai.');

            return redirect()->route('log-audit.index');
        }

        VerifyAuditChainInBackground::dispatch($request->user()->id);
        Inertia::flash('success', 'Verifikasi rantai log audit berjalan di antrean. Hasilnya tampil di sini setelah selesai.');

        return redirect()->route('log-audit.index');
    }

    /**
     * Catatan hasil tinjauan log admin Google (US-27), tersimpan sebagai baris log audit.
     */
    public function storeGoogleReview(GoogleAdminLogReviewRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        $auditLogger->record(AuditAction::GoogleAdminLogReviewed, null, [
            'reviewed_on' => $request->validated('reviewed_on'),
            'has_findings' => $request->boolean('has_findings'),
            'notes' => $request->validated('notes'),
        ]);

        Inertia::flash('success', 'Hasil tinjauan log admin Google tercatat di log audit.');

        return redirect()->route('log-audit.index');
    }

    /**
     * Tinjauan terakhir; terlambat bila belum pernah atau lebih dari 3 bulan lalu.
     *
     * @return array{last: array{reviewed_on: string, user: string, has_findings: bool, notes: string}|null, is_overdue: bool}
     */
    private function googleReviewStatus(): array
    {
        $log = AuditLog::query()->where('action', AuditAction::GoogleAdminLogReviewed)->with('user:id,name')->latest('id')->first();
        $reviewedOn = $log?->properties['reviewed_on'];

        return [
            'last' => $log === null ? null : [
                'reviewed_on' => $reviewedOn,
                'user' => $log->user?->name ?? 'Sistem',
                'has_findings' => (bool) $log->properties['has_findings'],
                'notes' => $log->properties['notes'],
            ],
            'is_overdue' => $reviewedOn === null || $reviewedOn < now(config('app.business_timezone'))->subMonthsNoOverflow(3)->toDateString(),
        ];
    }

    /**
     * Nama objek yang bisa dibaca bila objeknya masih ada; berkas yang sudah di Tempat Sampah tetap bernama.
     */
    private static function subjectName(?Model $subject): ?string
    {
        return match (true) {
            $subject instanceof User => $subject->name,
            $subject instanceof Assignment => $subject->code,
            $subject instanceof Folder => $subject->name,
            $subject instanceof File => $subject->original_name,
            $subject instanceof DocumentRequest => $subject->folder?->name,
            $subject instanceof RequestItem => $subject->name,
            $subject instanceof Share => $subject->shareable === null ? null : $subject->shareableName(),
            $subject instanceof ApprovalRequest => $subject->type->label(),
            $subject instanceof Unit => $subject->name,
            $subject instanceof Holiday => $subject->label(),
            $subject instanceof FollowUp => $subject->label(),
            default => null,
        };
    }

    /**
     * Nama dari rincian log untuk objek yang barisnya sudah dihapus (hari libur dan unit dihapus dari H-13).
     */
    private static function deletedSubjectName(AuditLog $log): ?string
    {
        return $log->properties['holiday'] ?? ($log->subject_type === 'unit' ? $log->properties['name'] ?? null : null);
    }

    /**
     * Nama objek pengajuan di rincian log ("penugasan:2" → "Penugasan PGS-2026-001") untuk satu halaman log, satu query
     * per jenis objek.
     *
     * @param  Collection<int, AuditLog>  $logs
     * @return array<string, string> "jenis:id" → nama yang bisa dibaca
     */
    private static function propertySubjectNames(Collection $logs): array
    {
        return $logs
            ->map(fn (AuditLog $log): mixed => $log->properties['subject'] ?? null)
            ->filter(fn (mixed $subject): bool => is_string($subject) && str_contains($subject, ':'))
            ->unique()
            ->groupBy(fn (string $subject): string => strstr($subject, ':', true))
            ->flatMap(function (Collection $subjects, string $type): array {
                $class = Relation::getMorphedModel($type);

                if ($class === null) {
                    return [];
                }

                $query = in_array(SoftDeletes::class, class_uses_recursive($class), true) ? $class::withTrashed() : $class::query();
                $typeLabel = AuditLogFilterRequest::SubjectTypes[$type] ?? $type;

                return $query->findMany($subjects->map(fn (string $subject): string => substr($subject, strlen($type) + 1)))
                    ->mapWithKeys(fn (Model $model): array => ["{$type}:{$model->getKey()}" => trim($typeLabel.' '.self::subjectName($model))])
                    ->all();
            })
            ->all();
    }

    /**
     * Nilai rincian yang ditampilkan dengan nama yang bisa dibaca; kunci lain tampil apa adanya. JSON mentah tetap utuh.
     *
     * @param  array<string, mixed>  $properties
     * @param  array<string, string>  $subjectNames
     * @return array<string, string>
     */
    private static function propertyValues(array $properties, array $subjectNames): array
    {
        $values = [];
        $setting = is_string($properties['setting'] ?? null) ? SettingType::tryFrom($properties['setting']) : null;
        $type = is_string($properties['type'] ?? null) ? (ApprovalType::tryFrom($properties['type']) ?? FollowUpType::tryFrom($properties['type'])) : null;
        $subject = $properties['subject'] ?? null;

        if ($setting !== null) {
            $values['setting'] = ucfirst($setting->label());
        }

        if ($type !== null) {
            $values['type'] = $type->label();
        }

        if (is_string($subject)) {
            [$subjectType, $subjectId] = array_pad(explode(':', $subject, 2), 2, null);
            $values['subject'] = $subjectNames[$subject] ?? (AuditLogFilterRequest::SubjectTypes[$subjectType] ?? $subjectType)." #{$subjectId} (tidak ada lagi)";
        }

        return $values;
    }

    /**
     * Isi sel yang diawali =, +, -, @, tab, atau CR diberi tanda kutip agar tidak dijalankan sebagai rumus di Excel.
     */
    private static function safeCell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * Penerima hash ujung rantai dan hasil salinan harian terakhir (US-25).
     *
     * @return array{recipients: list<string>, drive_configured: bool, last: array{occurred_at: string, date: string, failed: bool, upload: string, problems: list<string>}|null}
     */
    private function dailyCopyStatus(): array
    {
        $log = AuditLog::query()->whereIn('action', [AuditAction::LogCopied, AuditAction::LogCopyFailed])->latest('id')->first();

        return [
            'recipients' => app(HeadHashRecipients::class)->emails(),
            'drive_configured' => app(GoogleDriveUploader::class)->isConfigured(),
            'last' => $log === null ? null : [
                'occurred_at' => $log->occurred_at->toIso8601String(),
                'date' => $log->properties['date'],
                'failed' => $log->action === AuditAction::LogCopyFailed,
                'upload' => $log->properties['upload'],
                'problems' => $log->properties['problems'] ?? [],
            ],
        ];
    }

    /**
     * @return array{occurred_at: string, user: string, is_valid: bool, checked_rows: int, broken_at_id: int|null}|null
     */
    private function lastVerification(): ?array
    {
        $log = AuditLog::query()->where('action', AuditAction::LogVerified)->with('user:id,name')->latest('id')->first();

        return $log === null ? null : [
            'occurred_at' => $log->occurred_at->toIso8601String(),
            'user' => $log->user instanceof User ? $log->user->name : 'Sistem',
            'is_valid' => (bool) $log->properties['is_valid'],
            'checked_rows' => (int) $log->properties['checked_rows'],
            'broken_at_id' => $log->properties['broken_at_id'],
        ];
    }
}
