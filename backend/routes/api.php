<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AlarmKuraliController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\EFaturaController;
use App\Http\Controllers\Api\V1\EFaturaIceAktarimController;
use App\Http\Controllers\Api\V1\EFaturaIslemGecmisiController;
use App\Http\Controllers\Api\V1\EFaturaPanosuController;
use App\Http\Controllers\Api\V1\EFaturaSenkronController;
use App\Http\Controllers\Api\V1\EkranTasarimController;
use App\Http\Controllers\Api\V1\EntegratorBaglantiController;
use App\Http\Controllers\Api\V1\ErpFirmaController;
use App\Http\Controllers\Api\V1\ErpKesintiKontroluController;
use App\Http\Controllers\Api\V1\ErpProjeController;
use App\Http\Controllers\Api\V1\FirmaController;
use App\Http\Controllers\Api\V1\GelenFaturaRaporuController;
use App\Http\Controllers\Api\V1\GeriYuklemeController;
use App\Http\Controllers\Api\V1\GiderYansitmaFaturalariController;
use App\Http\Controllers\Api\V1\IsgCezaKesintisiController;
use App\Http\Controllers\Api\V1\IsgCezaYuklemeController;
use App\Http\Controllers\Api\V1\IsgucuKesintisiController;
use App\Http\Controllers\Api\V1\IsgucuYuklemeController;
use App\Http\Controllers\Api\V1\KampKesintisiController;
use App\Http\Controllers\Api\V1\KampMalzemeKesintisiController;
use App\Http\Controllers\Api\V1\KampMalzemeYuklemeController;
use App\Http\Controllers\Api\V1\KampYuklemeController;
use App\Http\Controllers\Api\V1\KartBasimKesintisiController;
use App\Http\Controllers\Api\V1\KartBasimYuklemeController;
use App\Http\Controllers\Api\V1\KesintiOzetiController;
use App\Http\Controllers\Api\V1\KesintiSecenekController;
use App\Http\Controllers\Api\V1\KesintiTuruController;
use App\Http\Controllers\Api\V1\KullaniciController;
use App\Http\Controllers\Api\V1\MailAyarController;
use App\Http\Controllers\Api\V1\MakinaEkipmanKesintisiController;
use App\Http\Controllers\Api\V1\MakinaEkipmanYuklemeController;
use App\Http\Controllers\Api\V1\MalzemeKesintisiController;
use App\Http\Controllers\Api\V1\MalzemeYuklemeController;
use App\Http\Controllers\Api\V1\OsgbKesintisiController;
use App\Http\Controllers\Api\V1\OsgbYuklemeController;
use App\Http\Controllers\Api\V1\ParaBirimiController;
use App\Http\Controllers\Api\V1\PivotController;
use App\Http\Controllers\Api\V1\ProjeController;
use App\Http\Controllers\Api\V1\ProtelBaglantiController;
use App\Http\Controllers\Api\V1\RolController;
use App\Http\Controllers\Api\V1\SatinalmaTalebiController;
use App\Http\Controllers\Api\V1\SecenekController;
use App\Http\Controllers\Api\V1\SqlBaglantiController;
use App\Http\Controllers\Api\V1\TaseronHakedisleriController;
use App\Http\Controllers\Api\V1\TetkikKesintisiController;
use App\Http\Controllers\Api\V1\TetkikYuklemeController;
use App\Http\Controllers\Api\V1\TumFaturalarController;
use App\Http\Controllers\Api\V1\TumKesintilerController;
use App\Http\Controllers\Api\V1\TutanakKesintisiController;
use App\Http\Controllers\Api\V1\TutanakYuklemeController;
use App\Http\Controllers\Api\V1\UstuneGeriYuklemeController;
use App\Http\Controllers\Api\V1\YedekAyariController;
use App\Http\Controllers\Api\V1\YedekController;
use App\Http\Controllers\Api\V1\YedekHedefiController;
use App\Http\Controllers\Api\V1\YedekIslemKaydiController;
use App\Http\Controllers\Api\V1\YedekPlaniController;
use App\Http\Controllers\Api\V1\YemekKesintisiController;
use App\Http\Controllers\Api\V1\YemekYuklemeController;
use App\Models\AlarmKurali;
use App\Services\Yedekleme\IstekKutusu;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    Route::post('/auth/logout', [AuthController::class, 'logout'])
        ->middleware('auth:sanctum')
        ->name('auth.logout');

    // Üstüne geri yüklemenin ilerlemesi ve kararı (BY-030; README §7.2). OTURUMSUZ:
    // bakım modundan muaf (bootstrap/app.php), oturum / veritabanı ara katmanı yok
    // (Sanctum'un oturum katmanı çıkarılır); yetki işleme özel erişim anahtarı
    // (X-Erisim-Anahtari). Yolu değiştirirken bakım modu istisnasını da değiştirin.
    Route::middleware('yedekleme')->withoutMiddleware([EnsureFrontendRequestsAreStateful::class])
        ->prefix('/yedekleme/ustune-geri-yukleme')->name('yedekleme.ustune-geri-yukleme.')->group(function (): void {
            Route::get('/{islem}/durum', [UstuneGeriYuklemeController::class, 'durum'])->where('islem', IstekKutusu::KIMLIK_DESENI)->name('durum');
            Route::post('/{islem}/onayla', [UstuneGeriYuklemeController::class, 'onayla'])->where('islem', IstekKutusu::KIMLIK_DESENI)->name('onayla');
            Route::post('/{islem}/geri-don', [UstuneGeriYuklemeController::class, 'geriDon'])->where('islem', IstekKutusu::KIMLIK_DESENI)->name('geri-don');
        });

    Route::middleware(['auth:sanctum', 'aktif'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');

        // ERP view'larından ortak seçim listeleri (program genelinde kullanılır)
        Route::get('/secenekler/personeller', [SecenekController::class, 'personeller'])
            ->name('secenekler.personeller');
        Route::get('/secenekler/tablo-maddesi/{tur}', [SecenekController::class, 'tabloMaddesi'])
            ->whereNumber('tur')
            ->name('secenekler.tablo-maddesi');
        Route::get('/secenekler/ilgili/{cins}', [SecenekController::class, 'ilgili'])
            ->whereNumber('cins')
            ->name('secenekler.ilgili');
        Route::get('/secenekler/depolar', [SecenekController::class, 'depolar'])
            ->name('secenekler.depolar');
        Route::get('/secenekler/firmamiz-adresleri', [SecenekController::class, 'firmamizAdresleri'])
            ->name('secenekler.firmamiz-adresleri');
        // Talep satırı listeleri — seçili projeye göre süzülür
        Route::get('/secenekler/aktiviteler/{projemizId}', [SecenekController::class, 'aktiviteler'])
            ->whereNumber('projemizId')
            ->name('secenekler.aktiviteler');
        Route::get('/secenekler/masraf-merkezleri/{projemizId}', [SecenekController::class, 'masrafMerkezleri'])
            ->whereNumber('projemizId')
            ->name('secenekler.masraf-merkezleri');
        // Ürün listesi büyük: arama sunucuda (?ara=), ilk 50 kayıt döner
        Route::get('/secenekler/urunler', [SecenekController::class, 'urunler'])
            ->name('secenekler.urunler');
        Route::get('/secenekler/ekipmanlar', [SecenekController::class, 'ekipmanlar'])
            ->name('secenekler.ekipmanlar');
        Route::get('/secenekler/butce-kalemleri/{projemizId}', [SecenekController::class, 'butceKalemleri'])
            ->whereNumber('projemizId')
            ->name('secenekler.butce-kalemleri');
        Route::get('/secenekler/duran-varliklar', [SecenekController::class, 'duranVarliklar'])
            ->name('secenekler.duran-varliklar');
        Route::get('/secenekler/ambalajlar', [SecenekController::class, 'ambalajlar'])
            ->name('secenekler.ambalajlar');
        Route::get('/secenekler/paralar', [SecenekController::class, 'paralar'])
            ->name('secenekler.paralar');
        Route::get('/secenekler/onay-rolleri', [SecenekController::class, 'onayRolleri'])
            ->name('secenekler.onay-rolleri');
        // Kur, belge tarihine göre okunur (ISO tarih)
        Route::get('/secenekler/kur/{paraId}/{tarih}', [SecenekController::class, 'kur'])
            ->whereNumber('paraId')
            ->where('tarih', '\d{4}-\d{2}-\d{2}')
            ->name('secenekler.kur');
        // Satırdaki personel: parti yaması ağacından (başlıktaki İK kartı değil)
        Route::get('/secenekler/parti-yamasi-personelleri', [SecenekController::class, 'partiYamasiPersonelleri'])
            ->name('secenekler.parti-yamasi-personelleri');

        // Satınalma Talebi — kayıt doğrudan ERP'ye (SOHOM_SIPARIS_KAYDET)
        Route::post('/satinalma/talepler', [SatinalmaTalebiController::class, 'kaydet'])
            ->middleware('can:satinalma_talebi.guncelle')
            ->name('satinalma.talepler.kaydet');
        Route::get('/satinalma/ozellikler', [SatinalmaTalebiController::class, 'ozellikler'])
            ->middleware('can:satinalma_talebi.goruntule')
            ->name('satinalma.ozellikler');

        // Ekran tasarım motoru — yayındaki tasarım herkese (form çizimi),
        // taslak/sürümler ve düzenleme Ekran Tasarımı izinleriyle
        Route::get('/ekranlar/{ekran}/tasarim', [EkranTasarimController::class, 'goster'])
            ->name('ekranlar.tasarim');
        Route::middleware('can:ekran_tasarimi.goruntule')->group(function (): void {
            Route::get('/ekranlar/{ekran}/taslak', [EkranTasarimController::class, 'taslak'])
                ->name('ekranlar.taslak');
            Route::get('/ekranlar/{ekran}/surumler', [EkranTasarimController::class, 'surumler'])
                ->name('ekranlar.surumler');
        });
        Route::middleware('can:ekran_tasarimi.guncelle')->group(function (): void {
            Route::put('/ekranlar/{ekran}/taslak', [EkranTasarimController::class, 'taslagiKaydet'])
                ->name('ekranlar.taslak.kaydet');
            Route::post('/ekranlar/{ekran}/yayinla', [EkranTasarimController::class, 'yayinla'])
                ->name('ekranlar.yayinla');
            Route::post('/ekranlar/{ekran}/surumler/{surum}/geri-al', [EkranTasarimController::class, 'geriAl'])
                ->whereNumber('surum')
                ->name('ekranlar.surumler.geri-al');
        });

        // e-Fatura uçlarında fatura / parti kimliği en çok 18 hane: `int` parametreye
        // sığmayan kimlik 500 değil 404 (inceleme A-5)
        //
        // Tüm Faturalar: bütün kaynakların (İzibiz, Protel, Logo, e-Arşiv) GELEN
        // faturalarının birleşik listesi (kapsam sağlayıcı başına aktif tanım, statik
        // kaynaklar her zaman). Kendi izinleri; önce görüntüleme istenir
        Route::middleware('can:tum_faturalar.goruntule')->group(function (): void {
            Route::get('/tum-faturalar/faturalar', [TumFaturalarController::class, 'index'])
                ->name('tum_faturalar.faturalar');
            Route::get('/tum-faturalar/faturalar/excel', [TumFaturalarController::class, 'excel'])
                ->middleware(['can:tum_faturalar.disari_aktar', 'throttle:efatura-excel'])
                ->name('tum_faturalar.faturalar.excel');
            Route::get('/tum-faturalar/faturalar/{fatura}/pdf', [TumFaturalarController::class, 'pdf'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware(['can:tum_faturalar.pdf', 'throttle:efatura-pdf'])
                ->name('tum_faturalar.faturalar.pdf');
            Route::get('/tum-faturalar/faturalar/{fatura}/xml', [TumFaturalarController::class, 'xml'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware(['can:tum_faturalar.pdf', 'throttle:efatura-pdf'])
                ->name('tum_faturalar.faturalar.xml');
            Route::put('/tum-faturalar/faturalar/{fatura}/red', [TumFaturalarController::class, 'red'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware('can:tum_faturalar.red')
                ->name('tum_faturalar.faturalar.red');
            Route::put('/tum-faturalar/faturalar/{fatura}/islendi', [TumFaturalarController::class, 'islendi'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware('can:tum_faturalar.isle')
                ->name('tum_faturalar.faturalar.islendi');
            Route::put('/tum-faturalar/faturalar/{fatura}/sube', [TumFaturalarController::class, 'sube'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware('can:tum_faturalar.sube')
                ->name('tum_faturalar.faturalar.sube');
            Route::get('/tum-faturalar/faturalar/{fatura}/gecmis', [TumFaturalarController::class, 'gecmis'])
                ->where('fatura', '[0-9]{1,18}')
                ->name('tum_faturalar.faturalar.gecmis');
        });

        // e-Fatura panosu (EK-09): portal bazında sayılar; kapsam Tüm Faturalar'la aynı
        Route::middleware('can:efatura_panosu.goruntule')->group(function (): void {
            Route::get('/efatura/pano', [EFaturaPanosuController::class, 'index'])
                ->name('efatura.pano');
            Route::get('/efatura/pano/firmalar', [EFaturaPanosuController::class, 'firmalar'])
                ->name('efatura.pano.firmalar');
            Route::get('/efatura/pano/firmalar/excel', [EFaturaPanosuController::class, 'firmalarExcel'])
                ->middleware('throttle:efatura-excel')
                ->name('efatura.pano.firmalar.excel');
        });

        // e-Fatura işlem geçmişi (EK-03): elle işlemlerin kullanıcı bazlı listesi
        Route::get('/efatura/islem-gecmisi', [EFaturaIslemGecmisiController::class, 'index'])
            ->middleware('can:efatura_islem_gecmisi.goruntule')
            ->name('efatura.islem-gecmisi');

        // e-Fatura ekranları (EFAT-11) — kapsam aktif entegratör hesabı; izinler EFAT-18.
        // Her uç önce görüntüleme iznini ister: PDF/Excel/senkron izni tek başına
        // listeyi görmeyen birine verinin tamamını açmaz.
        Route::middleware('can:efatura.goruntule')->group(function (): void {
            Route::get('/efatura/durum', [EFaturaSenkronController::class, 'durum'])
                ->name('efatura.durum');
            Route::get('/efatura/{yon}/faturalar', [EFaturaController::class, 'index'])
                ->whereIn('yon', ['gelen', 'giden'])
                ->name('efatura.faturalar');
            Route::get('/efatura/{yon}/faturalar/excel', [EFaturaController::class, 'excel'])
                ->whereIn('yon', ['gelen', 'giden'])
                ->middleware(['can:efatura.disari_aktar', 'throttle:efatura-excel'])
                ->name('efatura.faturalar.excel');
            Route::get('/efatura/faturalar/{fatura}/pdf', [EFaturaController::class, 'pdf'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware(['can:efatura.pdf', 'throttle:efatura-pdf'])
                ->name('efatura.faturalar.pdf');
            Route::get('/efatura/faturalar/{fatura}/xml', [EFaturaController::class, 'xml'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware(['can:efatura.pdf', 'throttle:efatura-pdf'])
                ->name('efatura.faturalar.xml');
            Route::put('/efatura/faturalar/{fatura}/gizli', [EFaturaController::class, 'gizle'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware('can:efatura.gizle')
                ->name('efatura.faturalar.gizle');
            // "SAP (Manuel İşle)" ve RED yalnız eMOR'da tutulur; İzibiz'e istek gitmez
            Route::put('/efatura/faturalar/{fatura}/islendi', [EFaturaController::class, 'islendi'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware('can:efatura.isle')
                ->name('efatura.faturalar.islendi');
            Route::put('/efatura/faturalar/{fatura}/red', [EFaturaController::class, 'red'])
                ->where('fatura', '[0-9]{1,18}')
                ->middleware('can:efatura.red')
                ->name('efatura.faturalar.red');
            Route::get('/efatura/faturalar/{fatura}/gecmis', [EFaturaController::class, 'gecmis'])
                ->where('fatura', '[0-9]{1,18}')
                ->name('efatura.faturalar.gecmis');
            Route::post('/efatura/senkron', [EFaturaSenkronController::class, 'baslat'])
                ->middleware('can:efatura.senkron')
                ->name('efatura.senkron');
            // "ERP Senkronla": eMOR (ERP'ye işlendi mi) hemen tazelenir
            Route::post('/efatura/erp-senkron', [EFaturaSenkronController::class, 'erpEslestir'])
                ->middleware(['can:efatura.senkron', 'throttle:efatura-erp'])
                ->name('efatura.erp-senkron');
        });

        // Protel Gelen Faturalar — otelin posta kutusu (PRT-12). Aynı denetleyiciler,
        // `saglayici=protel` varsayılanıyla: kapsam aktif PROTEL tanımı. Yalnız gelen;
        // XML, gizleme ve "ERP Senkronla" yok. Ayrı izinler (PRT-10).
        Route::middleware('can:protel_faturalari.goruntule')->group(function (): void {
            Route::get('/protel/durum', [EFaturaSenkronController::class, 'durum'])
                ->defaults('saglayici', 'protel')
                ->name('protel.durum');
            Route::get('/protel/{yon}/faturalar', [EFaturaController::class, 'index'])
                ->whereIn('yon', ['gelen'])
                ->defaults('saglayici', 'protel')
                ->name('protel.faturalar');
            Route::get('/protel/{yon}/faturalar/excel', [EFaturaController::class, 'excel'])
                ->whereIn('yon', ['gelen'])
                ->defaults('saglayici', 'protel')
                ->middleware(['can:protel_faturalari.disari_aktar', 'throttle:efatura-excel'])
                ->name('protel.faturalar.excel');
            Route::get('/protel/faturalar/{fatura}/pdf', [EFaturaController::class, 'pdf'])
                ->where('fatura', '[0-9]{1,18}')
                ->defaults('saglayici', 'protel')
                ->middleware(['can:protel_faturalari.pdf', 'throttle:efatura-pdf'])
                ->name('protel.faturalar.pdf');
            // "İşlendi" işareti yalnız eMOR'da (sap_islendi); Protel'e istek gitmez
            Route::put('/protel/faturalar/{fatura}/islendi', [EFaturaController::class, 'islendi'])
                ->where('fatura', '[0-9]{1,18}')
                ->defaults('saglayici', 'protel')
                ->middleware('can:protel_faturalari.isle')
                ->name('protel.faturalar.islendi');
            Route::put('/protel/faturalar/{fatura}/red', [EFaturaController::class, 'red'])
                ->where('fatura', '[0-9]{1,18}')
                ->defaults('saglayici', 'protel')
                ->middleware('can:protel_faturalari.red')
                ->name('protel.faturalar.red');
            Route::get('/protel/faturalar/{fatura}/gecmis', [EFaturaController::class, 'gecmis'])
                ->where('fatura', '[0-9]{1,18}')
                ->defaults('saglayici', 'protel')
                ->name('protel.faturalar.gecmis');
            Route::post('/protel/senkron', [EFaturaSenkronController::class, 'baslat'])
                ->defaults('saglayici', 'protel')
                ->middleware('can:protel_faturalari.senkron')
                ->name('protel.senkron');
        });

        // Statik kaynaklar (EK-07, EK-08): Logo Gelen Faturalar ve e-Arşiv / e-SMM.
        // Aynı denetleyiciler, `saglayici` varsayılanıyla: kapsam statik tanım.
        // Senkron, XML ve PDF yok (belgenin aslı elimizde değil). RED'e çekme ve
        // "SAP (Manuel İşle)" yalnız eMOR'da tutulur (kullanıcı isteği 2026-11-26).
        // Veri Excel içe aktarımıyla ya da kopyala-yapıştırla gelir (EK-06).
        foreach (['logo' => 'logo_faturalari', 'earsiv' => 'earsiv_faturalari'] as $onEk => $izin) {
            Route::middleware("can:{$izin}.goruntule")->group(function () use ($onEk, $izin): void {
                Route::get("/{$onEk}/{yon}/faturalar", [EFaturaController::class, 'index'])
                    ->whereIn('yon', ['gelen'])
                    ->defaults('saglayici', $onEk)
                    ->name("{$onEk}.faturalar");
                Route::get("/{$onEk}/{yon}/faturalar/excel", [EFaturaController::class, 'excel'])
                    ->whereIn('yon', ['gelen'])
                    ->defaults('saglayici', $onEk)
                    ->middleware(["can:{$izin}.disari_aktar", 'throttle:efatura-excel'])
                    ->name("{$onEk}.faturalar.excel");
                Route::put("/{$onEk}/faturalar/{fatura}/islendi", [EFaturaController::class, 'islendi'])
                    ->where('fatura', '[0-9]{1,18}')
                    ->defaults('saglayici', $onEk)
                    ->middleware("can:{$izin}.isle")
                    ->name("{$onEk}.faturalar.islendi");
                Route::put("/{$onEk}/faturalar/{fatura}/red", [EFaturaController::class, 'red'])
                    ->where('fatura', '[0-9]{1,18}')
                    ->defaults('saglayici', $onEk)
                    ->middleware("can:{$izin}.red")
                    ->name("{$onEk}.faturalar.red");
                Route::get("/{$onEk}/faturalar/{fatura}/gecmis", [EFaturaController::class, 'gecmis'])
                    ->where('fatura', '[0-9]{1,18}')
                    ->defaults('saglayici', $onEk)
                    ->name("{$onEk}.faturalar.gecmis");
                // Excel içe aktarımı (EK-06): kontrol → kaydet; partiler ve geri alma.
                // Kontrol ve kayıt Excel'i okur: hız sınırlı (Kesinti içe aktarımı gibi)
                Route::get("/{$onEk}/ice-aktar/kolonlar", [EFaturaIceAktarimController::class, 'kolonlar'])
                    ->defaults('saglayici', $onEk)
                    ->middleware("can:{$izin}.ice_aktar")
                    ->name("{$onEk}.ice-aktar.kolonlar");
                Route::post("/{$onEk}/ice-aktar/kontrol", [EFaturaIceAktarimController::class, 'kontrol'])
                    ->defaults('saglayici', $onEk)
                    ->middleware(["can:{$izin}.ice_aktar", 'throttle:efatura-ice-aktarim'])
                    ->name("{$onEk}.ice-aktar.kontrol");
                Route::post("/{$onEk}/ice-aktar", [EFaturaIceAktarimController::class, 'kaydet'])
                    ->defaults('saglayici', $onEk)
                    ->middleware(["can:{$izin}.ice_aktar", 'throttle:efatura-ice-aktarim'])
                    ->name("{$onEk}.ice-aktar");
                Route::get("/{$onEk}/yuklemeler", [EFaturaIceAktarimController::class, 'index'])
                    ->defaults('saglayici', $onEk)
                    ->name("{$onEk}.yuklemeler");
                Route::delete("/{$onEk}/yuklemeler/{yukleme}", [EFaturaIceAktarimController::class, 'geriAl'])
                    ->where('yukleme', '[0-9]{1,18}')
                    ->defaults('saglayici', $onEk)
                    ->middleware("can:{$izin}.ice_aktar")
                    ->name("{$onEk}.yuklemeler.geri-al");
            });
        }

        // Kesinti Yönetimi → Kesinti Türleri. Modülün verisi ERP'de değil,
        // uygulamanın PostgreSQL'indedir
        Route::get('/kesinti/turler', [KesintiTuruController::class, 'index'])
            ->middleware('can:kesinti_turleri.goruntule')
            ->name('kesinti.turler');
        Route::middleware('can:kesinti_turleri.guncelle')->group(function (): void {
            Route::post('/kesinti/turler', [KesintiTuruController::class, 'store'])
                ->name('kesinti.turler.store');
            Route::put('/kesinti/turler/{kesintiTuru}', [KesintiTuruController::class, 'update'])
                ->whereNumber('kesintiTuru')
                ->name('kesinti.turler.update');
            Route::delete('/kesinti/turler/{kesintiTuru}', [KesintiTuruController::class, 'destroy'])
                ->whereNumber('kesintiTuru')
                ->name('kesinti.turler.destroy');
        });

        // Kesinti Yönetimi → Projeler: elle tanım + canlı ERP'den aktarım
        // (önce önizleme, sonra seçilenlerin kaydı)
        Route::get('/kesinti/projeler', [ProjeController::class, 'index'])
            ->middleware('can:projeler.goruntule')
            ->name('kesinti.projeler');
        Route::middleware('can:projeler.guncelle')->group(function (): void {
            Route::post('/kesinti/projeler', [ProjeController::class, 'store'])
                ->name('kesinti.projeler.store');
            Route::put('/kesinti/projeler/{proje}', [ProjeController::class, 'update'])
                ->whereNumber('proje')
                ->name('kesinti.projeler.update');
            Route::delete('/kesinti/projeler/{proje}', [ProjeController::class, 'destroy'])
                ->whereNumber('proje')
                ->name('kesinti.projeler.destroy');
            Route::get('/kesinti/projeler/erp', [ErpProjeController::class, 'index'])
                ->middleware('throttle:erp-aktarim')
                ->name('kesinti.projeler.erp');
            Route::post('/kesinti/projeler/erp', [ErpProjeController::class, 'store'])
                ->middleware('throttle:erp-aktarim')
                ->name('kesinti.projeler.erp.store');
        });

        // Kesinti Yönetimi → Para Birimleri (Excel'deki PARA BİRİMİ koduyla eşleşir)
        Route::get('/kesinti/para-birimleri', [ParaBirimiController::class, 'index'])
            ->middleware('can:para_birimleri.goruntule')
            ->name('kesinti.para-birimleri');
        Route::middleware('can:para_birimleri.guncelle')->group(function (): void {
            Route::post('/kesinti/para-birimleri', [ParaBirimiController::class, 'store'])
                ->name('kesinti.para-birimleri.store');
            Route::put('/kesinti/para-birimleri/{paraBirimi}', [ParaBirimiController::class, 'update'])
                ->whereNumber('paraBirimi')
                ->name('kesinti.para-birimleri.update');
            Route::delete('/kesinti/para-birimleri/{paraBirimi}', [ParaBirimiController::class, 'destroy'])
                ->whereNumber('paraBirimi')
                ->name('kesinti.para-birimleri.destroy');
        });

        // Kesinti icmal formlarının seçim listeleri (tür, taşeron, proje, para birimi)
        Route::get('/kesinti/secenekler', [KesintiSecenekController::class, 'index'])
            ->middleware('can:kesinti-secenekleri')
            ->name('kesinti.secenekler');

        // Kesinti Yönetimi → Tüm Kesintiler: bütün icmallerin ortak kolonları tek
        // listede; yalnız rapor (liste, özet sekmeleri, Excel'e aktarım)
        Route::middleware('can:tum_kesintiler.goruntule')->group(function (): void {
            Route::get('/kesinti/tumu', [TumKesintilerController::class, 'index'])
                ->name('kesinti.tumu');
            Route::get('/kesinti/tumu/excel', [TumKesintilerController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.tumu.excel');
            Route::get('/kesinti/tumu/pivot/{pivot}', [TumKesintilerController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.tumu.pivot');
            Route::get('/kesinti/tumu/filtre-secenekleri', [TumKesintilerController::class, 'filtreSecenekleri'])
                ->name('kesinti.tumu.filtre-secenekleri');
        });

        // Kesinti Yönetimi → Kesinti Özeti: Tüm Kesintiler'den özet ve dağılım
        // raporu (ERP okunmaz); yalnız rapor
        Route::middleware('can:kesinti_ozeti.goruntule')->group(function (): void {
            Route::get('/kesinti/ozet', [KesintiOzetiController::class, 'index'])
                ->name('kesinti.ozet');
            Route::get('/kesinti/ozet/excel', [KesintiOzetiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.ozet.excel');
            Route::get('/kesinti/ozet/secenekler', [KesintiOzetiController::class, 'secenekler'])
                ->name('kesinti.ozet.secenekler');
        });

        // Kesinti Yönetimi → Pivot: taşeron + proje başına kesinti
        // türlerinin kalanı yan yana; yalnız rapor
        Route::middleware('can:pivot.goruntule')->group(function (): void {
            Route::get('/kesinti/pivot', [PivotController::class, 'index'])
                ->name('kesinti.pivot');
            Route::get('/kesinti/pivot/excel', [PivotController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.pivot.excel');
            Route::get('/kesinti/pivot/secenekler', [PivotController::class, 'secenekler'])
                ->name('kesinti.pivot.secenekler');
            // Hücreye tıklanınca: o taşeron + proje (+ tür) kesintilerinin PDF ekstresi
            Route::get('/kesinti/pivot/ekstre', [PivotController::class, 'ekstre'])
                ->middleware('throttle:kesinti-ekstre')
                ->name('kesinti.pivot.ekstre');
        });

        // Kesinti Yönetimi → İşgücü Kesintileri: liste + elle giriş + Excel/yapıştırma
        // içe aktarımı (her yükleme bir parti; parti satırlarıyla geri alınır)
        Route::middleware('can:isgucu_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/isgucu', [IsgucuKesintisiController::class, 'index'])
                ->name('kesinti.isgucu');
            Route::get('/kesinti/isgucu/yuklemeler', [IsgucuYuklemeController::class, 'index'])
                ->name('kesinti.isgucu.yuklemeler');
            Route::get('/kesinti/isgucu/excel', [IsgucuKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.isgucu.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, vasıf, mesai türü, tarih)
            Route::get('/kesinti/isgucu/pivot/{pivot}', [IsgucuKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.isgucu.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/isgucu/filtre-secenekleri', [IsgucuKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.isgucu.filtre-secenekleri');
        });
        Route::middleware('can:isgucu_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/isgucu', [IsgucuKesintisiController::class, 'store'])
                ->name('kesinti.isgucu.store');
            Route::put('/kesinti/isgucu/{kesinti}', [IsgucuKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.isgucu.update');
            Route::delete('/kesinti/isgucu/{kesinti}', [IsgucuKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.isgucu.destroy');
            Route::get('/kesinti/isgucu/yuklemeler/kolonlar', [IsgucuYuklemeController::class, 'kolonlar'])
                ->name('kesinti.isgucu.yuklemeler.kolonlar');
            Route::post('/kesinti/isgucu/yuklemeler/onizle', [IsgucuYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.isgucu.yuklemeler.onizle');
            Route::post('/kesinti/isgucu/yuklemeler', [IsgucuYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.isgucu.yuklemeler.store');
            Route::delete('/kesinti/isgucu/yuklemeler/{yukleme}', [IsgucuYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.isgucu.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → Kamp (oda) Kesintileri (İşgücü ile aynı akış)
        Route::middleware('can:kamp_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/kamp', [KampKesintisiController::class, 'index'])
                ->name('kesinti.kamp');
            Route::get('/kesinti/kamp/yuklemeler', [KampYuklemeController::class, 'index'])
                ->name('kesinti.kamp.yuklemeler');
            Route::get('/kesinti/kamp/excel', [KampKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.kamp.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje)
            Route::get('/kesinti/kamp/pivot/{pivot}', [KampKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.kamp.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/kamp/filtre-secenekleri', [KampKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.kamp.filtre-secenekleri');
        });
        Route::middleware('can:kamp_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/kamp', [KampKesintisiController::class, 'store'])
                ->name('kesinti.kamp.store');
            Route::put('/kesinti/kamp/{kesinti}', [KampKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.kamp.update');
            Route::delete('/kesinti/kamp/{kesinti}', [KampKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.kamp.destroy');
            Route::get('/kesinti/kamp/yuklemeler/kolonlar', [KampYuklemeController::class, 'kolonlar'])
                ->name('kesinti.kamp.yuklemeler.kolonlar');
            Route::post('/kesinti/kamp/yuklemeler/onizle', [KampYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.kamp.yuklemeler.onizle');
            Route::post('/kesinti/kamp/yuklemeler', [KampYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.kamp.yuklemeler.store');
            Route::delete('/kesinti/kamp/yuklemeler/{yukleme}', [KampYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.kamp.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → Makina Ekipman Kesintileri (İşgücü ile aynı akış)
        Route::middleware('can:makina_ekipman_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/makina-ekipman', [MakinaEkipmanKesintisiController::class, 'index'])
                ->name('kesinti.makina-ekipman');
            Route::get('/kesinti/makina-ekipman/yuklemeler', [MakinaEkipmanYuklemeController::class, 'index'])
                ->name('kesinti.makina-ekipman.yuklemeler');
            Route::get('/kesinti/makina-ekipman/excel', [MakinaEkipmanKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.makina-ekipman.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, makina, disiplin, tarih)
            Route::get('/kesinti/makina-ekipman/pivot/{pivot}', [MakinaEkipmanKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.makina-ekipman.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/makina-ekipman/filtre-secenekleri', [MakinaEkipmanKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.makina-ekipman.filtre-secenekleri');
        });
        Route::middleware('can:makina_ekipman_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/makina-ekipman', [MakinaEkipmanKesintisiController::class, 'store'])
                ->name('kesinti.makina-ekipman.store');
            Route::put('/kesinti/makina-ekipman/{kesinti}', [MakinaEkipmanKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.makina-ekipman.update');
            Route::delete('/kesinti/makina-ekipman/{kesinti}', [MakinaEkipmanKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.makina-ekipman.destroy');
            Route::get('/kesinti/makina-ekipman/yuklemeler/kolonlar', [MakinaEkipmanYuklemeController::class, 'kolonlar'])
                ->name('kesinti.makina-ekipman.yuklemeler.kolonlar');
            Route::post('/kesinti/makina-ekipman/yuklemeler/onizle', [MakinaEkipmanYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.makina-ekipman.yuklemeler.onizle');
            Route::post('/kesinti/makina-ekipman/yuklemeler', [MakinaEkipmanYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.makina-ekipman.yuklemeler.store');
            Route::delete('/kesinti/makina-ekipman/yuklemeler/{yukleme}', [MakinaEkipmanYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.makina-ekipman.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → Tutanak Kesintisi (İşgücü ile aynı akış)
        Route::middleware('can:tutanak_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/tutanak', [TutanakKesintisiController::class, 'index'])
                ->name('kesinti.tutanak');
            Route::get('/kesinti/tutanak/yuklemeler', [TutanakYuklemeController::class, 'index'])
                ->name('kesinti.tutanak.yuklemeler');
            Route::get('/kesinti/tutanak/excel', [TutanakKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.tutanak.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, tarih)
            Route::get('/kesinti/tutanak/pivot/{pivot}', [TutanakKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.tutanak.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/tutanak/filtre-secenekleri', [TutanakKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.tutanak.filtre-secenekleri');
        });
        Route::middleware('can:tutanak_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/tutanak', [TutanakKesintisiController::class, 'store'])
                ->name('kesinti.tutanak.store');
            Route::put('/kesinti/tutanak/{kesinti}', [TutanakKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.tutanak.update');
            Route::delete('/kesinti/tutanak/{kesinti}', [TutanakKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.tutanak.destroy');
            Route::get('/kesinti/tutanak/yuklemeler/kolonlar', [TutanakYuklemeController::class, 'kolonlar'])
                ->name('kesinti.tutanak.yuklemeler.kolonlar');
            Route::post('/kesinti/tutanak/yuklemeler/onizle', [TutanakYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.tutanak.yuklemeler.onizle');
            Route::post('/kesinti/tutanak/yuklemeler', [TutanakYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.tutanak.yuklemeler.store');
            Route::delete('/kesinti/tutanak/yuklemeler/{yukleme}', [TutanakYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.tutanak.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → Yemek Kesintisi (İşgücü ile aynı akış)
        Route::middleware('can:yemek_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/yemek', [YemekKesintisiController::class, 'index'])
                ->name('kesinti.yemek');
            Route::get('/kesinti/yemek/yuklemeler', [YemekYuklemeController::class, 'index'])
                ->name('kesinti.yemek.yuklemeler');
            Route::get('/kesinti/yemek/excel', [YemekKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.yemek.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, tarih)
            Route::get('/kesinti/yemek/pivot/{pivot}', [YemekKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.yemek.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/yemek/filtre-secenekleri', [YemekKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.yemek.filtre-secenekleri');
        });
        Route::middleware('can:yemek_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/yemek', [YemekKesintisiController::class, 'store'])
                ->name('kesinti.yemek.store');
            Route::put('/kesinti/yemek/{kesinti}', [YemekKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.yemek.update');
            Route::delete('/kesinti/yemek/{kesinti}', [YemekKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.yemek.destroy');
            Route::get('/kesinti/yemek/yuklemeler/kolonlar', [YemekYuklemeController::class, 'kolonlar'])
                ->name('kesinti.yemek.yuklemeler.kolonlar');
            Route::post('/kesinti/yemek/yuklemeler/onizle', [YemekYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.yemek.yuklemeler.onizle');
            Route::post('/kesinti/yemek/yuklemeler', [YemekYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.yemek.yuklemeler.store');
            Route::delete('/kesinti/yemek/yuklemeler/{yukleme}', [YemekYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.yemek.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → OSGB Kesintisi (İşgücü ile aynı akış)
        Route::middleware('can:osgb_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/osgb', [OsgbKesintisiController::class, 'index'])
                ->name('kesinti.osgb');
            Route::get('/kesinti/osgb/yuklemeler', [OsgbYuklemeController::class, 'index'])
                ->name('kesinti.osgb.yuklemeler');
            Route::get('/kesinti/osgb/excel', [OsgbKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.osgb.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, tarih)
            Route::get('/kesinti/osgb/pivot/{pivot}', [OsgbKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.osgb.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/osgb/filtre-secenekleri', [OsgbKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.osgb.filtre-secenekleri');
        });
        Route::middleware('can:osgb_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/osgb', [OsgbKesintisiController::class, 'store'])
                ->name('kesinti.osgb.store');
            Route::put('/kesinti/osgb/{kesinti}', [OsgbKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.osgb.update');
            Route::delete('/kesinti/osgb/{kesinti}', [OsgbKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.osgb.destroy');
            Route::get('/kesinti/osgb/yuklemeler/kolonlar', [OsgbYuklemeController::class, 'kolonlar'])
                ->name('kesinti.osgb.yuklemeler.kolonlar');
            Route::post('/kesinti/osgb/yuklemeler/onizle', [OsgbYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.osgb.yuklemeler.onizle');
            Route::post('/kesinti/osgb/yuklemeler', [OsgbYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.osgb.yuklemeler.store');
            Route::delete('/kesinti/osgb/yuklemeler/{yukleme}', [OsgbYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.osgb.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → Tetkik Kesintisi (İşgücü ile aynı akış)
        Route::middleware('can:tetkik_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/tetkik', [TetkikKesintisiController::class, 'index'])
                ->name('kesinti.tetkik');
            Route::get('/kesinti/tetkik/yuklemeler', [TetkikYuklemeController::class, 'index'])
                ->name('kesinti.tetkik.yuklemeler');
            Route::get('/kesinti/tetkik/excel', [TetkikKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.tetkik.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, tarih)
            Route::get('/kesinti/tetkik/pivot/{pivot}', [TetkikKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.tetkik.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/tetkik/filtre-secenekleri', [TetkikKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.tetkik.filtre-secenekleri');
        });
        Route::middleware('can:tetkik_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/tetkik', [TetkikKesintisiController::class, 'store'])
                ->name('kesinti.tetkik.store');
            Route::put('/kesinti/tetkik/{kesinti}', [TetkikKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.tetkik.update');
            Route::delete('/kesinti/tetkik/{kesinti}', [TetkikKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.tetkik.destroy');
            Route::get('/kesinti/tetkik/yuklemeler/kolonlar', [TetkikYuklemeController::class, 'kolonlar'])
                ->name('kesinti.tetkik.yuklemeler.kolonlar');
            Route::post('/kesinti/tetkik/yuklemeler/onizle', [TetkikYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.tetkik.yuklemeler.onizle');
            Route::post('/kesinti/tetkik/yuklemeler', [TetkikYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.tetkik.yuklemeler.store');
            Route::delete('/kesinti/tetkik/yuklemeler/{yukleme}', [TetkikYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.tetkik.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → İSG Ceza Kesintisi (İşgücü ile aynı akış)
        Route::middleware('can:isg_ceza_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/isg-ceza', [IsgCezaKesintisiController::class, 'index'])
                ->name('kesinti.isg-ceza');
            Route::get('/kesinti/isg-ceza/yuklemeler', [IsgCezaYuklemeController::class, 'index'])
                ->name('kesinti.isg-ceza.yuklemeler');
            Route::get('/kesinti/isg-ceza/excel', [IsgCezaKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.isg-ceza.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, tarih)
            Route::get('/kesinti/isg-ceza/pivot/{pivot}', [IsgCezaKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.isg-ceza.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/isg-ceza/filtre-secenekleri', [IsgCezaKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.isg-ceza.filtre-secenekleri');
        });
        Route::middleware('can:isg_ceza_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/isg-ceza', [IsgCezaKesintisiController::class, 'store'])
                ->name('kesinti.isg-ceza.store');
            Route::put('/kesinti/isg-ceza/{kesinti}', [IsgCezaKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.isg-ceza.update');
            Route::delete('/kesinti/isg-ceza/{kesinti}', [IsgCezaKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.isg-ceza.destroy');
            Route::get('/kesinti/isg-ceza/yuklemeler/kolonlar', [IsgCezaYuklemeController::class, 'kolonlar'])
                ->name('kesinti.isg-ceza.yuklemeler.kolonlar');
            Route::post('/kesinti/isg-ceza/yuklemeler/onizle', [IsgCezaYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.isg-ceza.yuklemeler.onizle');
            Route::post('/kesinti/isg-ceza/yuklemeler', [IsgCezaYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.isg-ceza.yuklemeler.store');
            Route::delete('/kesinti/isg-ceza/yuklemeler/{yukleme}', [IsgCezaYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.isg-ceza.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → Malzeme Kesintisi (İşgücü ile aynı akış)
        Route::middleware('can:malzeme_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/malzeme', [MalzemeKesintisiController::class, 'index'])
                ->name('kesinti.malzeme');
            Route::get('/kesinti/malzeme/yuklemeler', [MalzemeYuklemeController::class, 'index'])
                ->name('kesinti.malzeme.yuklemeler');
            Route::get('/kesinti/malzeme/excel', [MalzemeKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.malzeme.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, tarih)
            Route::get('/kesinti/malzeme/pivot/{pivot}', [MalzemeKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.malzeme.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/malzeme/filtre-secenekleri', [MalzemeKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.malzeme.filtre-secenekleri');
        });
        Route::middleware('can:malzeme_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/malzeme', [MalzemeKesintisiController::class, 'store'])
                ->name('kesinti.malzeme.store');
            Route::put('/kesinti/malzeme/{kesinti}', [MalzemeKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.malzeme.update');
            Route::delete('/kesinti/malzeme/{kesinti}', [MalzemeKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.malzeme.destroy');
            Route::get('/kesinti/malzeme/yuklemeler/kolonlar', [MalzemeYuklemeController::class, 'kolonlar'])
                ->name('kesinti.malzeme.yuklemeler.kolonlar');
            Route::post('/kesinti/malzeme/yuklemeler/onizle', [MalzemeYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.malzeme.yuklemeler.onizle');
            Route::post('/kesinti/malzeme/yuklemeler', [MalzemeYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.malzeme.yuklemeler.store');
            Route::delete('/kesinti/malzeme/yuklemeler/{yukleme}', [MalzemeYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.malzeme.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → Personel Kart Basım Kesintisi (İşgücü ile aynı akış)
        Route::middleware('can:kart_basim_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/kart-basim', [KartBasimKesintisiController::class, 'index'])
                ->name('kesinti.kart-basim');
            Route::get('/kesinti/kart-basim/yuklemeler', [KartBasimYuklemeController::class, 'index'])
                ->name('kesinti.kart-basim.yuklemeler');
            Route::get('/kesinti/kart-basim/excel', [KartBasimKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.kart-basim.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, tarih)
            Route::get('/kesinti/kart-basim/pivot/{pivot}', [KartBasimKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.kart-basim.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/kart-basim/filtre-secenekleri', [KartBasimKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.kart-basim.filtre-secenekleri');
        });
        Route::middleware('can:kart_basim_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/kart-basim', [KartBasimKesintisiController::class, 'store'])
                ->name('kesinti.kart-basim.store');
            Route::put('/kesinti/kart-basim/{kesinti}', [KartBasimKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.kart-basim.update');
            Route::delete('/kesinti/kart-basim/{kesinti}', [KartBasimKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.kart-basim.destroy');
            Route::get('/kesinti/kart-basim/yuklemeler/kolonlar', [KartBasimYuklemeController::class, 'kolonlar'])
                ->name('kesinti.kart-basim.yuklemeler.kolonlar');
            Route::post('/kesinti/kart-basim/yuklemeler/onizle', [KartBasimYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.kart-basim.yuklemeler.onizle');
            Route::post('/kesinti/kart-basim/yuklemeler', [KartBasimYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.kart-basim.yuklemeler.store');
            Route::delete('/kesinti/kart-basim/yuklemeler/{yukleme}', [KartBasimYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.kart-basim.yuklemeler.destroy');
        });

        // Kesinti Yönetimi → Kamp Malzeme Kesintileri (İşgücü ile aynı akış)
        Route::middleware('can:kamp_malzeme_kesintileri.goruntule')->group(function (): void {
            Route::get('/kesinti/kamp-malzeme', [KampMalzemeKesintisiController::class, 'index'])
                ->name('kesinti.kamp-malzeme');
            Route::get('/kesinti/kamp-malzeme/yuklemeler', [KampMalzemeYuklemeController::class, 'index'])
                ->name('kesinti.kamp-malzeme.yuklemeler');
            Route::get('/kesinti/kamp-malzeme/excel', [KampMalzemeKesintisiController::class, 'excel'])
                ->middleware('throttle:kesinti-excel')
                ->name('kesinti.kamp-malzeme.excel');
            // Özet sekmeleri (taşeron, yansıtma türü, proje, tarih)
            Route::get('/kesinti/kamp-malzeme/pivot/{pivot}', [KampMalzemeKesintisiController::class, 'pivot'])
                ->where('pivot', '[a-z_]+')
                ->name('kesinti.kamp-malzeme.pivot');
            // Taşeron / proje filtreleri: yalnız bu ekranın kayıtlarındakiler
            Route::get('/kesinti/kamp-malzeme/filtre-secenekleri', [KampMalzemeKesintisiController::class, 'filtreSecenekleri'])
                ->name('kesinti.kamp-malzeme.filtre-secenekleri');
        });
        Route::middleware('can:kamp_malzeme_kesintileri.guncelle')->group(function (): void {
            Route::post('/kesinti/kamp-malzeme', [KampMalzemeKesintisiController::class, 'store'])
                ->name('kesinti.kamp-malzeme.store');
            Route::put('/kesinti/kamp-malzeme/{kesinti}', [KampMalzemeKesintisiController::class, 'update'])
                ->whereNumber('kesinti')
                ->name('kesinti.kamp-malzeme.update');
            Route::delete('/kesinti/kamp-malzeme/{kesinti}', [KampMalzemeKesintisiController::class, 'destroy'])
                ->whereNumber('kesinti')
                ->name('kesinti.kamp-malzeme.destroy');
            Route::get('/kesinti/kamp-malzeme/yuklemeler/kolonlar', [KampMalzemeYuklemeController::class, 'kolonlar'])
                ->name('kesinti.kamp-malzeme.yuklemeler.kolonlar');
            Route::post('/kesinti/kamp-malzeme/yuklemeler/onizle', [KampMalzemeYuklemeController::class, 'onizle'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.kamp-malzeme.yuklemeler.onizle');
            Route::post('/kesinti/kamp-malzeme/yuklemeler', [KampMalzemeYuklemeController::class, 'store'])
                ->middleware('throttle:kesinti-ice-aktarim')
                ->name('kesinti.kamp-malzeme.yuklemeler.store');
            Route::delete('/kesinti/kamp-malzeme/yuklemeler/{yukleme}', [KampMalzemeYuklemeController::class, 'destroy'])
                ->whereNumber('yukleme')
                ->name('kesinti.kamp-malzeme.yuklemeler.destroy');
        });

        // Raporlar: ERP rapor proc'ları (ErpRaporController; liste ve Excel her
        // seferinde proc'u çalıştırır)
        // ERP Kesinti Kontrolü: kesinti icmalleri + iki ERP raporu, taşeron / proje / para bazında
        Route::middleware('can:erp_kesinti_kontrolu.goruntule')->group(function (): void {
            Route::get('/raporlar/erp-kesinti-kontrolu', [ErpKesintiKontroluController::class, 'index'])
                ->middleware('throttle:erp-rapor')
                ->name('raporlar.erp-kesinti-kontrolu');
            Route::post('/raporlar/erp-kesinti-kontrolu/excel', [ErpKesintiKontroluController::class, 'excel'])
                ->middleware('throttle:erp-rapor')
                ->name('raporlar.erp-kesinti-kontrolu.excel');
            Route::get('/raporlar/erp-kesinti-kontrolu/secenekler', [ErpKesintiKontroluController::class, 'secenekler'])
                ->name('raporlar.erp-kesinti-kontrolu.secenekler');
        });
        Route::middleware('can:taseron_hakedisleri.goruntule')->group(function (): void {
            Route::get('/raporlar/taseron-hakedisleri', [TaseronHakedisleriController::class, 'index'])
                ->middleware('throttle:erp-rapor')
                ->name('raporlar.taseron-hakedisleri');
            // Excel'e Aktar: ekranda süzülen satırların anahtarları gövdede (POST)
            Route::post('/raporlar/taseron-hakedisleri/excel', [TaseronHakedisleriController::class, 'excel'])
                ->middleware('throttle:erp-rapor')
                ->name('raporlar.taseron-hakedisleri.excel');
            // Proje kodu / firma adı süzgeçleri: canlı ERP'nin WEB_ERP_* view'ları
            Route::get('/raporlar/taseron-hakedisleri/secenekler', [TaseronHakedisleriController::class, 'secenekler'])
                ->name('raporlar.taseron-hakedisleri.secenekler');
        });
        Route::middleware('can:gider_yansitma_faturalari.goruntule')->group(function (): void {
            Route::get('/raporlar/gider-yansitma-faturalari', [GiderYansitmaFaturalariController::class, 'index'])
                ->middleware('throttle:erp-rapor')
                ->name('raporlar.gider-yansitma-faturalari');
            Route::post('/raporlar/gider-yansitma-faturalari/excel', [GiderYansitmaFaturalariController::class, 'excel'])
                ->middleware('throttle:erp-rapor')
                ->name('raporlar.gider-yansitma-faturalari.excel');
            Route::get('/raporlar/gider-yansitma-faturalari/secenekler', [GiderYansitmaFaturalariController::class, 'secenekler'])
                ->name('raporlar.gider-yansitma-faturalari.secenekler');
        });
        // Gelen Fatura Raporu: satırlar uygulamanın tablolarından (ERP okunmaz)
        Route::middleware('can:gelen_fatura_raporu.goruntule')->group(function (): void {
            Route::get('/raporlar/gelen-fatura-raporu', [GelenFaturaRaporuController::class, 'index'])
                ->middleware('throttle:erp-rapor')
                ->name('raporlar.gelen-fatura-raporu');
            Route::post('/raporlar/gelen-fatura-raporu/excel', [GelenFaturaRaporuController::class, 'excel'])
                ->middleware('throttle:erp-rapor')
                ->name('raporlar.gelen-fatura-raporu.excel');
            Route::get('/raporlar/gelen-fatura-raporu/secenekler', [GelenFaturaRaporuController::class, 'secenekler'])
                ->name('raporlar.gelen-fatura-raporu.secenekler');
        });

        // Kesinti Yönetimi → Firmalar (taşeronlar): elle tanım + canlı ERP'den
        // aktarım (eşleşme GUID ya da VKN ile)
        Route::get('/kesinti/firmalar', [FirmaController::class, 'index'])
            ->middleware('can:firmalar.goruntule')
            ->name('kesinti.firmalar');
        // Excel'e Aktar: ekranda süzülüp sıralanmış firmaların kimlikleri gövdede (POST)
        Route::post('/kesinti/firmalar/excel', [FirmaController::class, 'excel'])
            ->middleware(['can:firmalar.goruntule', 'throttle:kesinti-excel'])
            ->name('kesinti.firmalar.excel');
        Route::middleware('can:firmalar.guncelle')->group(function (): void {
            Route::post('/kesinti/firmalar', [FirmaController::class, 'store'])
                ->name('kesinti.firmalar.store');
            Route::put('/kesinti/firmalar/{firma}', [FirmaController::class, 'update'])
                ->whereNumber('firma')
                ->name('kesinti.firmalar.update');
            Route::delete('/kesinti/firmalar/{firma}', [FirmaController::class, 'destroy'])
                ->whereNumber('firma')
                ->name('kesinti.firmalar.destroy');
            Route::get('/kesinti/firmalar/erp', [ErpFirmaController::class, 'index'])
                ->middleware('throttle:erp-aktarim')
                ->name('kesinti.firmalar.erp');
            Route::post('/kesinti/firmalar/erp', [ErpFirmaController::class, 'store'])
                ->middleware('throttle:erp-aktarim')
                ->name('kesinti.firmalar.erp.store');
        });

        // Header'daki Test/Canlı rozeti — her kullanıcıya yalnız ortam adı döner
        Route::get('/aktif-ortam', [SqlBaglantiController::class, 'aktifOrtam'])
            ->name('aktif-ortam');

        // Ayarlar ekranları: her ekran kendi görüntüle/güncelle izniyle
        // (App\Yetki\Izin::ekranlar). Sınama ve test maili de güncelleme sayılır.

        // Ayarlar → SQL Bağlantıları (Test/Canlı MSSQL tanımları + aktif ortam)
        Route::get('/ayarlar/sql-baglantilari', [SqlBaglantiController::class, 'index'])
            ->middleware('can:sql_baglantilari.goruntule')
            ->name('ayarlar.sql-baglantilari');
        Route::middleware('can:sql_baglantilari.guncelle')->group(function (): void {
            Route::post('/ayarlar/sql-baglantilari/aktif', [SqlBaglantiController::class, 'aktifYap'])
                ->name('ayarlar.sql-baglantilari.aktif');
            Route::put('/ayarlar/sql-baglantilari/{ortam}', [SqlBaglantiController::class, 'guncelle'])
                ->whereIn('ortam', ['test', 'canli'])
                ->name('ayarlar.sql-baglantilari.guncelle');
            Route::post('/ayarlar/sql-baglantilari/{ortam}/sina', [SqlBaglantiController::class, 'sina'])
                ->whereIn('ortam', ['test', 'canli'])
                ->middleware('throttle:sql-sina')
                ->name('ayarlar.sql-baglantilari.sina');
        });

        // Ayarlar → Entegratör Bağlantıları (Test/Canlı İzibiz tanımları);
        // aktif ortam SQL'den bağımsız seçilir (EFAT-15, S5)
        Route::get('/ayarlar/entegrator-baglantilari', [EntegratorBaglantiController::class, 'index'])
            ->middleware('can:entegrator_baglantilari.goruntule')
            ->name('ayarlar.entegrator-baglantilari');
        Route::middleware('can:entegrator_baglantilari.guncelle')->group(function (): void {
            Route::post('/ayarlar/entegrator-baglantilari/aktif', [EntegratorBaglantiController::class, 'aktifYap'])
                ->name('ayarlar.entegrator-baglantilari.aktif');
            Route::put('/ayarlar/entegrator-baglantilari/{ortam}', [EntegratorBaglantiController::class, 'guncelle'])
                ->whereIn('ortam', ['test', 'canli'])
                ->name('ayarlar.entegrator-baglantilari.guncelle');
            Route::post('/ayarlar/entegrator-baglantilari/{ortam}/sina', [EntegratorBaglantiController::class, 'sina'])
                ->whereIn('ortam', ['test', 'canli'])
                ->middleware('throttle:entegrator-sina')
                ->name('ayarlar.entegrator-baglantilari.sina');
            // Protel (otelin posta kutusu — PRT-03/05); liste yukarıdaki index'ten
            Route::post('/ayarlar/entegrator-baglantilari/protel/aktif', [ProtelBaglantiController::class, 'aktifYap'])
                ->name('ayarlar.entegrator-baglantilari.protel.aktif');
            Route::put('/ayarlar/entegrator-baglantilari/protel/{ortam}', [ProtelBaglantiController::class, 'guncelle'])
                ->whereIn('ortam', ['test', 'canli'])
                ->name('ayarlar.entegrator-baglantilari.protel.guncelle');
            Route::post('/ayarlar/entegrator-baglantilari/protel/{ortam}/sina', [ProtelBaglantiController::class, 'sina'])
                ->whereIn('ortam', ['test', 'canli'])
                ->middleware('throttle:entegrator-sina')
                ->name('ayarlar.entegrator-baglantilari.protel.sina');
        });

        // Ayarlar → Roller (EFAT-18). Rol listesi Kullanıcılar ekranında da
        // (rol ataması) gerekir: `rol-listesi` Gate'i ikisinden birini ister
        Route::get('/ayarlar/izinler', [RolController::class, 'izinler'])
            ->middleware('can:roller.goruntule')
            ->name('ayarlar.izinler');
        Route::get('/ayarlar/roller', [RolController::class, 'index'])
            ->middleware('can:rol-listesi')
            ->name('ayarlar.roller');
        Route::middleware('can:roller.guncelle')->group(function (): void {
            Route::post('/ayarlar/roller', [RolController::class, 'store'])
                ->name('ayarlar.roller.store');
            Route::put('/ayarlar/roller/{rol}', [RolController::class, 'update'])
                ->whereNumber('rol')
                ->name('ayarlar.roller.update');
            Route::delete('/ayarlar/roller/{rol}', [RolController::class, 'destroy'])
                ->whereNumber('rol')
                ->name('ayarlar.roller.destroy');
        });

        // Ayarlar → Kullanıcılar (EFAT-18)
        Route::get('/ayarlar/kullanicilar', [KullaniciController::class, 'index'])
            ->middleware('can:kullanicilar.goruntule')
            ->name('ayarlar.kullanicilar');
        Route::middleware('can:kullanicilar.guncelle')->group(function (): void {
            Route::post('/ayarlar/kullanicilar', [KullaniciController::class, 'store'])
                ->name('ayarlar.kullanicilar.store');
            Route::put('/ayarlar/kullanicilar/{kullanici}', [KullaniciController::class, 'update'])
                ->whereNumber('kullanici')
                ->name('ayarlar.kullanicilar.update');
        });

        // Ayarlar → Alarm Kuralları (EFAT-13)
        Route::get('/ayarlar/alarm-kurallari', [AlarmKuraliController::class, 'index'])
            ->middleware('can:alarm_kurallari.goruntule')
            ->name('ayarlar.alarm-kurallari');
        Route::put('/ayarlar/alarm-kurallari/{tur}', [AlarmKuraliController::class, 'update'])
            ->whereIn('tur', AlarmKurali::TURLER)
            ->middleware('can:alarm_kurallari.guncelle')
            ->name('ayarlar.alarm-kurallari.update');

        // Ayarlar → Mail (SMTP): uygulamanın giden mail tanımı
        Route::get('/ayarlar/mail', [MailAyarController::class, 'goster'])
            ->middleware('can:mail_ayarlari.goruntule')
            ->name('ayarlar.mail');
        Route::middleware('can:mail_ayarlari.guncelle')->group(function (): void {
            Route::put('/ayarlar/mail', [MailAyarController::class, 'guncelle'])
                ->name('ayarlar.mail.guncelle');
            Route::post('/ayarlar/mail/test', [MailAyarController::class, 'testGonder'])
                ->middleware('throttle:mail-test')
                ->name('ayarlar.mail.test');
        });

        // Ayarlar → Yedekleme (docs/yedekleme; BY-014…018). Modül kapalıyken
        // (YEDEKLEME_AKTIF) bütün uçlar 409 YEDEKLEME_KAPALI. Değiştiren işlemler
        // istek klasörüne bırakılır, işi çalıştırıcı yapar (202 + istek kimliği).
        Route::middleware('yedekleme')->prefix('/ayarlar')->name('ayarlar.')->group(function (): void {
            // İsteğin durumunu yoklamak, isteği bırakabilen her ekranın işidir: plan
            // izinli kullanıcı "Şimdi Çalıştır"ın durumunu da okur (YF-09). Kimlik
            // küçük harfli UUID (istek kutusunun biçimi; büyük harf 404 — YF-29)
            Route::get('/yedekler/istekler/{kimlik}', [YedekController::class, 'istek'])
                ->where('kimlik', IstekKutusu::KIMLIK_DESENI)
                ->middleware('can:yedek-istek-durumu')->name('yedekler.istek');
            Route::middleware('can:yedekler.goruntule')->group(function (): void {
                Route::get('/yedekler', [YedekController::class, 'index'])->name('yedekler');
                Route::get('/yedekler/ozet', [YedekController::class, 'ozet'])->name('yedekler.ozet');
                Route::get('/yedek-islem-kayitlari', [YedekIslemKaydiController::class, 'index'])->name('yedek-islem-kayitlari');
                Route::get('/geri-yuklemeler', [GeriYuklemeController::class, 'index'])->name('geri-yuklemeler');
            });
            // Farklı adla geri yükleme (BY-027): canlıya dokunmaz, kopya açar
            Route::middleware(['can:geri_yukleme.kopya', 'throttle:yedek-istek'])->group(function (): void {
                Route::post('/yedekler/{kimlik}/kopya-geri-yukle', [GeriYuklemeController::class, 'kopyaGeriYukle'])
                    ->whereUuid('kimlik')->name('yedekler.kopya-geri-yukle');
                Route::delete('/geri-yuklemeler/{kimlik}/kopya', [GeriYuklemeController::class, 'kopyaSil'])
                    ->whereUuid('kimlik')->name('geri-yuklemeler.kopya-sil');
            });
            // Üstüne geri yükleme (BY-030): izinle verilmez, yalnız sistem yöneticisi
            Route::post('/yedekler/{kimlik}/ustune-geri-yukle', [UstuneGeriYuklemeController::class, 'baslat'])
                ->middleware(['can:sistem-yonetimi', 'throttle:yedek-istek'])
                ->whereUuid('kimlik')->name('yedekler.ustune-geri-yukle');
            Route::middleware(['can:yedekler.al', 'throttle:yedek-istek'])->group(function (): void {
                Route::post('/yedekler', [YedekController::class, 'store'])->name('yedekler.store');
                Route::post('/yedekler/tara', [YedekController::class, 'tara'])->name('yedekler.tara');
                Route::post('/yedekler/{kimlik}/dogrula', [YedekController::class, 'dogrula'])
                    ->whereUuid('kimlik')->name('yedekler.dogrula');
                Route::put('/yedekler/{kimlik}/aciklama', [YedekController::class, 'aciklama'])
                    ->whereUuid('kimlik')->name('yedekler.aciklama');
            });
            Route::middleware(['can:yedekler.sil', 'throttle:yedek-istek'])->group(function (): void {
                Route::post('/yedekler/{kimlik}/sabit', [YedekController::class, 'sabitle'])
                    ->whereUuid('kimlik')->name('yedekler.sabitle');
                Route::delete('/yedekler/{kimlik}/sabit', [YedekController::class, 'sabitCoz'])
                    ->whereUuid('kimlik')->name('yedekler.sabit-coz');
                Route::delete('/yedekler/{kimlik}', [YedekController::class, 'destroy'])
                    ->whereUuid('kimlik')->name('yedekler.destroy');
            });

            // Hedefler, planlar ve ayarlar: "Yedek Planları ve Hedefleri" izinleri
            Route::middleware('can:yedek_planlari.goruntule')->group(function (): void {
                Route::get('/yedek-hedefleri', [YedekHedefiController::class, 'index'])->name('yedek-hedefleri');
                Route::get('/yedek-hedefleri/turler', [YedekHedefiController::class, 'turler'])->name('yedek-hedefleri.turler');
                Route::get('/yedek-planlari', [YedekPlaniController::class, 'index'])->name('yedek-planlari');
                Route::post('/yedek-planlari/onizleme', [YedekPlaniController::class, 'onizleme'])->name('yedek-planlari.onizleme');
                Route::get('/yedek-ayarlari', [YedekAyariController::class, 'show'])->name('yedek-ayarlari');
            });
            Route::middleware('can:yedek_planlari.guncelle')->group(function (): void {
                Route::post('/yedek-hedefleri', [YedekHedefiController::class, 'store'])->name('yedek-hedefleri.store');
                Route::put('/yedek-hedefleri/{hedef}', [YedekHedefiController::class, 'update'])
                    ->whereNumber('hedef')->name('yedek-hedefleri.update');
                Route::delete('/yedek-hedefleri/{hedef}', [YedekHedefiController::class, 'destroy'])
                    ->whereNumber('hedef')->name('yedek-hedefleri.destroy');
                Route::post('/yedek-hedefleri/sina', [YedekHedefiController::class, 'sina'])
                    ->middleware('throttle:yedek-hedef-sina')->name('yedek-hedefleri.sina');
                Route::post('/yedek-hedefleri/{hedef}/sunucu-anahtari-sifirla', [YedekHedefiController::class, 'sunucuAnahtariniSifirla'])
                    ->whereNumber('hedef')->name('yedek-hedefleri.sunucu-anahtari-sifirla');
                Route::post('/yedek-hedefleri/{hedef}/google/baglan', [YedekHedefiController::class, 'googleBaglan'])
                    ->whereNumber('hedef')->name('yedek-hedefleri.google.baglan');
                Route::post('/yedek-hedefleri/google/donus', [YedekHedefiController::class, 'googleDonus'])
                    ->middleware('throttle:yedek-hedef-sina')->name('yedek-hedefleri.google.donus');
                Route::post('/yedek-hedefleri/{hedef}/google/kes', [YedekHedefiController::class, 'googleKes'])
                    ->whereNumber('hedef')->name('yedek-hedefleri.google.kes');
                Route::post('/yedek-hedefleri/{hedef}/google/secici', [YedekHedefiController::class, 'googleSecici'])
                    ->whereNumber('hedef')->middleware('throttle:yedek-hedef-sina')->name('yedek-hedefleri.google.secici');
                Route::post('/yedek-hedefleri/{hedef}/google/klasor', [YedekHedefiController::class, 'googleKlasor'])
                    ->whereNumber('hedef')->middleware('throttle:yedek-hedef-sina')->name('yedek-hedefleri.google.klasor');

                Route::post('/yedek-planlari', [YedekPlaniController::class, 'store'])->name('yedek-planlari.store');
                Route::put('/yedek-planlari/{plan}', [YedekPlaniController::class, 'update'])
                    ->whereNumber('plan')->name('yedek-planlari.update');
                Route::delete('/yedek-planlari/{plan}', [YedekPlaniController::class, 'destroy'])
                    ->whereNumber('plan')->name('yedek-planlari.destroy');
                Route::post('/yedek-planlari/{plan}/calistir', [YedekPlaniController::class, 'calistir'])
                    ->whereNumber('plan')->middleware('throttle:yedek-istek')->name('yedek-planlari.calistir');

                Route::put('/yedek-ayarlari', [YedekAyariController::class, 'update'])->name('yedek-ayarlari.update');
                Route::put('/yedek-ayarlari/sifreleme-anahtari', [YedekAyariController::class, 'anahtarYukle'])->name('yedek-ayarlari.anahtar');
                Route::delete('/yedek-ayarlari/sifreleme-anahtari', [YedekAyariController::class, 'anahtarKaldir'])->name('yedek-ayarlari.anahtar-kaldir');
            });
        });
    });
});
