<?php

namespace App\Filament\Resources\Clients;

use App\Filament\Resources\Clients\Pages\ManageClients;
use App\Filament\Resources\Clients\Schemas\ClientForm;
use App\Models\Client;
use App\Support\ClientInput;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;
use UnitEnum;

/**
 * Master klien catering di /cms/clients, satu halaman dengan modal (pola master
 * Area). Hak aksesnya mengikuti hak catering — ClientPolicy — sehingga tidak ada
 * permission baru yang perlu dibagikan.
 */
class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string | UnitEnum | null $navigationGroup = 'Catering';

    protected static ?string $navigationLabel = 'Klien';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Klien';

    protected static ?string $pluralModelLabel = 'Klien';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components(ClientForm::fields());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->withCount('caterings'))
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('contact_person')
                    ->label('Kontak')
                    ->placeholder('—')
                    ->searchable(),

                TextColumn::make('phone')
                    ->label('Telepon')
                    ->placeholder('—')
                    ->searchable(),

                TextColumn::make('email')
                    ->label('Email')
                    ->placeholder('—'),

                TextColumn::make('address')
                    ->label('Alamat')
                    ->placeholder('—')
                    ->wrap(),

                TextColumn::make('caterings_count')
                    ->label('Pesanan')
                    ->alignEnd()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateDataUsing(fn (array $data) => ClientInput::normalize($data)),

                // Klien yang punya pesanan tidak boleh hilang: kolom caterings.client_id
                // restrictOnDelete. Pesannya menjelaskan, bukan galat SQL.
                DeleteAction::make()
                    ->action(function (Client $record, DeleteAction $action) {
                        try {
                            $record->delete();
                        } catch (QueryException $e) {
                            if (($e->errorInfo[1] ?? null) === 1451) {
                                Notification::make()
                                    ->danger()
                                    ->title('Tidak bisa dihapus')
                                    ->body(sprintf('"%s" sudah punya pesanan catering.', $record->name))
                                    ->send();

                                $action->halt();
                            }

                            throw $e;
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageClients::route('/')];
    }
}
