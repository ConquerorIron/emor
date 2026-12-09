<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\EFatura;
use App\Models\EntegratorBaglanti;
use App\Services\Entegrator\EntegratorHatasi;
use App\Services\Entegrator\IzibizSoapIstemcisi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * İzibiz SOAP zarf okuması (`efatura:zarf-oku`, Tüm Faturalar "Şube"):
 * PK'sı olmayan gelen faturaların alıcı posta kutusu ay başına tek
 * `GetInvoiceRequest` (HEADER_ONLY=Y) ile okunur; İzibiz'de hiçbir şey
 * değişmez (izin listesi kilidi).
 */
final class IzibizZarfOkumaTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const KIMLIK = 'https://authenticationws.izibiz.com.tr/AuthenticationWS';

    private const EFATURA = 'https://efaturaws.izibiz.com.tr/EInvoiceWS';

    private EntegratorBaglanti $tanim;

    /** Doluysa giriş bu SOAP hatasıyla (HTTP 500) reddedilir */
    private ?string $girisReddi = null;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config(['entegrator.izibiz.senkron_aktif' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-03-15 09:00:00'));
        $this->tanim = EntegratorBaglanti::factory()->canli()->aktif()->create();
    }

    private function zarf(string $govde): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
            .$govde.'</soap:Body></soap:Envelope>';
    }

    private function hata(string $kod): string
    {
        return $this->zarf('<soap:Fault><faultcode>soap:Server</faultcode><faultstring>hata</faultstring><detail><ns2:RequestFault xmlns:ns2="http://schemas.i2i.com/ei/wsdl">'
            ."<ERROR_CODE>{$kod}</ERROR_CODE><ERROR_SHORT_DES>hata</ERROR_SHORT_DES></ns2:RequestFault></detail></soap:Fault>");
    }

    /** @param array<string, string|null> $faturalar ETTN => TO */
    private function faturaYaniti(array $faturalar): string
    {
        $ogeler = '';
        foreach ($faturalar as $ettn => $to) {
            $ogeler .= "<INVOICE ID=\"X\" UUID=\"{$ettn}\"><HEADER><SENDER>1</SENDER><TO>{$to}</TO></HEADER></INVOICE>";
        }

        return $this->zarf('<ns2:GetInvoiceResponse xmlns:ns2="http://schemas.i2i.com/ei/wsdl"><REQUEST_RETURN><RETURN_CODE>0</RETURN_CODE></REQUEST_RETURN>'.$ogeler.'</ns2:GetInvoiceResponse>');
    }

    /**
     * Login → GetInvoice (ay ay, verilen yanıtlar) → Logout sahtesi.
     *
     * @param  array<string, string>  $aylar  'Y-m' => GetInvoice yanıt gövdesi
     */
    private function sahteIzibiz(array $aylar, int $faturaDurumu = 200): void
    {
        // Http::fake sahteleri üst üste ekler, ilki yanıtlar: giriş reddi özellikten okunur
        Http::fake(function (Request $istek) use ($aylar, $faturaDurumu) {
            $govde = $istek->body();

            return match (true) {
                str_contains($govde, 'LoginRequest') => $this->girisReddi === null
                    ? Http::response($this->zarf('<ns2:LoginResponse xmlns:ns2="http://schemas.i2i.com/ei/wsdl"><SESSION_ID>oturum-1</SESSION_ID></ns2:LoginResponse>'))
                    : Http::response($this->girisReddi, 500),
                str_contains($govde, 'LogoutRequest') => Http::response($this->zarf('<ns2:LogoutResponse xmlns:ns2="http://schemas.i2i.com/ei/wsdl"/>')),
                str_contains($govde, 'GetInvoiceRequest') => Http::response(
                    $aylar[substr((string) preg_replace('/.*<START_DATE>([^<]+)<.*/s', '$1', $govde), 0, 7)] ?? $this->faturaYaniti([]),
                    $faturaDurumu,
                ),
                default => Http::response('', 400),
            };
        });
    }

    /** @param array<string, mixed> $alanlar */
    private function fatura(string $tarih, array $alanlar = []): EFatura
    {
        return EFatura::factory()->create(['entegrator_baglanti_id' => $this->tanim->id, 'belge_tarihi' => $tarih, ...$alanlar]);
    }

    /** @return list<string> */
    private function islemler(): array
    {
        return Http::recorded()->map(fn (array $kayit): string => match (true) {
            str_contains($kayit[0]->body(), 'LoginRequest') => 'Login',
            str_contains($kayit[0]->body(), 'LogoutRequest') => 'Logout',
            default => 'Get:'.preg_replace('/.*<START_DATE>([^<]+)<\/START_DATE><END_DATE>([^<]+)<.*/s', '$1..$2', $kayit[0]->body()),
        })->all();
    }

    public function test_eksik_pk_ay_basina_tek_istekle_okunur_yalniz_aranan_faturalar_yazilir(): void
    {
        $mart = $this->fatura('2026-03-02');
        $mart2 = $this->fatura('2026-03-10');
        $subat = $this->fatura('2026-02-20');
        $bulunamayan = $this->fatura('2026-02-05');
        // Bir saatten önce aranıp bulunamamış: yeniden aranır (İzibiz'e geç düşen yeni fatura)
        $eskiAranmis = $this->fatura('2026-01-20', ['zarf_son_deneme' => now()->subHours(2)]);
        // Aranmaz: PK'sı var, giden, bir saatten yeni aranmış, başka tanımın (Protel)
        $pkli = $this->fatura('2026-03-03', ['alici_etiketi' => 'urn:mail:defaultpk@merkez.com']);
        $giden = $this->fatura('2026-03-04', ['yon' => 'giden']);
        $yeniAranmis = $this->fatura('2026-01-10', ['zarf_son_deneme' => now()->subMinutes(30)]);
        $baska = EFatura::factory()->protel()->create(['belge_tarihi' => '2026-01-12']);
        $this->sahteIzibiz([
            '2026-03' => $this->faturaYaniti([strtoupper($mart->ettn) => 'urn:mail:defaultpk@rixostersane.com', $mart2->ettn => ' ', $pkli->ettn => 'urn:mail:defaultpk@themall.com']),
            '2026-02' => $this->faturaYaniti([$subat->ettn => 'urn:mail:defaultpk@themall.com', 'gecersiz' => 'urn:mail:x@y.com']),
            '2026-01' => $this->faturaYaniti([$eskiAranmis->ettn => 'urn:mail:defaultpk@halicaltinboynuz.com']),
        ]);

        $this->artisan('efatura:zarf-oku')
            ->expectsOutput('Zarf [canli] İzibiz: 3 istek, 5 fatura arandı, 3 PK bulundu')
            ->assertSuccessful();

        $this->assertSame(['Login', 'Get:2026-03-02..2026-03-10', 'Get:2026-02-05..2026-02-20', 'Get:2026-01-20..2026-01-20', 'Logout'], $this->islemler());
        $this->assertSame('urn:mail:defaultpk@rixostersane.com', $mart->refresh()->zarf_alici_etiketi);
        $this->assertSame('urn:mail:defaultpk@themall.com', $subat->refresh()->zarf_alici_etiketi);
        $this->assertSame('urn:mail:defaultpk@halicaltinboynuz.com', $eskiAranmis->refresh()->zarf_alici_etiketi);
        $this->assertNull($mart2->refresh()->zarf_alici_etiketi);
        $this->assertNull($bulunamayan->refresh()->zarf_alici_etiketi);
        foreach ([$mart, $mart2, $subat, $bulunamayan, $eskiAranmis] as $aranan) {
            $this->assertSame('2026-03-15 09:00:00', $aranan->zarf_son_deneme?->format('Y-m-d H:i:s'));
        }
        foreach ([$pkli, $giden, $baska] as $aranmayan) {
            $aranmayan->refresh();
            $this->assertNull($aranmayan->zarf_alici_etiketi);
            $this->assertNull($aranmayan->zarf_son_deneme);
        }
        $this->assertSame('2026-03-15 08:30:00', $yeniAranmis->refresh()->zarf_son_deneme?->format('Y-m-d H:i:s'));

        // Bulunamayanlar bir saat geçmeden yeniden sorulmaz: İzibiz'e istek yok
        Http::fake();
        $this->artisan('efatura:zarf-oku')->expectsOutput('Zarf [canli] İzibiz: 0 istek, 0 fatura arandı, 0 PK bulundu')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_istek_yalniz_baslik_okur_okundu_bayragina_dokunan_alan_tasimaz(): void
    {
        $this->fatura('2026-03-02');
        $this->sahteIzibiz([]);

        $this->artisan('efatura:zarf-oku')->assertSuccessful();

        $istek = Http::recorded()->map(fn (array $k): string => $k[0]->body())->first(fn (string $g): bool => str_contains($g, 'GetInvoiceRequest'));
        $this->assertNotNull($istek);
        $this->assertStringContainsString('<HEADER_ONLY>Y</HEADER_ONLY>', $istek);
        $this->assertStringContainsString('<SESSION_ID>oturum-1</SESSION_ID>', $istek);
        $this->assertStringContainsString('<DIRECTION>IN</DIRECTION>', $istek);
        foreach (['LIMIT', 'MarkInvoice', 'READ_FLAG', 'MARK'] as $yasak) {
            $this->assertStringNotContainsString($yasak, $istek);
        }
        Http::assertSent(fn (Request $r): bool => str_contains($r->body(), 'GetInvoiceRequest') && $r->url() === self::EFATURA);
        Http::assertSent(fn (Request $r): bool => str_contains($r->body(), 'LoginRequest') && $r->url() === self::KIMLIK);
    }

    public function test_ay_secenegi_yeni_aylardan_baslayarak_okunacak_ay_sayisini_sinirlar(): void
    {
        $this->fatura('2026-03-02');
        $this->fatura('2026-02-02');
        $ocak = $this->fatura('2026-01-02');
        $this->sahteIzibiz([]);

        $this->artisan('efatura:zarf-oku', ['--ay' => 2])->assertSuccessful();

        $this->assertSame(['Login', 'Get:2026-03-02..2026-03-02', 'Get:2026-02-02..2026-02-02', 'Logout'], $this->islemler());
        $this->assertNull($ocak->refresh()->zarf_son_deneme);
    }

    /** @return array<string, array{0: string}> */
    public static function gecersizAylar(): array
    {
        return ['sıfır' => ['0'], 'üst sınır aşıldı' => ['25'], 'sayı değil' => ['abc'], 'ondalık' => ['1.5']];
    }

    #[DataProvider('gecersizAylar')]
    public function test_gecersiz_ay_secenegi_istek_gondermeden_reddedilir(string $ay): void
    {
        $this->fatura('2026-03-02');
        Http::fake();

        $this->artisan('efatura:zarf-oku', ['--ay' => $ay])->assertExitCode(2);

        Http::assertNothingSent();
    }

    public function test_reddedilen_giris_bir_gun_yeniden_denenmez_kimlik_degisince_denenir(): void
    {
        $fatura = $this->fatura('2026-03-02');
        $this->girisReddi = $this->hata('10002');
        $this->sahteIzibiz([]);

        $this->artisan('efatura:zarf-oku')->assertFailed();
        $this->assertSame(['Login'], $this->islemler());
        $this->assertNull($fatura->refresh()->zarf_son_deneme);

        // İkinci çalışma İzibiz'e hiç gitmez (yeni istek kaydı yok)
        $this->artisan('efatura:zarf-oku')->assertFailed();
        $this->assertSame(['Login'], $this->islemler());

        $this->tanim->forceFill(['kimlik_surumu' => $this->tanim->kimlik_surumu + 1])->save();
        $this->girisReddi = null;
        $this->artisan('efatura:zarf-oku')->assertSuccessful();
        $this->assertSame(['Login', 'Login', 'Get:2026-03-02..2026-03-02', 'Logout'], $this->islemler());
    }

    public function test_soap_hatasi_tekrarlanmaz_hicbir_fatura_isaretlenmez_oturum_kapatilir(): void
    {
        $fatura = $this->fatura('2026-03-02');
        $this->sahteIzibiz(['2026-03' => $this->hata('20001')], faturaDurumu: 500);

        $this->artisan('efatura:zarf-oku')->assertFailed();

        $this->assertSame(['Login', 'Get:2026-03-02..2026-03-02', 'Logout'], $this->islemler());
        $this->assertNull($fatura->refresh()->zarf_son_deneme);
    }

    public function test_gecici_sunucu_hatasi_iki_kez_yeniden_denenir_sonra_erisilemedi(): void
    {
        $this->fatura('2026-03-02');
        $this->sahteIzibiz(['2026-03' => 'Service Unavailable'], faturaDurumu: 503);

        $this->artisan('efatura:zarf-oku')->assertFailed();

        $this->assertSame(['Login', 'Get:2026-03-02..2026-03-02', 'Get:2026-03-02..2026-03-02', 'Get:2026-03-02..2026-03-02', 'Logout'], $this->islemler());
    }

    public function test_baglanti_hatasi_erisilemedi_olarak_doner(): void
    {
        $this->fatura('2026-03-02');
        Http::fake(fn () => Http::failedConnection());

        try {
            app(IzibizSoapIstemcisi::class)->gelenAliciEtiketleri($this->tanim, [[CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31')]]);
            $this->fail('Hata bekleniyordu');
        } catch (EntegratorHatasi $hata) {
            $this->assertSame(EntegratorHatasi::ERISILEMEDI, $hata->kod);
        }
        Http::assertSentCount(3);
    }

    public function test_dis_varlik_tasiyan_yanit_kabul_edilmez(): void
    {
        $this->fatura('2026-03-02');
        $this->sahteIzibiz(['2026-03' => '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>']);

        try {
            app(IzibizSoapIstemcisi::class)->gelenAliciEtiketleri($this->tanim, [[CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31')]]);
            $this->fail('Hata bekleniyordu');
        } catch (EntegratorHatasi $hata) {
            $this->assertSame(EntegratorHatasi::YANIT_GECERSIZ, $hata->kod);
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> */
    public static function yasakIstekler(): array
    {
        $arama = ['START_DATE' => '2026-03-01', 'END_DATE' => '2026-03-31', 'READ_INCLUDED' => 'true', 'DIRECTION' => 'IN'];

        return [
            'okundu işaretleme' => ['efatura', 'MarkInvoiceRequest', ['INVOICE' => ['UUID' => 'x'], 'MARK' => ['value' => 'READ']]],
            'fatura gönderme' => ['efatura', 'SendInvoiceRequest', []],
            'bilinmeyen servis' => ['arsiv', 'GetInvoiceRequest', ['INVOICE_SEARCH_KEY' => $arama, 'HEADER_ONLY' => 'Y']],
            'tam fatura (HEADER_ONLY yok)' => ['efatura', 'GetInvoiceRequest', ['INVOICE_SEARCH_KEY' => $arama]],
            'HEADER_ONLY=N' => ['efatura', 'GetInvoiceRequest', ['INVOICE_SEARCH_KEY' => $arama, 'HEADER_ONLY' => 'N']],
            'izinsiz arama alanı' => ['efatura', 'GetInvoiceRequest', ['INVOICE_SEARCH_KEY' => [...$arama, 'READ_FLAG' => 'true'], 'HEADER_ONLY' => 'Y']],
            'izinsiz üst alan' => ['efatura', 'GetInvoiceRequest', ['INVOICE_SEARCH_KEY' => $arama, 'HEADER_ONLY' => 'Y', 'LIMIT' => '10']],
            'dizi değer' => ['efatura', 'GetInvoiceRequest', ['INVOICE_SEARCH_KEY' => [...$arama, 'DIRECTION' => ['IN']], 'HEADER_ONLY' => 'Y']],
        ];
    }

    /** @param array<string, mixed> $alanlar */
    #[DataProvider('yasakIstekler')]
    public function test_izin_listesi_disindaki_istek_hic_istek_gondermeden_reddedilir(string $servis, string $islem, array $alanlar): void
    {
        Http::fake();
        $istek = new ReflectionMethod(IzibizSoapIstemcisi::class, 'istek');

        try {
            $istek->invoke(app(IzibizSoapIstemcisi::class), $this->tanim, $servis, $islem, 'oturum-1', $alanlar);
            $this->fail('Kilit bekleniyordu');
        } catch (InvalidArgumentException) {
            // beklenen
        }

        Http::assertNothingSent();
    }

    public function test_izinli_alan_adi_disindaki_adrese_kimlik_bilgisi_gitmez(): void
    {
        $this->fatura('2026-03-02');
        config(['entegrator.izibiz.ortamlar.canli.soap_kimlik_url' => 'https://kotu.com\\.izibiz.com.tr/AuthenticationWS']);
        Http::fake();

        $this->expectException(InvalidArgumentException::class);

        try {
            app(IzibizSoapIstemcisi::class)->gelenAliciEtiketleri($this->tanim, [[CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31')]]);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_senkron_kapaliysa_ya_da_aktif_izibiz_yoksa_istek_gitmez(): void
    {
        $this->fatura('2026-03-02');
        Http::fake();

        config(['entegrator.izibiz.senkron_aktif' => false]);
        $this->artisan('efatura:zarf-oku')->assertSuccessful();

        config(['entegrator.izibiz.senkron_aktif' => true]);
        $this->tanim->update(['aktif' => false]);
        $this->artisan('efatura:zarf-oku')->assertSuccessful();

        Http::assertNothingSent();
    }
}
