<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman publik tidak boleh masuk hasil pencarian Google.
 *
 * Keduanya terbuka tanpa login dan memuat nama tamu, perusahaan, PIC, dan
 * remark (aturan #10). Diputuskan pemilik sistem 2026-09-14: tetap bisa dibuka
 * lewat tautan, tapi tidak diindeks mesin pencari.
 */
class SearchEngineIndexingTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_public_page_asks_not_to_be_indexed(): void
    {
        foreach (['/', '/ballroom', '/kalender-ucr'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        }
    }

    /**
     * robots.txt TIDAK boleh memblokir seluruh situs, meski terdengar lebih
     * ketat. Google yang dilarang membuka halaman tidak pernah membaca tanda
     * noindex di dalamnya — halaman yang terlanjur terindeks akan tetap
     * tercantum, hanya tanpa cuplikan isi. Test ini menjaga agar "perbaikan"
     * itu tidak masuk diam-diam.
     */
    public function test_robots_txt_does_not_hide_the_noindex_tag(): void
    {
        $isi = file_get_contents(public_path('robots.txt'));

        $this->assertDoesNotMatchRegularExpression(
            '/^\s*Disallow:\s*\/\s*$/mi',
            $isi,
            'robots.txt memblokir seluruh situs, sehingga tanda noindex tidak pernah terbaca Google.'
        );
    }
}
