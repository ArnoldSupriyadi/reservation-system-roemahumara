<?php

namespace App\Filament\Resources\Caterings\Tables;

use App\Enums\ReservationStatus;
use App\Models\Catering;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CateringsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query
                ->orderByDesc('event_date')
                ->orderBy('start_time'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('pic:id,name'))
            ->columns([
                TextColumn::make('catering_number')
                    ->label('No. Catering')
                    ->searchable()
                    ->weight(FontWeight::Bold)
                    ->fontFamily(FontFamily::Mono),

                TextColumn::make('event_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->description(fn (Catering $record) => $record->event_date->translatedFormat('l'))
                    ->sortable(),

                // Satu ekspresi, sama seperti tabel reservasi (aturan #18).
                TextColumn::make('start_time')
                    ->label('Jam')
                    ->formatStateUsing(fn (Catering $record) => (string) $record->start_time
                        .($record->end_time !== null ? '–'.$record->end_time : '')),

                // Catering batal dicoret, bukan disembunyikan: staf tetap perlu
                // tahu pesanan itu pernah ada.
                TextColumn::make('client_name')
                    ->label('Klien')
                    ->weight(FontWeight::Bold)
                    ->description(fn (Catering $record) => $record->contact_person)
                    ->extraAttributes(fn (Catering $record) => $record->status === ReservationStatus::Cancelled
                        ? ['style' => 'text-decoration: line-through']
                        : [])
                    ->searchable(['client_name', 'contact_person'])
                    ->sortable(),

                TextColumn::make('location')
                    ->label('Lokasi')
                    ->wrap()
                    ->searchable(),

                TextColumn::make('pax')
                    ->label('Pax')
                    ->formatStateUsing(fn (Catering $record) => $record->paxLabel())
                    ->description(fn (Catering $record) => $record->pax_max === null ? null : 'perkiraan')
                    ->alignEnd(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (?ReservationStatus $state) => $state?->label() ?? 'Belum ditentukan')
                    ->color(fn (?ReservationStatus $state) => match ($state) {
                        ReservationStatus::Confirmed => 'success',
                        ReservationStatus::Tentative => 'warning',
                        ReservationStatus::Cancelled => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('pic.name')
                    ->label('PIC'),

                // Aturan #4: remark selalu penuh. JANGAN ->limit(), ->words(),
                // atau ->toggleable().
                TextColumn::make('remark')
                    ->label('Remark')
                    ->wrap()
                    ->searchable()
                    ->placeholder('—')
                    ->extraHeaderAttributes(['style' => 'min-width: 18rem'])
                    ->extraCellAttributes(['style' => 'min-width: 18rem']),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(collect(ReservationStatus::cases())
                        ->mapWithKeys(fn (ReservationStatus $s) => [$s->value => $s->label()])
                        ->all()),

                Filter::make('rentang_tanggal')
                    ->label('Rentang tanggal')
                    ->schema([
                        DatePicker::make('dari')->label('Dari tanggal')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('sampai')->label('Sampai tanggal')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['dari'] ?? null, fn (Builder $q, $dari) => $q->whereDate('event_date', '>=', $dari))
                        ->when($data['sampai'] ?? null, fn (Builder $q, $sampai) => $q->whereDate('event_date', '<=', $sampai))),

                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->hidden(fn (Catering $record) => $record->trashed()),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('Belum ada catering')
            ->emptyStateDescription('Tekan tombol tambah untuk mencatat pesanan catering pertama.');
    }
}
