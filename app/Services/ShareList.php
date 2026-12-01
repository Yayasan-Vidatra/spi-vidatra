<?php

namespace App\Services;

use App\Enums\RoleSlug;
use App\Models\File;
use App\Models\Folder;
use App\Models\Role;
use App\Models\Share;
use App\Models\Unit;
use App\Models\User;

/**
 * Data panel Bagikan di H-05 dan H-06 (US-19): share yang masih berjalan atas objek itu dan pilihan penerima sesuai
 * hak pembagi. Auditor hanya melihat sesama Auditor SPI sebagai pilihan.
 */
class ShareList
{
    /**
     * @return array{url: string, needs_approval_outside_spi: bool, today: string, shares: list<array<string, mixed>>, recipients: array{users: list<array<string, mixed>>, roles: list<array<string, mixed>>, units: list<array<string, mixed>>}}|null
     */
    public function forShareable(Folder|File $shareable, User $user): ?array
    {
        if (! $user->can('share', $shareable)) {
            return null;
        }

        $shares = Share::query()
            ->whereMorphedTo('shareable', $shareable)
            ->open()
            ->with(['recipientUser', 'recipientUnit', 'sharer'])
            ->latest('id')
            ->get();

        return [
            'url' => $shareable instanceof Folder ? route('folder.bagikan', $shareable) : route('berkas.bagikan', $shareable),
            'needs_approval_outside_spi' => $shareable instanceof Folder ? $shareable->isWithinConfidential() : $shareable->requiresEncryption(),
            'today' => Share::today(),
            'shares' => $shares->map(fn (Share $share): array => [
                'id' => $share->id,
                'recipient' => $share->recipientLabel(),
                'permission_label' => $share->permission->label(),
                'allow_download' => $share->allow_download,
                'expires_on' => $share->expires_on->toDateString(),
                'status' => $share->status->value,
                'status_label' => $share->status->label(),
                'shared_by' => $share->sharer->name,
                'can_revoke' => $user->can('revoke', $share),
            ])->values()->all(),
            'recipients' => $this->recipientOptions($user),
        ];
    }

    /**
     * @return array{users: list<array<string, mixed>>, roles: list<array<string, mixed>>, units: list<array<string, mixed>>}
     */
    private function recipientOptions(User $sharer): array
    {
        $canShareOutsideSpi = $sharer->seesAllAssignments();
        $userRoles = $canShareOutsideSpi ? Share::RecipientUserRoles : [RoleSlug::AuditorSpi];
        $recipientRoles = $canShareOutsideSpi ? Share::RecipientRoles : [RoleSlug::AuditorSpi];

        return [
            'users' => User::query()
                ->where('is_active', true)
                ->whereKeyNot($sharer->id)
                ->whereHas('roles', fn ($query) => $query->whereIn('slug', $userRoles))
                ->with('roles')
                ->orderBy('name')
                ->get()
                ->reject->seesAllAssignments()
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->roles->pluck('name')->implode(', '),
                    'is_guest_reviewer' => $user->hasRole(RoleSlug::PeninjauTamu),
                    'is_outside_spi' => ! $user->isSpiTeamMember(),
                ])
                ->values()
                ->all(),
            'roles' => Role::query()
                ->whereIn('slug', $recipientRoles)
                ->get()
                ->map(fn (Role $role): array => [
                    'value' => $role->slug->value,
                    'label' => $role->name,
                    'is_outside_spi' => $role->slug !== RoleSlug::AuditorSpi,
                ])
                ->values()
                ->all(),
            'units' => $canShareOutsideSpi
                ? Unit::query()->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->values()->all()
                : [],
        ];
    }
}
