<?php

declare(strict_types=1);

namespace App\Services\Entegrator;

use App\Models\EFatura;
use App\Models\EntegratorBaglanti;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Alıcı posta kutusu (PK) olmayan İzibiz gelen faturalarının zarf başlığını
 * SOAP'tan okur ve `zarf_alici_etiketi`'ne yazar (Tüm Faturalar "Şube").
 *
 * - Yalnız PK'sı hiçbir kaynaktan gelmemiş faturalar için istek çıkar; eksik
 *   yoksa İzibiz'e hiç gidilmez.
 * - Fatura başına istek yok: eksik faturaların belge tarihleri takvim ayına
 *   göre gruplanır, ay başına tek istek (yeniler önce).
 * - Aranan ama bulunamayan fatura her turda yeniden sorulmaz: `zarf_son_deneme`
 *   yazılır, bir saat sonra yeniden aranır (İzibiz'e henüz düşmemiş yeni
 *   fatura günlerce şubesiz kalmasın).
 * - İzibiz'de hiçbir şey değişmez (IzibizSoapIstemcisi kilidi).
 */
final class IzibizZarfOkuma
{
    private const int YENIDEN_DENEME_SAAT = 1;

    private const int YAZMA_PARTISI = 500;

    public function __construct(private readonly IzibizSoapIstemcisi $istemci) {}

    /**
     * @return array{istek: int, aranan: int, bulunan: int}
     */
    public function oku(EntegratorBaglanti $tanim, int $azamiAy): array
    {
        $simdi = CarbonImmutable::now();
        /** @var list<string> $gunler */
        $gunler = $this->eksikler($tanim, $simdi)
            ->toBase()
            ->distinct()
            ->orderByDesc('belge_tarihi')
            ->pluck('belge_tarihi')
            ->map(fn (mixed $gun): string => CarbonImmutable::parse((string) $gun)->toDateString())
            ->unique()
            ->values()
            ->all();

        $araliklar = array_slice($this->aylikAraliklar($gunler), 0, max(1, $azamiAy));

        if ($araliklar === []) {
            return ['istek' => 0, 'aranan' => 0, 'bulunan' => 0];
        }

        $etiketler = array_filter($this->istemci->gelenAliciEtiketleri($tanim, $araliklar), fn (?string $pk): bool => $pk !== null);

        return ['istek' => count($araliklar)] + $this->yaz($tanim, $araliklar, $etiketler, $simdi);
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $araliklar
     * @param  array<string, string>  $etiketler  küçük harf ETTN => alıcı PK
     * @return array{aranan: int, bulunan: int}
     */
    private function yaz(EntegratorBaglanti $tanim, array $araliklar, array $etiketler, CarbonImmutable $simdi): array
    {
        $aranan = 0;
        $bulunan = 0;

        foreach ($araliklar as [$baslangic, $bitis]) {
            /** @var list<array{id: int, ettn: string|null}> $satirlar */
            $satirlar = $this->eksikler($tanim, $simdi)
                ->belgeTarihiAraliginda($baslangic->toDateString(), $bitis->toDateString())
                ->toBase()
                ->get(['id', 'ettn'])
                ->map(fn (object $s): array => ['id' => (int) $s->id, 'ettn' => $s->ettn])
                ->all();

            foreach (array_chunk($satirlar, self::YAZMA_PARTISI) as $parti) {
                DB::transaction(function () use ($parti, $etiketler, $simdi, &$bulunan): void {
                    $gruplar = [];
                    foreach ($parti as $satir) {
                        $pk = $etiketler[strtolower((string) $satir['ettn'])] ?? null;
                        if ($pk !== null) {
                            $gruplar[$pk][] = $satir['id'];
                        }
                    }

                    foreach ($gruplar as $pk => $idler) {
                        $bulunan += EFatura::query()->whereKey($idler)->update(['zarf_alici_etiketi' => $pk]);
                    }

                    EFatura::query()->whereKey(array_column($parti, 'id'))->update(['zarf_son_deneme' => $simdi]);
                });
            }

            $aranan += count($satirlar);
        }

        return ['aranan' => $aranan, 'bulunan' => $bulunan];
    }

    /**
     * PK'sı hiçbir kaynaktan gelmemiş, hiç aranmamış ya da bir saatten önce
     * aranmış İzibiz gelen faturaları.
     *
     * @return Builder<EFatura>
     */
    private function eksikler(EntegratorBaglanti $tanim, CarbonImmutable $simdi): Builder
    {
        return EFatura::query()
            ->where('entegrator_baglanti_id', $tanim->id)
            ->where('yon', FaturaYonu::Gelen->value)
            ->whereRaw(EFaturaSubesi::aliciPkIfadesi().' IS NULL')
            ->where(fn (Builder $q) => $q->whereNull('zarf_son_deneme')
                ->orWhere('zarf_son_deneme', '<', $simdi->subHours(self::YENIDEN_DENEME_SAAT)));
    }

    /**
     * Günleri takvim ayına göre [ilk gün, son gün] aralıklarına toplar (yeni ay önce).
     *
     * @param  list<string>  $gunler  Y-m-d, yeniden eskiye
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function aylikAraliklar(array $gunler): array
    {
        $aylar = [];
        foreach ($gunler as $gun) {
            $ay = substr($gun, 0, 7);
            $aylar[$ay] = [min($aylar[$ay][0] ?? $gun, $gun), max($aylar[$ay][1] ?? $gun, $gun)];
        }

        return array_values(array_map(
            fn (array $aralik): array => [CarbonImmutable::parse($aralik[0]), CarbonImmutable::parse($aralik[1])],
            $aylar,
        ));
    }
}
