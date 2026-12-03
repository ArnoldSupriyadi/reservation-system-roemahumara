<?php

namespace App\Filament\Resources\Caterings;

use App\Filament\Resources\Caterings\Pages\CreateCatering;
use App\Filament\Resources\Caterings\Pages\EditCatering;
use App\Filament\Resources\Caterings\Pages\ListCaterings;
use App\Filament\Resources\Caterings\Schemas\CateringForm;
use App\Filament\Resources\Caterings\Tables\CateringsTable;
use App\Models\Catering;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * Pesanan catering di /cms/caterings. Terpisah penuh dari reservasi — lihat
 * claude/2026-12-03-catering-ucr-design.md. Hak aksesnya CateringPolicy.
 */
class CateringResource extends Resource
{
    protected static ?string $model = Catering::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-truck';

    protected static string | UnitEnum | null $navigationGroup = 'Catering';

    protected static ?string $navigationLabel = 'Catering';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Catering';

    protected static ?string $pluralModelLabel = 'Catering';

    protected static ?string $recordTitleAttribute = 'catering_number';

    public static function form(Schema $schema): Schema
    {
        return CateringForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CateringsTable::configure($table);
    }

    /** TrashedFilter dan RestoreAction butuh baris terhapus tetap terjangkau. */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCaterings::route('/'),
            'create' => CreateCatering::route('/create'),
            'edit' => EditCatering::route('/{record}/edit'),
        ];
    }
}
