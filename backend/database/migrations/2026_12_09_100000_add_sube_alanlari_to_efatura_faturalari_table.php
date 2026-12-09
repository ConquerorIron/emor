<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tüm Faturalar "Şube" kolonu (kullanıcı isteği 2026-12-09):
 *
 * - `zarf_alici_etiketi`: İzibiz SOAP zarf başlığındaki alıcı posta kutusu
 *   (`TO`). REST listesi bu alanı boş döndürüyor; senkron `alici_etiketi`'ni
 *   her turda yeniden yazdığı için ayrı kolonda tutulur.
 * - `zarf_son_deneme`: faturanın zarf başlığı en son ne zaman arandı —
 *   bulunamayan fatura her turda yeniden sorulmasın.
 * - `sube_elle*`: yetkili kullanıcının elle seçtiği şube (boşsa şube PK'dan
 *   hesaplanır), kim ve ne zaman.
 *
 * Şube değerleri PostgreSQL'de CHECK, SQLite'ta tetikleyiciyle sınırlı (K3).
 */
return new class extends Migration
{
    private const KOSUL = "{k}sube_elle IS NULL OR {k}sube_elle IN ('HQ', 'Santiye', 'Avenuee', 'Tersane')";

    public function up(): void
    {
        Schema::table('efatura_faturalari', function (Blueprint $table) {
            $table->text('zarf_alici_etiketi')->nullable();
            $table->timestampTz('zarf_son_deneme')->nullable();
            $table->string('sube_elle', 20)->nullable();
            $table->foreignId('sube_elle_eden_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('sube_elle_zamani')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE efatura_faturalari ADD CONSTRAINT efatura_faturalari_sube_elle CHECK ('.str_replace('{k}', '', self::KOSUL).')');

            return;
        }

        $yeni = str_replace('{k}', 'NEW.', self::KOSUL);
        foreach (['INSERT' => 'ekleme', 'UPDATE OF sube_elle' => 'guncelleme'] as $olay => $son) {
            DB::unprepared(<<<SQL
                CREATE TRIGGER efatura_faturalari_sube_elle_{$son} BEFORE {$olay} ON efatura_faturalari
                WHEN NOT ({$yeni})
                BEGIN
                    SELECT RAISE(ABORT, 'efatura_faturalari_sube_elle kısıtı ihlal edildi');
                END
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE efatura_faturalari DROP CONSTRAINT IF EXISTS efatura_faturalari_sube_elle');
        } else {
            DB::unprepared('DROP TRIGGER IF EXISTS efatura_faturalari_sube_elle_ekleme');
            DB::unprepared('DROP TRIGGER IF EXISTS efatura_faturalari_sube_elle_guncelleme');
        }

        Schema::table('efatura_faturalari', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sube_elle_eden_id');
            $table->dropColumn(['zarf_alici_etiketi', 'zarf_son_deneme', 'sube_elle', 'sube_elle_zamani']);
        });
    }
};
