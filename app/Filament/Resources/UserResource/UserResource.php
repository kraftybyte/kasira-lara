<?php

namespace App\Filament\Resources\UserResource;

use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\User;
use App\Services\Plan;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TagsColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'users';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Pengguna';

    protected static ?string $modelLabel = 'Pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    protected static ?int $navigationSort = 2;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static bool $shouldAutoDiscoverRelatedResources = false;

    protected static bool $shouldAutoDiscoverRelations = false;

    // Disable tenant scoping - users use many-to-many relationship
    protected static bool $isScopedToTenant = false;

    protected static ?string $tenantOwnershipRelationship = null;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),

                TextInput::make('email')
                    ->email()
                    ->required()
                    ->unique(User::class, ignoreRecord: true)
                    ->maxLength(255),

                TextInput::make('password')
                    ->password()
                    ->required(fn ($context) => $context === 'create')
                    ->confirmed()
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? Hash::make($state) : null),

                TextInput::make('password_confirmation')
                    ->password()
                    ->required(fn ($context) => $context === 'create'),

                Select::make('roles')
                    ->multiple()
                    ->relationship('roles', 'name', fn (Builder $query): Builder => static::assignableRoles($query)),

                Select::make('tenants')
                    ->multiple()
                    ->label('Assign to Tenants')
                    ->relationship('tenants', 'name', function (Builder $query): Builder {
                        $query->where('tenants.is_active', true);

                        // Owner hanya boleh menempatkan user di tenant miliknya
                        return auth()->user()?->hasRole('super_admin')
                            ? $query
                            : $query->whereIn('tenants.id', auth()->user()?->tenants()->pluck('tenants.id') ?? []);
                    })
                    ->helperText('Assign this user to one or more tenants'),
            ]);
    }

    /**
     * Batasi query role ke yang boleh diberikan user saat ini. Role bersifat global, jadi owner tidak boleh membuat owner atau super_admin baru.
     * Dipakai sebagai modifyQueryUsing, jadi daftar pilihan dan validasi memakai batasan yang sama.
     *
     * @param  Builder<Role>  $query
     * @return Builder<Role>
     */
    public static function assignableRoles(Builder $query): Builder
    {
        return auth()->user()?->hasRole('super_admin')
            ? $query
            : $query->whereNotIn('roles.name', ['super_admin', 'owner']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(function () {
                $query = User::query()->with('roles');

                $user = auth()->user();
                $tenant = Filament::getTenant();

                // Super admin can see all users
                if ($user && $user->hasRole('super_admin')) {
                    return $query;
                }

                // If viewing from a specific tenant context, filter by that tenant only
                if ($tenant) {
                    return $query
                        ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'super_admin'))
                        ->whereHas('tenants', function ($q) use ($tenant) {
                            $q->where('tenants.id', $tenant->id);
                        });
                }

                // Fallback: show users based on user's assigned tenants
                if ($user && $user->tenants()->count() > 0) {
                    return $query
                        ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'super_admin'))
                        ->whereHas('tenants', function ($q) use ($user) {
                            $q->whereIn('tenants.id', $user->tenants()->pluck('tenants.id'));
                        });
                }

                // No access
                return $query->whereRaw('1 = 0');
            })
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable(),

                TagsColumn::make('roles.name')
                    ->label('Roles'),

                TextColumn::make('tenants.name')
                    ->label('Tenants')
                    ->badge(),
            ])
            ->actions([
                EditAction::make(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->before(function (CreateAction $action): void {
                        if ($message = Plan::limitExceeded(Filament::getTenant(), 'users')) {
                            Notification::make()->title($message)->danger()->send();
                            $action->halt();
                        }
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
