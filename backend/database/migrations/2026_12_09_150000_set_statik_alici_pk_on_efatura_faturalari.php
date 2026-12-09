<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Logo ve e-Arşiv / e-SMM listelerinden içe aktarılmış faturalarda alıcı
 * posta kutusu yoktu; hepsi Haliç kutusuna sayılır (kullanıcı kararı
 * 2026-12-09): şube kuralı onları Şantiye'ye bağlar. Yalnız PK'sı boş
 * satırlar doldurulur; içe aktarım yeni satıra aynı değeri yazar
 * (EFaturaSubesi::STATIK_ALICI_PK).
 */
return new class extends Migration
{
    private const PK = 'urn:mail:defaultpk@halicaltinboynuz.com';

    public function up(): void
    {
        DB::table('efatura_faturalari')
            ->whereIn('entegrator_baglanti_id', DB::table('entegrator_baglantilari')
                ->select('id')
                ->whereIn('saglayici', ['logo', 'earsiv']))
            ->where(fn ($sorgu) => $sorgu->whereNull('alici_etiketi')->orWhereRaw("TRIM(alici_etiketi) = ''"))
            ->update(['alici_etiketi' => self::PK]);
    }

    /**
     * Geri alınmaz: doldurulan satırlar sonradan elle ya da içe aktarımla
     * aynı değeri almış olabilir, ayırt edilemez. Değer zararsızdır.
     */
    public function down(): void {}
};
