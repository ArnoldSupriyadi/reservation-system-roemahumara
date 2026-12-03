<?php

namespace App\Filament\Resources\Clients\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * Isian klien, satu sumber untuk halaman /cms/clients DAN tombol "+ Klien baru"
 * di form catering — dua salinan akan berangsur berbeda.
 */
class ClientForm
{
    /** @return array<int, \Filament\Schemas\Components\Component> */
    public static function fields(): array
    {
        return [
            TextInput::make('name')
                ->label('Nama klien')
                ->required()
                ->maxLength(150)
                // Collation unicode_ci: "PERTAMINA" bentrok dengan "Pertamina".
                ->unique('clients', 'name', ignoreRecord: true)
                ->placeholder('Pertamina'),

            TextInput::make('contact_person')
                ->label('Kontak')
                ->maxLength(150),

            TextInput::make('phone')
                ->label('Telepon')
                ->tel()
                ->maxLength(30),

            TextInput::make('email')
                ->label('Email')
                ->email()
                ->maxLength(150),

            Textarea::make('address')
                ->label('Alamat')
                ->rows(2)
                ->helperText('Mengisi Lokasi di form catering kalau Lokasi masih kosong.')
                ->columnSpanFull(),
        ];
    }
}
