<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\EFatura;
use App\Services\Entegrator\EFaturaSubesi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

/**
 * Canlıdaki eski Logo ve e-Arşiv / e-SMM faturaları (PK'sız içe aktarılmış)
 * Haliç kutusuyla doldurulur; dolu PK'ya ve entegratör faturalarına dokunulmaz.
 */
final class StatikAliciPkMigrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_pksiz_logo_ve_earsiv_faturalari_halic_kutusuyla_doldurulur_digerleri_degismez(): void
    {
        $logo = EFatura::factory()->logo()->create(['alici_etiketi' => null]);
        $makbuz = EFatura::factory()->earsiv('makbuz')->create(['alici_etiketi' => '  ']);
        $doluLogo = EFatura::factory()->logo()->create(['alici_etiketi' => 'urn:mail:defaultpk@themall.com']);
        $izibiz = EFatura::factory()->create(['alici_etiketi' => null]);

        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_09_150000_set_statik_alici_pk_on_efatura_faturalari.php');
        $migration->up();

        $this->assertSame(
            [EFaturaSubesi::STATIK_ALICI_PK, EFaturaSubesi::STATIK_ALICI_PK, 'urn:mail:defaultpk@themall.com', null],
            [$logo->fresh()->alici_etiketi, $makbuz->fresh()->alici_etiketi, $doluLogo->fresh()->alici_etiketi, $izibiz->fresh()->alici_etiketi],
        );
        $this->assertSame('Santiye', EFaturaSubesi::gecerli($logo->fresh()));
    }
}
