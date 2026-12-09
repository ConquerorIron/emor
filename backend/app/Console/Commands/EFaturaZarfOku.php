<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EntegratorBaglanti;
use App\Services\Entegrator\EntegratorHatasi;
use App\Services\Entegrator\IzibizZarfOkuma;
use App\Services\EntegratorBaglantiServisi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Alıcı posta kutusu (PK) olmayan İzibiz gelen faturalarının zarf başlığını
 * SOAP'tan okur (Tüm Faturalar "Şube", IzibizZarfOkuma). Eksik yoksa İzibiz'e
 * istek gitmez; ay başına bir istek, bir çalışmada en çok `--ay` ay.
 */
#[Signature('efatura:zarf-oku {--ay=3 : Bir çalışmada okunacak en çok ay (yeniler önce)}')]
#[Description('PK\'sı olmayan İzibiz gelen faturalarının alıcı posta kutusunu SOAP zarf başlığından okur')]
final class EFaturaZarfOku extends Command
{
    public function handle(IzibizZarfOkuma $okuma, EntegratorBaglantiServisi $baglantilar): int
    {
        $ay = filter_var($this->option('ay'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 24]]);

        if ($ay === false) {
            $this->error('--ay 1 ile 24 arasında bir tam sayı olmalı.');

            return self::INVALID;
        }

        if (! config('entegrator.izibiz.senkron_aktif')) {
            $this->warn('e-Fatura senkronu kapalı (EFATURA_SENKRON_AKTIF=false).');

            return self::SUCCESS;
        }

        $tanim = $baglantilar->aktif(EntegratorBaglanti::SAGLAYICI_IZIBIZ);

        if ($tanim === null) {
            $this->warn('Aktif İzibiz ortamı yok; atlandı.');

            return self::SUCCESS;
        }

        try {
            $sonuc = $okuma->oku($tanim, $ay);
        } catch (EntegratorHatasi $hata) {
            Log::warning('İzibiz zarf başlıkları okunamadı', ['ortam' => $tanim->ortam, 'kod' => $hata->kod, 'saglayici_kodu' => $hata->saglayiciKodu]);
            $this->error("İzibiz zarf başlıkları okunamadı ({$hata->kod}); bir sonraki çalışmada yeniden denenecek.");

            return self::FAILURE;
        }

        $this->line(sprintf('Zarf [%s] İzibiz: %d istek, %d fatura arandı, %d PK bulundu', $tanim->ortam, $sonuc['istek'], $sonuc['aranan'], $sonuc['bulunan']));

        return self::SUCCESS;
    }
}
