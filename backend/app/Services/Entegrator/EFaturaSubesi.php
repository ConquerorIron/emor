<?php

declare(strict_types=1);

namespace App\Services\Entegrator;

use App\Models\EFatura;

/**
 * Gelen faturanın şubesi (Tüm Faturalar, kullanıcı isteği 2026-12-09).
 *
 * Şube faturanın geldiği alıcı posta kutusundan (PK) hesaplanır ve
 * KAYDEDİLMEZ: PK sonradan gelirse (SOAP zarf okuması, ERP havuzu) şube
 * kendiliğinden düzelir. Yetkili kullanıcı elle başka şube seçebilir
 * (`sube_elle`); elle seçim otomatik değerin önüne geçer.
 *
 * Liste (sıralama, süzgeç), kayıt ve Excel aynı kuralı kullanır: PHP tarafı
 * ve SQL ifadesi bu sınıftadır.
 */
final class EFaturaSubesi
{
    /** @var list<string> Elle seçilebilen şubeler (veritabanı kısıtıyla aynı) */
    public const array SUBELER = ['HQ', 'Santiye', 'Avenuee', 'Tersane'];

    /**
     * Şubenin görünen adı: kayıtlı değer ASCII kalır (süzgeç, adres, kısıt),
     * Excel ve ekran Türkçe adı yazar (frontend SUBE_ADLARI ile aynı).
     *
     * @var array<string, string>
     */
    public const array ADLAR = ['HQ' => 'HQ', 'Santiye' => 'Şantiye', 'Avenuee' => 'Avenuee', 'Tersane' => 'Tersane'];

    /**
     * Logo ve e-Arşiv / e-SMM listelerinde alıcı posta kutusu yoktur; bu
     * faturaların hepsi Haliç (Şantiye) kutusuna sayılır (kullanıcı kararı
     * 2026-12-09). İçe aktarım yeni satıra yazar; eski satırları
     * 2026_12_09_150000 migration'ı doldurdu.
     */
    public const string STATIK_ALICI_PK = 'urn:mail:defaultpk@halicaltinboynuz.com';

    /** Süzgeçte "şubesi olmayanlar" */
    public const string BOS = 'bos';

    /** @var array<string, string> küçük harf alıcı PK => şube */
    public const array PK_SUBELERI = [
        'urn:mail:defaultpk@merkez.com' => 'HQ',
        'urn:mail:defaultpk@halicaltinboynuz.com' => 'Santiye',
        'urn:mail:defaultpk@themall.com' => 'Avenuee',
        'urn:mail:defaultpk@rixostersane.com' => 'Tersane',
    ];

    /**
     * Alıcı posta kutusu: entegratörün listesi (Protel) → İzibiz SOAP zarfı →
     * ERP havuzu (TOHOM_E_FATURA) sırasıyla ilk dolu değer.
     */
    public static function aliciPk(EFatura $fatura): ?string
    {
        foreach (['alici_etiketi', 'zarf_alici_etiketi', 'erp_alici_etiketi'] as $kolon) {
            $deger = trim((string) $fatura->getAttribute($kolon));

            if ($deger !== '') {
                return $deger;
            }
        }

        return null;
    }

    /** PK'dan hesaplanan şube; PK yoksa ya da tanınmıyorsa null. */
    public static function otomatik(EFatura $fatura): ?string
    {
        $pk = self::aliciPk($fatura);

        return $pk === null ? null : (self::PK_SUBELERI[strtolower($pk)] ?? null);
    }

    /** Ekranda görünen şube: elle seçim, yoksa otomatik. */
    public static function gecerli(EFatura $fatura): ?string
    {
        return $fatura->getAttribute('sube_elle') ?? self::otomatik($fatura);
    }

    /** Geçerli şubenin görünen adı (Excel); şube yoksa null. */
    public static function gecerliAdi(EFatura $fatura): ?string
    {
        $sube = self::gecerli($fatura);

        return $sube === null ? null : (self::ADLAR[$sube] ?? $sube);
    }

    /** aliciPk()'nın SQL karşılığı (sabit ifade, girdi içermez). */
    public static function aliciPkIfadesi(): string
    {
        return "COALESCE(NULLIF(TRIM(alici_etiketi), ''), NULLIF(TRIM(zarf_alici_etiketi), ''), NULLIF(TRIM(erp_alici_etiketi), ''))";
    }

    /** gecerli()'nin SQL karşılığı (sabit ifade, girdi içermez). */
    public static function ifade(): string
    {
        $durumlar = '';
        foreach (self::PK_SUBELERI as $pk => $sube) {
            $durumlar .= " WHEN '{$pk}' THEN '{$sube}'";
        }

        return 'COALESCE(sube_elle, CASE LOWER('.self::aliciPkIfadesi().')'.$durumlar.' END)';
    }
}
