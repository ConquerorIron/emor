<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\EFatura;
use App\Services\Entegrator\EFaturaSubesi;
use App\Services\Entegrator\ErpKurumVknleri;
use App\Services\Entegrator\FaturaYonu;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * e-Fatura özeti (EFAT-11). Tutarlar metin döner (numeric; float yuvarlaması
 * yok). `kaynak_id` İzibiz iç kimliğidir; ETTN ayrı alandır.
 *
 * @mixin EFatura
 */
final class EFaturaResource extends JsonResource
{
    /**
     * İstek özniteliği: "eMOR VKN Var" kolonu hesaplansın (Protel Gelen
     * Faturalar ve Tüm Faturalar). Diğer ekranlar ERP'ye boşuna gitmesin.
     * Asıl isteğe yazılır (`request()`): FormRequest ayrı bir nesnedir,
     * resource çerçevenin isteğini okur.
     */
    public const EMOR_KURUMU = 'efatura.emor_kurumu';

    /** Satır başına sorgu olmasın: liste ve işlem uçları bunları yükler */
    public const ILISKILER = ['gizleyen:id,ad', 'hariciRedEden:id,ad'];

    /** Tüm Faturalar: satırın posta kutusu ve şubeyi elle seçen */
    public const TUM_ILISKILER = [...self::ILISKILER, 'entegratorBaglanti:id,saglayici', 'subeElleEden:id,ad'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'yon' => $this->yon,
            'kaynak_id' => $this->kaynak_id,
            'ettn' => $this->ettn,
            'belge_no' => $this->belge_no,
            'belge_tarihi' => $this->belge_tarihi->toDateString(),
            'belge_saati' => $this->getAttribute('belge_saati'),
            'olusturma_zamani' => $this->getAttribute('olusturma_zamani')?->toIso8601String(),
            'fatura_tipi' => $this->getAttribute('fatura_tipi'),
            'senaryo' => $this->getAttribute('senaryo'),
            'para_birimi' => $this->getAttribute('para_birimi'),
            'tutar' => $this->tutar,
            'vergi_tutari' => $this->getAttribute('vergi_tutari'),
            'satir_sayisi' => $this->getAttribute('satir_sayisi'),
            'gonderici_vkn' => $this->getAttribute('gonderici_vkn'),
            'gonderici_unvan' => $this->getAttribute('gonderici_unvan'),
            'alici_vkn' => $this->getAttribute('alici_vkn'),
            'alici_unvan' => $this->getAttribute('alici_unvan'),
            'durum' => $this->getAttribute('durum'),
            'durum_aciklamasi' => $this->getAttribute('durum_aciklamasi'),
            'gib_durum_kodu' => $this->getAttribute('gib_durum_kodu'),
            'gib_durum_aciklamasi' => $this->getAttribute('gib_durum_aciklamasi'),
            'erp_okundu' => $this->erp_okundu,
            'emor_durumu' => $this->emor_durumu?->value,
            // İstisna kodu iki kaynaktan: entegratör (UBL, esas) ve ERP (TOHOM_E_FATURA)
            'vergi_istisna_kodu' => $this->getAttribute('vergi_istisna_kodu'),
            'izibiz_istisna_kodu' => $this->getAttribute('izibiz_istisna_kodu'),
            'okundu' => $this->getAttribute('okundu'),
            'yanit_aciklamasi' => $this->getAttribute('yanit_aciklamasi'),
            'gonderici_ad_soyad' => $this->getAttribute('gonderici_ad_soyad'),
            'alici_ad_soyad' => $this->getAttribute('alici_ad_soyad'),
            // İzibiz etiketi yoksa ERP havuzundaki (TOHOM_E_FATURA) karşılığı
            'gonderici_etiketi' => $this->getAttribute('gonderici_etiketi') ?? $this->getAttribute('erp_gonderici_etiketi'),
            // Alıcı PK: İzibiz listesi, yoksa SOAP zarfı, yoksa ERP havuzu (EFaturaSubesi)
            'alici_etiketi' => EFaturaSubesi::aliciPk($this->resource),
            'irsaliye_no' => $this->getAttribute('irsaliye_no'),
            'siparis_no' => $this->getAttribute('siparis_no'),
            'siparis_tarihi' => $this->getAttribute('siparis_tarihi')?->toDateString(),
            'gtb_ref_no' => $this->getAttribute('gtb_ref_no'),
            'gcb_tescil_no' => $this->getAttribute('gcb_tescil_no'),
            'gcb_tarihi' => $this->getAttribute('gcb_tarihi'),
            'portal_notu' => $this->getAttribute('portal_notu'),
            'teslim_ref' => $this->getAttribute('teslim_ref'),
            'harici_aktarim' => $this->getAttribute('harici_aktarim'),
            'mail_durumu' => $this->getAttribute('mail_durumu'),
            // Protel'e özgü (İzibiz'de null) — yalnız gösterilir
            'erp_durumu' => $this->getAttribute('erp_durumu'),
            'yazdirildi' => $this->getAttribute('yazdirildi'),
            'otel_erp_okundu' => $this->getAttribute('otel_erp_okundu'),
            // SAP'ye işlendi mi: her kaynakta ekrandaki "SAP (Manuel İşle)" elle işareti (true / null)
            'sap_islendi' => $this->getAttribute('sap_islendi'),
            // RED (EK-01, EK-04): kaynakta reddedilmiş ya da yetkili kullanıcının RED'e
            // çektiği fatura — "İşlendi" yerine "Red", hızlı filtrelerde görünmez
            'red' => $this->red(),
            // Statik kaynaklar (EK-05): e-Arşiv tanımında belge türü, e-SMM makbuzunda brüt ve stopaj
            'belge_turu' => $this->getAttribute('belge_turu'),
            'brut_tutar' => $this->getAttribute('brut_tutar'),
            'stopaj_tutari' => $this->getAttribute('stopaj_tutari'),
            // "eMOR VKN Var": karşı tarafın VKN'si eMOR'daki bir kurum kartında mı;
            // var=null: ERP okunamadı (bilinmiyor)
            'emor_kurum' => $this->when($request->attributes->getBoolean(self::EMOR_KURUMU), fn (): array => $this->emorKurumu()),
            'son_gorulme' => $this->getAttribute('son_gorulme')?->toIso8601String(),
            'gizli' => $this->gizlenme_zamani !== null,
            'gizlenme_zamani' => $this->gizlenme_zamani?->toIso8601String(),
            // Yalnız yüklendiyse (liste/gizleme ucu eager load eder): satır başına sorgu yok
            'gizleyen' => $this->relationLoaded('gizleyen') ? $this->gizleyen?->ad : null,
            // Yalnız Tüm Faturalar (iki sağlayıcı birlikte): satırın posta kutusu
            'saglayici' => $this->whenLoaded('entegratorBaglanti', fn (): string => $this->entegratorBaglanti->saglayici),
            // Yalnız Tüm Faturalar: şube (elle seçim, yoksa alıcı PK'sından)
            'sube' => $this->whenLoaded('entegratorBaglanti', fn (): array => $this->sube()),
        ];
    }

    /**
     * Logo ve e-Arşiv faturasında şube yoktur, elle de seçilemez (kullanıcı kararı 2026-12-09).
     *
     * @return array{deger: string|null, elle: bool, otomatik: string|null, eden: string|null, zaman: string|null, secilebilir: bool}
     */
    private function sube(): array
    {
        $elle = $this->sube_elle !== null;

        return [
            'deger' => EFaturaSubesi::gecerli($this->resource),
            'elle' => $elle,
            'otomatik' => EFaturaSubesi::otomatik($this->resource),
            'eden' => $elle && $this->relationLoaded('subeElleEden') ? $this->subeElleEden?->ad : null,
            'zaman' => $this->sube_elle_zamani?->toIso8601String(),
            'secilebilir' => ! $this->entegratorBaglanti->statikMi(),
        ];
    }

    /**
     * Harici RED'in kim / ne zaman / neden bilgisi yalnız yüklendiyse (liste ve
     * işlem uçları `ILISKILER`'i yükler).
     *
     * @return array{var: bool, kaynak: 'kaynak'|'harici'|null, zaman: string|null, eden: string|null, neden: string|null}
     */
    private function red(): array
    {
        $harici = $this->harici_red_zamani !== null;

        return [
            'var' => $this->reddedildi(),
            'kaynak' => match (true) {
                $this->kaynaktaReddedildi() => 'kaynak',
                $harici => 'harici',
                default => null,
            },
            'zaman' => $this->harici_red_zamani?->toIso8601String(),
            'eden' => $harici && $this->relationLoaded('hariciRedEden') ? $this->hariciRedEden?->ad : null,
            'neden' => $this->harici_red_nedeni,
        ];
    }

    /**
     * @return array{var: bool|null, kod: string|null, ad: string|null}
     */
    private function emorKurumu(): array
    {
        $kurumlar = app(ErpKurumVknleri::class);
        $vkn = $this->yon === FaturaYonu::Gelen->value ? $this->getAttribute('gonderici_vkn') : $this->getAttribute('alici_vkn');

        if ($kurumlar->harita() === null) {
            return ['var' => null, 'kod' => null, 'ad' => null];
        }

        $kurum = $kurumlar->kurum($vkn);

        return ['var' => $kurum !== null, 'kod' => $kurum['kod'] ?? null, 'ad' => $kurum['ad'] ?? null];
    }
}
