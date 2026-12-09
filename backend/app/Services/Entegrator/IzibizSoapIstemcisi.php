<?php

declare(strict_types=1);

namespace App\Services\Entegrator;

use App\Models\EntegratorBaglanti;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * İzibiz SOAP istemcisi — yalnız gelen faturaların ZARF BAŞLIĞINI okur
 * (alıcı posta kutusu `TO`; Tüm Faturalar "Şube" kolonu, 2026-12-09). REST
 * listesi bu alanı boş döndürüyor; İzibiz toplu okuma için SOAP
 * `GetInvoiceRequest` + `HEADER_ONLY=Y`'yi önerdi.
 *
 * İzibiz'in yazılı cevabı (2026-12-09): `GetInvoiceRequest` okundu (READ) ve
 * ERP okundu (erpReadFlag) bayraklarını DEĞİŞTİRMEZ; bayrağı değiştiren tek
 * metot `MarkInvoice`'tır. Canlıda ölçüldü (2026-12-09): ERP'nin okumadığı
 * fatura dahil 44 faturada önce / sonra değişen 0. `LIMIT` 100'de kesiliyor;
 * verilmezse aralığın tamamı geliyor (Kasım: 734 fatura, ~1 MB, 6 sn) — bu
 * yüzden `LIMIT` gönderilmez, aralığı çağıran sınırlar (ay).
 *
 * Kilit: istek yalnız aşağıdaki izin listesindeki işlemlerle çıkar;
 * `GetInvoiceRequest` yalnız `HEADER_ONLY=Y` ve izinli arama alanlarıyla.
 * Denetim, giriş isteğinden de ÖNCE yapılır (Dikkat_Edilecekler G8).
 */
final class IzibizSoapIstemcisi
{
    private const string SOAP_NS = 'http://schemas.xmlsoap.org/soap/envelope/';

    private const string WSDL_NS = 'http://schemas.i2i.com/ei/wsdl';

    /** Bağlantı hatası, 502–504 ve 429'da bekleme süreleri (ms). 500 = SOAP hatası, tekrarlanmaz (D8). */
    private const array YENIDEN_DENEME_MS = [250, 1000];

    /**
     * İZİN LİSTESİ — servis => izinli işlemler. `MarkInvoice` (okundu
     * işaretleme), gönderme, yanıt ve diğer bütün işlemler kod düzeyinde
     * reddedilir; okundu işareti mevcut ERP entegrasyonunun işidir.
     */
    private const array IZINLI_ISLEMLER = [
        'kimlik' => ['LoginRequest', 'LogoutRequest'],
        'efatura' => ['GetInvoiceRequest'],
    ];

    /** `GetInvoiceRequest` arama alanlarından izinli olanlar */
    private const array IZINLI_ARAMA_ALANLARI = ['START_DATE', 'END_DATE', 'READ_INCLUDED', 'DIRECTION'];

    /** Giriş reddedilince otomatik iş bu süre yeniden denemez (kimlik değişirse hemen dener — D8) */
    private const int GIRIS_BEKLEME_SAAT = 24;

    /**
     * Aralıklardaki GELEN faturaların alıcı posta kutusu (zarf `TO`); bütün
     * aralıklar tek oturumda okunur (aralık başına bir istek).
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $araliklar  [başlangıç, bitiş] belge tarihi
     * @return array<string, string|null> küçük harf ETTN => alıcı PK (boşsa null)
     */
    public function gelenAliciEtiketleri(EntegratorBaglanti $tanim, array $araliklar): array
    {
        $istekler = array_map(fn (array $aralik): array => [
            'INVOICE_SEARCH_KEY' => [
                'START_DATE' => $aralik[0]->toDateString(),
                'END_DATE' => $aralik[1]->toDateString(),
                // Okunmuşlar da gelsin; okundu durumuna dokunmaz (İzibiz yazılı cevabı)
                'READ_INCLUDED' => 'true',
                'DIRECTION' => 'IN',
            ],
            'HEADER_ONLY' => 'Y',
        ], $araliklar);

        foreach ($istekler as $alanlar) {
            $this->denetle('efatura', 'GetInvoiceRequest', $alanlar);
        }

        if ($istekler === []) {
            return [];
        }

        $oturum = $this->giris($tanim);
        $sonuc = [];

        try {
            foreach ($istekler as $alanlar) {
                $sonuc += $this->aliciEtiketleri($this->istek($tanim, 'efatura', 'GetInvoiceRequest', $oturum, $alanlar));
            }
        } finally {
            $this->cikis($tanim, $oturum);
        }

        return $sonuc;
    }

    /**
     * @return array<string, string|null>
     */
    private function aliciEtiketleri(DOMElement $govde): array
    {
        $xp = new DOMXPath($govde->ownerDocument ?? throw EntegratorHatasi::yanitGecersiz());
        $sonuc = [];

        foreach ($xp->query("./*[local-name()='INVOICE']", $govde) ?: [] as $fatura) {
            if (! $fatura instanceof DOMElement) {
                continue;
            }

            $ettn = $fatura->getAttribute('UUID');
            if (! Str::isUuid($ettn)) {
                continue;
            }

            $to = trim((string) $xp->query("./*[local-name()='HEADER']/*[local-name()='TO']", $fatura)?->item(0)?->textContent);
            $sonuc[strtolower($ettn)] = $to === '' ? null : $to;
        }

        return $sonuc;
    }

    private function giris(EntegratorBaglanti $tanim): string
    {
        $anahtar = $this->girisReddiAnahtari($tanim);

        if (Cache::has($anahtar)) {
            throw EntegratorHatasi::girisBekletiliyor(self::GIRIS_BEKLEME_SAAT);
        }

        try {
            $yanit = $this->istek($tanim, 'kimlik', 'LoginRequest', '-1', [
                'USER_NAME' => (string) $tanim->kullanici_adi,
                'PASSWORD' => (string) $tanim->sifre,
            ]);
        } catch (EntegratorHatasi $hata) {
            if ($hata->kod === EntegratorHatasi::HATA) {
                // SOAP hatasıyla reddedilen giriş girdi değişmeden düzelmez
                Cache::put($anahtar, true, now()->addHours(self::GIRIS_BEKLEME_SAAT));

                throw EntegratorHatasi::kimlikHatali($hata->saglayiciKodu);
            }

            throw $hata;
        }

        $oturum = trim((string) (new DOMXPath($yanit->ownerDocument ?? throw EntegratorHatasi::yanitGecersiz()))
            ->query("./*[local-name()='SESSION_ID']", $yanit)?->item(0)?->textContent);

        return $oturum !== '' ? $oturum : throw EntegratorHatasi::yanitGecersiz();
    }

    /** Çıkış hatası okumayı geçersiz kılmaz (oturum İzibiz'de zaman aşımıyla kapanır). */
    private function cikis(EntegratorBaglanti $tanim, string $oturum): void
    {
        try {
            $this->istek($tanim, 'kimlik', 'LogoutRequest', $oturum, []);
        } catch (EntegratorHatasi) {
            // yok sayılır
        }
    }

    /**
     * Kilit: izin listesi dışındaki işlem ya da alan istek gönderilmeden reddedilir.
     *
     * @param  array<string, mixed>  $alanlar
     */
    private function denetle(string $servis, string $islem, array $alanlar): void
    {
        if (! in_array($islem, self::IZINLI_ISLEMLER[$servis] ?? [], true)) {
            throw new InvalidArgumentException("Bu İzibiz SOAP işlemi bu uygulamada kullanılamaz (yalnız okuma): {$servis} {$islem}");
        }

        if ($islem !== 'GetInvoiceRequest') {
            return;
        }

        $arama = $alanlar['INVOICE_SEARCH_KEY'] ?? null;

        if (($alanlar['HEADER_ONLY'] ?? null) !== 'Y'
            || array_diff(array_keys($alanlar), ['INVOICE_SEARCH_KEY', 'HEADER_ONLY']) !== []
            || ! is_array($arama)
            || array_diff(array_keys($arama), self::IZINLI_ARAMA_ALANLARI) !== []
            || array_filter($arama, fn (mixed $deger): bool => ! is_string($deger)) !== []) {
            throw new InvalidArgumentException('İzibiz GetInvoiceRequest yalnız HEADER_ONLY=Y ve izinli arama alanlarıyla kullanılabilir.');
        }
    }

    /**
     * Tek SOAP isteği; yanıttaki işlem gövdesini (ör. `GetInvoiceResponse`) döndürür.
     *
     * @param  array<string, mixed>  $alanlar
     */
    private function istek(EntegratorBaglanti $tanim, string $servis, string $islem, string $oturum, array $alanlar): DOMElement
    {
        $this->denetle($servis, $islem, $alanlar);
        $adres = $this->adres($tanim, $servis);

        try {
            $yanit = Http::withBody($this->zarf($islem, $oturum, $alanlar), 'text/xml; charset=utf-8')
                ->withHeaders(['SOAPAction' => '""'])
                ->connectTimeout((int) config('entegrator.izibiz.baglanti_zaman_asimi'))
                ->timeout((int) config('entegrator.izibiz.soap_zaman_asimi'))
                ->withoutRedirecting()
                ->retry(
                    self::YENIDEN_DENEME_MS,
                    0,
                    fn (?Throwable $hata): bool => $hata instanceof ConnectionException
                        || ($hata instanceof RequestException && in_array($hata->response->status(), [429, 502, 503, 504], true)),
                    throw: false,
                )
                ->post($adres);
        } catch (ConnectionException) {
            throw EntegratorHatasi::erisilemedi();
        }

        return $this->govde($yanit, str_replace('Request', 'Response', $islem));
    }

    /** @param  array<string, mixed>  $alanlar */
    private function zarf(string $islem, string $oturum, array $alanlar): string
    {
        $belge = new DOMDocument('1.0', 'UTF-8');
        $zarf = $belge->createElementNS(self::SOAP_NS, 'soapenv:Envelope');
        $belge->appendChild($zarf);
        $zarf->appendChild($belge->createElementNS(self::SOAP_NS, 'soapenv:Header'));
        $govde = $zarf->appendChild($belge->createElementNS(self::SOAP_NS, 'soapenv:Body'));
        $istek = $govde->appendChild($belge->createElementNS(self::WSDL_NS, 'wsdl:'.$islem));

        $baslik = $istek->appendChild($belge->createElement('REQUEST_HEADER'));
        $baslik->appendChild($belge->createElement('SESSION_ID'))->appendChild($belge->createTextNode($oturum));
        $baslik->appendChild($belge->createElement('APPLICATION_NAME'))->appendChild($belge->createTextNode('eMOR'));

        $this->alanlariEkle($belge, $istek, $alanlar);

        return (string) $belge->saveXML();
    }

    /** @param  array<string, mixed>  $alanlar */
    private function alanlariEkle(DOMDocument $belge, \DOMNode $ust, array $alanlar): void
    {
        foreach ($alanlar as $ad => $deger) {
            $oge = $ust->appendChild($belge->createElement($ad));

            is_array($deger)
                ? $this->alanlariEkle($belge, $oge, $deger)
                : $oge->appendChild($belge->createTextNode((string) $deger));
        }
    }

    /**
     * Yanıtı ayrıştırır. SOAP hatası (HTTP 500 + Fault) ya da gövdedeki
     * `ERROR_TYPE` sağlayıcı hatasıdır; ham gövde hiçbir yere taşınmaz (D2),
     * yalnız sayısal hata kodu alınır.
     */
    private function govde(Response $yanit, string $beklenen): DOMElement
    {
        $belge = $this->xml($yanit);

        if ($belge === null) {
            throw $yanit->serverError() || $yanit->status() === 429
                ? EntegratorHatasi::erisilemedi($yanit->status())
                : EntegratorHatasi::yanitGecersiz();
        }

        $xp = new DOMXPath($belge);
        $kod = trim((string) $xp->query("//*[local-name()='ERROR_CODE']")?->item(0)?->textContent);

        if ($xp->query("//*[local-name()='Fault']")?->length || $kod !== '') {
            throw EntegratorHatasi::saglayiciHatasi('SOAP_'.(preg_match('/^\d{1,10}$/D', $kod) === 1 ? $kod : 'BILINMIYOR'), $yanit->status());
        }

        $govde = $xp->query("/*[local-name()='Envelope']/*[local-name()='Body']/*[local-name()='{$beklenen}']")?->item(0);

        if (! $yanit->successful() || ! $govde instanceof DOMElement) {
            throw EntegratorHatasi::yanitGecersiz();
        }

        return $govde;
    }

    /** DOCTYPE taşıyan (dış varlık) ya da bozuk yanıt kabul edilmez. */
    private function xml(Response $yanit): ?DOMDocument
    {
        $metin = $yanit->body();

        if ($metin === '' || stripos($metin, '<!DOCTYPE') !== false) {
            return null;
        }

        $belge = new DOMDocument;
        $onceki = libxml_use_internal_errors(true);

        try {
            return $belge->loadXML($metin, LIBXML_NONET) ? $belge : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($onceki);
        }
    }

    /** Adres config'tedir; yine de yalnız https ve izinli alan adı (kayıtlı şifre başka sunucuya gitmesin). */
    private function adres(EntegratorBaglanti $tanim, string $servis): string
    {
        $adres = (string) config("entegrator.izibiz.ortamlar.{$tanim->ortam}.soap_{$servis}_url");
        $parca = parse_url($adres);
        $host = is_array($parca) ? strtolower($parca['host'] ?? '') : '';
        $izinli = array_filter(
            (array) config('entegrator.izibiz.izinli_alan_adlari'),
            fn (string $alan): bool => $host === $alan || str_ends_with($host, '.'.$alan),
        );

        if (! is_array($parca) || strtolower($parca['scheme'] ?? '') !== 'https' || ! EntegratorBaglanti::alanAdiGecerli($host) || $izinli === []
            || isset($parca['user']) || isset($parca['pass']) || isset($parca['query']) || isset($parca['fragment'])) {
            throw new InvalidArgumentException('İzibiz SOAP adresi geçersiz.');
        }

        return $adres;
    }

    private function girisReddiAnahtari(EntegratorBaglanti $tanim): string
    {
        return sprintf('izibiz-soap-giris-reddi:%s:%d:%d', $tanim->ortam, $tanim->id, $tanim->kimlik_surumu);
    }
}
