<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Datasets;

use App\Models\User;
use App\Services\ClientTransfer\Logging\ImportRun;
use App\Services\ClientTransfer\Support\BlobManager;
use App\Services\ClientTransfer\Support\ReferenceMap;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class UsersDataset extends BaseDataset
{
    public function key(): string
    {
        return 'users';
    }

    public function relativeSubdir(): string
    {
        return 'core/users';
    }

    public function dependencies(): array
    {
        return [];
    }

    protected function queryForExport(): Builder|Relation
    {
        return User::query();
    }

    protected function mapRecordForExport(mixed $row, BlobManager $blobs): ?array
    {
        return [
            'ref' => 'user:'.$row->id,
            'name' => (string) $row->name,
            'email' => (string) $row->email,
            'role' => (string) ($row->role ?? User::ROLE_STAFF),
            'status' => (string) ($row->status ?? User::STATUS_NORMAL),
            'is_system' => (bool) ($row->is_system ?? false),
            'parent_ref' => $row->parent_id ? ('user:'.$row->parent_id) : null,
            // Contract additions (absent in legacy V1 packages → left untouched on import).
            'manager_ref' => ! empty($row->manager_id) ? ('user:'.$row->manager_id) : null,
            'roles' => $this->exportRoleNames($row),
        ];
    }

    public function importRecord(
        array $record,
        ReferenceMap $refMap,
        ImportRun $run,
        BlobManager $blobs,
        string $partFile,
        int $recordIndex,
    ): void {
        $ref = (string) ($record['ref'] ?? '');
        $email = trim((string) ($record['email'] ?? ''));

        if ($email === '') {
            $run->recordFailed('users', $ref, 'VALIDATION', 'User email is required.', $partFile, $recordIndex, rawRecord: $record);

            return;
        }

        try {
            $user = User::query()->where('email', $email)->first();
            if ($user instanceof User) {
                // F07: a pre-existing target user is only mapped. Its owner/manager links,
                // roles and password are target state and are never overwritten.
                $refMap->set($ref, 'user', (int) $user->id);
                $run->recordWarning('users', $ref, "MERGED_EXISTING_USER: email already exists in target as user [{$user->id}]; target account left unchanged.", $partFile, $recordIndex);
                $run->recordImported('users', $ref, $partFile, $recordIndex);

                return;
            }

            $newUser = new User;
            $newUser->name = (string) ($record['name'] ?? $email);
            $newUser->email = $email;
            $newUser->role = (string) ($record['role'] ?? User::ROLE_STAFF);
            $newUser->status = (string) ($record['status'] ?? User::STATUS_NORMAL);
            $newUser->is_system = (bool) ($record['is_system'] ?? false);
            $newUser->password = Hash::make(Str::random(32));
            $newUser->save();
            $refMap->trackCreated($this->key(), (int) $newUser->id);

            $refMap->set($ref, 'user', (int) $newUser->id);
            $run->recordImported('users', $ref, $partFile, $recordIndex);

            if (! empty($record['parent_ref'])) {
                $refMap->addDeferred('users', (int) $newUser->id, 'parent_id', (string) $record['parent_ref']);
            }
            if (! empty($record['manager_ref'])) {
                $refMap->addDeferred('users', (int) $newUser->id, 'manager_id', (string) $record['manager_ref']);
            }
            if (array_key_exists('roles', $record)) {
                $this->restoreRoles($newUser, (array) $record['roles'], $run, $ref, $partFile, $recordIndex);
            }
        } catch (\Throwable $e) {
            $run->recordFailed('users', $ref, 'DB_ERROR', $e->getMessage(), $partFile, $recordIndex, rawRecord: $record);
        }
    }

    public function resolveDeferred(ReferenceMap $refMap, ImportRun $run): void
    {
        $deferred = $refMap->getDeferredReferences();
        foreach ($deferred as $item) {
            if ($item['entity_type'] !== 'users' || ! in_array($item['field_name'], ['parent_id', 'manager_id'], true)) {
                continue;
            }

            $targetParentId = $refMap->get($item['target_ref']);
            if ($targetParentId !== null && $targetParentId > 0) {
                User::query()->where('id', $item['target_id'])->update([$item['field_name'] => $targetParentId]);
            } else {
                $run->recordWarning('users', 'user:'.$item['target_id'], "Unresolved deferred {$item['field_name']} user ref [{$item['target_ref']}]", isMissingRef: true);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function exportRoleNames(mixed $row): array
    {
        if (! $row instanceof User || ! method_exists($row, 'getRoleNames')) {
            return [];
        }

        try {
            $names = $row->getRoleNames()->map(static fn ($n): string => (string) $n)->sort()->values()->all();
        } catch (\Throwable) {
            return [];
        }

        return array_values($names);
    }

    /**
     * F10: Spatie is the only source of truth for SEO roles. Roles missing in the target
     * are reported, never invented.
     *
     * @param  list<mixed>  $roles
     */
    private function restoreRoles(User $user, array $roles, ImportRun $run, string $ref, string $partFile, int $recordIndex): void
    {
        $guard = \Spatie\Permission\Guard::getDefaultName($user);
        foreach ($roles as $roleName) {
            $roleName = trim((string) $roleName);
            if ($roleName === '') {
                continue;
            }
            $role = \Spatie\Permission\Models\Role::query()->where('name', $roleName)->where('guard_name', $guard)->first();
            if ($role === null) {
                $run->recordWarning('users', $ref, "Role [{$roleName}] does not exist in target; not assigned.", $partFile, $recordIndex, isMissingRef: true);

                continue;
            }
            $user->assignRole($role);
        }
    }
}
