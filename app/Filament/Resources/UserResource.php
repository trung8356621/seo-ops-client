<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use App\Services\Users\MemberGmailLinkingService;
use App\Services\Users\UserHierarchyService;
use Filament\Forms;
use Filament\Forms\Components\Actions\Action as FormInputAction;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 0;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.management');
    }

    public static function getNavigationLabel(): string
    {
        return __('Members');
    }

    public static function getModelLabel(): string
    {
        return __('Member');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Members');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasEffectiveOwnerPermissions();
    }

    public static function form(Form $form): Form
    {
        $hierarchy = app(UserHierarchyService::class);
        $addonTabs = app(\App\Core\Members\MembersSectionRegistry::class)->formTabs();

        $coreTab = Forms\Components\Tabs\Tab::make(__('Account'))
            ->icon('heroicon-o-user-circle')
            ->schema([
                Forms\Components\Section::make(__('Account'))
                    ->extraAttributes(['class' => 'max-w-4xl'])
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label(__('Display name'))
                            ->helperText(fn ($livewire): string => $livewire instanceof Pages\CreateUser
                                ? __('Leave blank to keep the display name from Google.')
                                : __('Display name stored in users.name.'))
                            ->required(fn ($livewire): bool => $livewire instanceof Pages\EditUser)
                            ->maxLength(255),
                        Forms\Components\TextInput::make('email')
                            ->label(__('Email'))
                            ->email()
                            ->required()
                            ->live(debounce: 400)
                            ->datalist(fn ($livewire): array => $livewire instanceof Pages\CreateUser
                                ? app(MemberGmailLinkingService::class)->unlinkedEmailsForSelect()
                                : [])
                            ->helperText(fn ($livewire): ?string => $livewire instanceof Pages\CreateUser
                                ? __('Enter or select a Gmail that has already signed in with Google.')
                                : null)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $state, $livewire): void {
                                if (! ($livewire instanceof Pages\CreateUser)) {
                                    return;
                                }

                                $inspection = app(MemberGmailLinkingService::class)
                                    ->inspect((string) $state, auth()->user());
                                if ($inspection['user'] instanceof User && blank($get('name'))) {
                                    $set('name', (string) $inspection['user']->name);
                                }
                            })
                            ->rules(fn ($livewire, ?User $record): array => $livewire instanceof Pages\EditUser
                                ? [Rule::unique(User::class, 'email')->ignore($record?->getKey())]
                                : [])
                            ->maxLength(255),
                        Forms\Components\Placeholder::make('email_lookup_status')
                            ->label(__('Account status'))
                            ->visible(fn (Get $get, $livewire): bool => $livewire instanceof Pages\CreateUser && filled($get('email')))
                            ->content(fn (Get $get): HtmlString => app(MemberGmailLinkingService::class)
                                ->formatStatusHtml((string) $get('email'), auth()->user()))
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('password')
                            ->label(__('Password'))
                            ->visible(fn ($livewire): bool => $livewire instanceof Pages\EditUser)
                            ->required(false)
                            ->maxLength(255)
                            ->default('')
                            ->helperText(__('Leave blank to keep the current password.'))
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->suffixAction(
                                FormInputAction::make('regenerate_password')
                                    ->label(__('Reload'))
                                    ->icon('heroicon-o-arrow-path')
                                    ->action(fn (Set $set): mixed => $set('password', self::generateRandomPassword()))
                            ),
                        Forms\Components\Select::make('role')
                            ->label(__('Rule'))
                            ->options(fn ($livewire): array => $livewire instanceof Pages\CreateUser
                                ? self::roleOptionsForCreate()
                                : self::roleOptionsForActor())
                            ->default(User::ROLE_STAFF)
                            ->disabled(fn (?User $record, $livewire): bool => $livewire instanceof Pages\EditUser && (bool) ($record?->isMainOwner()))
                            ->dehydrated(fn (?User $record, $livewire): bool => ! ($livewire instanceof Pages\EditUser && (bool) ($record?->isMainOwner())))
                            ->required()
                            ->live()
                            ->native(false)
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                if ($state === User::ROLE_OWNER) {
                                    $set('parent_id', null);
                                    $set('manager_id', null);
                                }
                            }),
                        Forms\Components\Select::make('status')
                            ->label(__('Status'))
                            ->options([
                                'normal' => __('Active'),
                                'block' => __('Blocked'),
                                'pending' => __('Pending approval'),
                            ])
                            ->default(User::STATUS_NORMAL)
                            ->visible(fn ($livewire): bool => $livewire instanceof Pages\EditUser)
                            ->disabled(fn (?User $record): bool => (bool) ($record?->isMainOwner()))
                            ->dehydrated(fn (?User $record): bool => ! (bool) ($record?->isMainOwner()))
                            ->required(fn ($livewire): bool => $livewire instanceof Pages\EditUser)
                            ->native(false),
                    ])
                    ->columns(2),

                Forms\Components\Section::make(__('Organization'))
                    ->extraAttributes(['class' => 'max-w-4xl'])
                    ->schema([
                        Forms\Components\Select::make('parent_id')
                            ->label(__('Account owner (Owner)'))
                            ->options(fn (): array => $hierarchy->ownersForSelect()
                                ->mapWithKeys(fn (User $u): array => [
                                    $u->id => ($u->isMainOwner() ? '[Main Owner] ' : '').$u->display_name.' ('.$u->email.')',
                                ])
                                ->all())
                            ->default(fn (): ?int => (auth()->user() instanceof User && auth()->user()->isOwner())
                                ? (int) auth()->id()
                                : null)
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->live()
                            ->visible(fn (Get $get): bool => (string) $get('role') === User::ROLE_STAFF)
                            ->required(fn (Get $get): bool => (string) $get('role') === User::ROLE_STAFF
                                && (string) (auth()->user()?->role ?? '') === User::ROLE_OWNER)
                            ->disabled(fn (): bool => ! (auth()->user() instanceof User && auth()->user()->isMainOwner()))
                            ->dehydrated()
                            ->helperText(__('Staff belongs to this Owner (parent_id). There is no intermediate Manager level.')),
                    ])
                    ->columns(2)
                    ->visible(fn (Get $get): bool => (string) $get('role') === User::ROLE_STAFF),
            ]);

        return $form
            ->schema([
                Forms\Components\Tabs::make('member_tabs')
                    ->tabs([
                        $coreTab,
                        ...$addonTabs,
                    ])
                    ->persistTabInQueryString('tab')
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                Tables\Columns\ImageColumn::make('avatar')
                    ->label(label: __('Avatar'))
                    ->circular()
                    ->defaultImageUrl(fn ($record) => 'https://ui-avatars.com/api/?name='.urlencode($record->name)),

                Tables\Columns\TextColumn::make('name')
                    ->label(__('Display name'))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('email')
                    ->label(__('Email'))
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->copyMessage(__('Email copied'))
                    ->copyMessageDuration(2000),

                Tables\Columns\TextColumn::make('role')
                    ->label(__('Rule'))
                    ->badge()
                    ->color(fn (string $state, User $record): string => match (true) {
                        $record->isMainOwner() => 'warning',
                        $state === 'admin' => 'danger',
                        $state === 'owner' => 'success',
                        $state === 'staff' => 'info',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state, User $record): string => match (true) {
                        $record->isMainOwner() => 'Main Owner',
                        $state === 'owner' => 'Owner',
                        $state === 'staff' => 'Staff',
                        $state === 'admin' => 'Admin',
                        $state === 'manager' => 'Staff (legacy manager)',
                        default => $state,
                    }),

                Tables\Columns\TextColumn::make('owner.name')
                    ->label(__('Account owner'))
                    ->placeholder('—')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'normal' => 'success',
                        'block' => 'danger',
                        'pending' => 'warning',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultGroup('owner.name')
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->label(__('Filter by rule'))
                    ->options([
                        'owner' => 'Owner',
                        'staff' => 'Staff',
                    ]),
                Tables\Filters\SelectFilter::make('parent_id')
                    ->label(__('Account owner'))
                    ->relationship('owner', 'name', fn (Builder $query) => $query->where('role', User::ROLE_OWNER))
                    ->searchable()
                    ->preload(),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\Action::make('customizeMember')
                    ->label(__('Customize'))
                    ->icon('heroicon-o-cog-6-tooth')
                    ->visible(fn (User $record): bool => ! $record->isMainOwner() || (int) auth()->id() === (int) $record->id)
                    ->modalHeading(__('Customize member'))
                    ->modalSubmitActionLabel(__('Save'))
                    ->modalCancelActionLabel(__('Cancel'))
                    ->modalWidth('md')
                    ->fillForm(function (User $record): array {
                        $addon = app(\App\Core\Members\MembersSectionRegistry::class)
                            ->fillCustomizeModal($record);

                        return array_merge([
                            'name' => (string) ($record->name ?? ''),
                        ], $addon);
                    })
                    ->form(function (): array {
                        $addonFields = app(\App\Core\Members\MembersSectionRegistry::class)
                            ->customizeModalSchema();

                        return [
                            Forms\Components\Section::make(__('Account'))
                                ->schema([
                                    Forms\Components\TextInput::make('name')
                                        ->label(__('Display name'))
                                        ->helperText(__('Display name stored in users.name.'))
                                        ->required()
                                        ->maxLength(255),
                                ]),
                            ...$addonFields,
                        ];
                    })
                    ->action(function (User $record, array $data): void {
                        $record->update([
                            'name' => trim((string) ($data['name'] ?? '')),
                        ]);

                        app(\App\Core\Members\MembersSectionRegistry::class)
                            ->afterUserSaved($record->fresh() ?? $record, $data);

                        \Filament\Notifications\Notification::make()
                            ->title(__('Member customization saved'))
                            ->success()
                            ->send();
                    }),
                Tables\Actions\EditAction::make()
                    ->visible(fn (User $record): bool => ! $record->isMainOwner() || (int) auth()->id() === (int) $record->id),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (User $record): bool => ! $record->isSystemUser() && ! $record->isMainOwner())
                    ->before(function (User $record): void {
                        app(UserHierarchyService::class)->assertCanDelete($record);
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['owner', 'roles'])
            ->where(function (Builder $builder): void {
                $builder->where('is_system', false)->orWhereNull('is_system');
            });
        $actor = auth()->user();

        if ($actor instanceof User && $actor->isMainOwner()) {
            return $query;
        }

        if ($actor instanceof User && $actor->hasEffectiveOwnerPermissions()) {
            return $query->where(function (Builder $builder) use ($actor): void {
                $builder->whereKey($actor->id)
                    ->orWhere('parent_id', $actor->id);
            });
        }

        return $query->whereRaw('1 = 0');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    public static function generateRandomPassword(int $length = 16): string
    {
        return Str::password($length, letters: true, numbers: true, symbols: false);
    }

    /**
     * @return array<string, string>
     */
    private static function roleOptionsForCreate(): array
    {
        return [
            User::ROLE_STAFF => __('Staff (Staff)'),
            User::ROLE_OWNER => __('Account owner (Owner)'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function roleOptionsForActor(): array
    {
        if ((string) (auth()->user()?->role ?? '') === User::ROLE_OWNER) {
            return [
                User::ROLE_STAFF => __('Staff (Staff)'),
            ];
        }

        return [
            User::ROLE_OWNER => __('Account owner (Owner)'),
            User::ROLE_STAFF => __('Staff (Staff)'),
        ];
    }
}
