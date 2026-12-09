<?php

namespace App\Filament\Widgets;

use App\Services\AuditLogStatus;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;

/**
 * Status rantai log audit dan salinan harian di dasbor panel Super Admin (US-28); rinciannya di H-11.
 */
class AuditLogStatusOverview extends Widget
{
    protected static ?int $sort = 3;

    protected string $view = 'filament.widgets.audit-log-status-overview';

    /**
     * @return array{lastVerification: array<string, mixed>|null, dailyCopy: array<string, mixed>}
     */
    public function status(): array
    {
        $status = app(AuditLogStatus::class);

        return [
            'lastVerification' => $status->lastVerification(),
            'dailyCopy' => $status->dailyCopy(),
        ];
    }

    public static function formatTime(string $isoTime): string
    {
        return CarbonImmutable::parse($isoTime)->setTimezone(config('app.business_timezone'))->format('d-m-Y H:i').' WITA';
    }
}
