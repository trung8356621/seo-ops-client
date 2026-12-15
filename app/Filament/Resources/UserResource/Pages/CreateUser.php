<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Core\Members\MembersSectionRegistry;
use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Services\Users\MemberGmailLinkingService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** @var array<string, mixed> */
    private array $addonFormState = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->addonFormState = array_merge(
            is_array($this->data) ? $this->data : [],
            $data,
        );

        foreach (app(MembersSectionRegistry::class)->formOnlyStateKeys() as $key) {
            unset($data[$key]);
        }

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $actor = auth()->user();

        return app(MemberGmailLinkingService::class)->linkExistingUser(
            email: (string) ($data['email'] ?? ''),
            actor: $actor instanceof User ? $actor : null,
            attributes: $data,
        );
    }

    protected function afterCreate(): void
    {
        /** @var User $record */
        $record = $this->getRecord();
        app(MembersSectionRegistry::class)->afterUserSaved($record, $this->addonFormState);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('Member linked successfully');
    }
}
