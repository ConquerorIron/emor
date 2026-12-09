<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\EFatura;
use App\Models\EFaturaIslemi;
use App\Models\EntegratorBaglanti;
use App\Models\Rol;
use App\Models\User;
use App\Services\EntegratorBaglantiServisi;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Tüm Faturalar "Şube" kolonu (2026-12-09): alıcı PK'sından hesaplanır
 * (İzibiz listesi → SOAP zarfı → ERP havuzu), yetkili kullanıcı elle seçer.
 * Logo ve e-Arşiv faturasında şube yok.
 */
final class TumFaturalarSubeTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const ARALIK = 'baslangic=2026-01-01&bitis=2026-01-31';

    private const LISTE = '/api/v1/tum-faturalar/faturalar?'.self::ARALIK;

    private function izinli(string ...$izinler): User
    {
        $rol = Rol::query()->create(['ad' => 'Rol '.md5(implode(',', $izinler))]);
        DB::table('rol_izinleri')->insert(array_map(fn (string $izin): array => ['rol_id' => $rol->id, 'izin' => $izin], $izinler));
        $kullanici = User::factory()->create();
        $kullanici->roller()->attach($rol);

        return $kullanici;
    }

    private function izibiz(): EntegratorBaglanti
    {
        return EntegratorBaglanti::factory()->canli()->aktif()->create();
    }

    /** @param array<string, mixed> $alanlar */
    private function fatura(EntegratorBaglanti $tanim, string $no, array $alanlar = []): EFatura
    {
        return EFatura::factory()->create(['entegrator_baglanti_id' => $tanim->id, 'belge_no' => $no, ...$alanlar]);
    }

    private function subeIste(User $kullanici, EFatura $fatura, mixed $sube): TestResponse
    {
        return $this->actingAs($kullanici)->putJson("/api/v1/tum-faturalar/faturalar/{$fatura->id}/sube", ['sube' => $sube]);
    }

    public function test_sube_alici_pk_sirasiyla_hesaplanir_harf_duyarsizdir_taninmayan_pk_bos_kalir(): void
    {
        $tanim = $this->izibiz();
        // İzibiz listesindeki PK zarfın ve ERP'ninkinin önüne geçer
        $this->fatura($tanim, 'A1', ['alici_etiketi' => 'urn:mail:defaultpk@rixostersane.com', 'zarf_alici_etiketi' => 'urn:mail:defaultpk@themall.com']);
        $this->fatura($tanim, 'A2', ['alici_etiketi' => ' ', 'zarf_alici_etiketi' => 'URN:MAIL:DefaultPK@TheMall.com', 'erp_alici_etiketi' => 'urn:mail:defaultpk@merkez.com']);
        $this->fatura($tanim, 'A3', ['erp_alici_etiketi' => 'urn:mail:defaultpk@halicaltinboynuz.com']);
        $this->fatura($tanim, 'A4', ['alici_etiketi' => 'urn:mail:baskapk@ornek.com']);
        $this->fatura($tanim, 'A5');

        $satirlar = $this->actingAs($this->izinli('tum_faturalar.goruntule'))
            ->getJson(self::LISTE.'&sirala=belge_no&yon=asc')->assertOk()->json('data');

        $this->assertSame(
            [
                ['A1', 'Tersane', 'urn:mail:defaultpk@rixostersane.com'],
                ['A2', 'Avenuee', 'URN:MAIL:DefaultPK@TheMall.com'],
                ['A3', 'Santiye', 'urn:mail:defaultpk@halicaltinboynuz.com'],
                ['A4', null, 'urn:mail:baskapk@ornek.com'],
                ['A5', null, null],
            ],
            array_map(fn (array $f): array => [$f['belge_no'], $f['sube']['deger'], $f['alici_etiketi']], $satirlar),
        );
        $this->assertFalse($satirlar[0]['sube']['elle']);
        $this->assertTrue($satirlar[0]['sube']['secilebilir']);
    }

    public function test_sube_kolonuna_gore_siralanir_ve_suzulur_elle_secim_otomatigin_onune_gecer(): void
    {
        $tanim = $this->izibiz();
        $this->fatura($tanim, 'T1', ['alici_etiketi' => 'urn:mail:defaultpk@rixostersane.com']);
        // Otomatik Tersane, elle HQ: süzgeç ve sıralama elle seçimi kullanır
        $this->fatura($tanim, 'H1', ['alici_etiketi' => 'urn:mail:defaultpk@rixostersane.com', 'sube_elle' => 'HQ']);
        $this->fatura($tanim, 'S1', ['zarf_alici_etiketi' => 'urn:mail:defaultpk@halicaltinboynuz.com']);
        $this->fatura($tanim, 'B1');
        $kullanici = $this->izinli('tum_faturalar.goruntule');
        $nolar = fn (string $sorgu): array => array_column(
            $this->actingAs($kullanici)->getJson(self::LISTE.'&'.$sorgu)->assertOk()->json('data'),
            'belge_no',
        );

        $this->assertSame(['H1', 'S1', 'T1', 'B1'], $nolar('sirala=sube&yon=asc'));
        $this->assertSame(['T1', 'S1', 'H1', 'B1'], $nolar('sirala=sube&yon=desc'));
        $this->assertSame(['T1'], $nolar('sube=Tersane'));
        $this->assertSame(['H1'], $nolar('sube=HQ'));
        $this->assertSame(['B1'], $nolar('sube=bos'));
        $this->actingAs($kullanici)->getJson(self::LISTE.'&sube=Merkez')->assertUnprocessable()->assertJsonValidationErrors('sube', 'hatalar');
    }

    public function test_yetkili_kullanici_subeyi_elle_secer_ve_kaldirir_gecmise_onceki_ve_yeni_yazilir(): void
    {
        $fatura = $this->fatura($this->izibiz(), 'A1', ['alici_etiketi' => 'urn:mail:defaultpk@rixostersane.com']);
        $kullanici = $this->izinli('tum_faturalar.goruntule', 'tum_faturalar.sube');

        $this->subeIste($kullanici, $fatura, 'Avenuee')
            ->assertOk()
            ->assertJsonPath('data.sube.deger', 'Avenuee')
            ->assertJsonPath('data.sube.elle', true)
            ->assertJsonPath('data.sube.otomatik', 'Tersane')
            ->assertJsonPath('data.sube.eden', $kullanici->ad);
        $this->assertSame('Avenuee', $fatura->refresh()->sube_elle);
        $this->assertSame($kullanici->id, $fatura->sube_elle_eden_id);
        $this->assertNotNull($fatura->sube_elle_zamani);

        // Aynı değer: değişiklik yok, geçmişe ikinci kayıt yazılmaz
        $this->subeIste($kullanici, $fatura, 'Avenuee')->assertOk();

        $this->subeIste($kullanici, $fatura, null)
            ->assertOk()
            ->assertJsonPath('data.sube.deger', 'Tersane')
            ->assertJsonPath('data.sube.elle', false)
            ->assertJsonPath('data.sube.eden', null);
        $fatura->refresh();
        $this->assertNull($fatura->sube_elle);
        $this->assertNull($fatura->sube_elle_eden_id);
        $this->assertNull($fatura->sube_elle_zamani);

        $this->assertSame(
            [['sube_degistirildi', 'Tersane', 'Avenuee'], ['sube_degistirildi', 'Avenuee', 'Tersane']],
            EFaturaIslemi::query()->where('fatura_id', $fatura->id)->orderBy('id')->get()
                ->map(fn (EFaturaIslemi $k): array => [$k->islem->value, $k->onceki, $k->yeni])->all(),
        );
    }

    public function test_sube_izni_olmayan_kullanici_degistiremez(): void
    {
        $fatura = $this->fatura($this->izibiz(), 'A1');

        $this->subeIste($this->izinli('tum_faturalar.goruntule', 'tum_faturalar.isle', 'tum_faturalar.red'), $fatura, 'HQ')->assertForbidden();
        $this->assertNull($fatura->refresh()->sube_elle);
    }

    public function test_gecersiz_eksik_ya_da_dizi_sube_422_doner(): void
    {
        $fatura = $this->fatura($this->izibiz(), 'A1');
        $kullanici = $this->izinli('tum_faturalar.goruntule', 'tum_faturalar.sube');

        $this->subeIste($kullanici, $fatura, 'Merkez')->assertUnprocessable()->assertJsonValidationErrors('sube', 'hatalar');
        $this->subeIste($kullanici, $fatura, ['HQ'])->assertUnprocessable()->assertJsonValidationErrors('sube', 'hatalar');
        $this->actingAs($kullanici)->putJson("/api/v1/tum-faturalar/faturalar/{$fatura->id}/sube", [])
            ->assertUnprocessable()->assertJsonValidationErrors('sube', 'hatalar');
        $this->assertNull($fatura->refresh()->sube_elle);
    }

    public function test_logo_ve_earsiv_faturasinda_sube_secilemez_ve_otomatik_sube_yoktur(): void
    {
        $this->izibiz();
        $statik = app(EntegratorBaglantiServisi::class);
        $logo = EFatura::factory()->logo()->create(['entegrator_baglanti_id' => $statik->statikTanim(EntegratorBaglanti::SAGLAYICI_LOGO)->id, 'belge_no' => 'L1']);
        $earsiv = EFatura::factory()->earsiv()->create(['entegrator_baglanti_id' => $statik->statikTanim(EntegratorBaglanti::SAGLAYICI_EARSIV)->id, 'belge_no' => 'E1']);
        $kullanici = $this->izinli('tum_faturalar.goruntule', 'tum_faturalar.sube');

        foreach ([$logo, $earsiv] as $fatura) {
            $this->subeIste($kullanici, $fatura, 'HQ')->assertUnprocessable()->assertJsonValidationErrors('sube', 'hatalar');
            $this->assertNull($fatura->refresh()->sube_elle);
        }
        $this->assertSame(0, EFaturaIslemi::query()->count());

        $satirlar = collect($this->actingAs($kullanici)->getJson(self::LISTE)->assertOk()->json('data'))->keyBy('belge_no');
        $this->assertSame(['deger' => null, 'secilebilir' => false], [
            'deger' => $satirlar['L1']['sube']['deger'],
            'secilebilir' => $satirlar['L1']['sube']['secilebilir'],
        ]);
    }

    public function test_kapsam_disindaki_fatura_404_doner(): void
    {
        $tanim = $this->izibiz();
        $giden = $this->fatura($tanim, 'G1', ['yon' => 'giden']);
        $testOrtami = $this->fatura(EntegratorBaglanti::factory()->create(), 'T1');
        $kullanici = $this->izinli('tum_faturalar.goruntule', 'tum_faturalar.sube');

        $this->subeIste($kullanici, $giden, 'HQ')->assertNotFound();
        $this->subeIste($kullanici, $testOrtami, 'HQ')->assertNotFound();
        $this->assertNull($giden->refresh()->sube_elle);
    }

    public function test_excel_sube_ve_alici_pk_kolonlarini_ekrandaki_degerlerle_yazar(): void
    {
        $tanim = $this->izibiz();
        EntegratorBaglanti::factory()->protel()->canli()->aktif()->create();
        $this->fatura($tanim, 'A1', ['zarf_alici_etiketi' => 'urn:mail:defaultpk@themall.com']);
        $this->fatura($tanim, 'A2', ['alici_etiketi' => 'urn:mail:defaultpk@themall.com', 'sube_elle' => 'Santiye']);
        $this->fatura($tanim, 'A3');
        $kolonlar = ['belge_no' => 'Fatura No', 'sube' => 'Şube', 'alici_etiketi' => 'Alıcı PK'];
        $sorgu = http_build_query(['kolonlar' => array_keys($kolonlar), 'basliklar' => array_values($kolonlar), 'sirala' => 'belge_no', 'yon' => 'asc']);

        $yanit = $this->actingAs($this->izinli('tum_faturalar.goruntule', 'tum_faturalar.disari_aktar'))
            ->get('/api/v1/tum-faturalar/faturalar/excel?'.self::ARALIK.'&'.$sorgu.'&ortam=izibiz:canli,protel:canli,logo:canli,earsiv:canli');

        $yanit->assertOk();
        $yol = $yanit->baseResponse->getFile()->getPathname();
        $satirlar = IOFactory::load($yol)->getSheet(0)->toArray();
        unlink($yol);

        $this->assertSame([
            ['Fatura No', 'Şube', 'Alıcı PK'],
            ['A1', 'Avenuee', 'urn:mail:defaultpk@themall.com'],
            ['A2', 'Şantiye', 'urn:mail:defaultpk@themall.com'],
            ['A3', null, null],
        ], $satirlar);
    }

    public function test_veritabani_tanimsiz_subeyi_reddeder(): void
    {
        $fatura = $this->fatura($this->izibiz(), 'A1');

        $this->expectException(QueryException::class);
        DB::table('efatura_faturalari')->where('id', $fatura->id)->update(['sube_elle' => 'Merkez']);
    }
}
