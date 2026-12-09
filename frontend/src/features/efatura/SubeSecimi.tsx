import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'

import { apiErrorKey } from '@/api/errors'
import { zamanGoster } from '@/utils/tarih'

import { SUBE_ADLARI, SUBELER, type EFatura, type Sube } from './efaturaApi'
import { faturaSatiriniGuncelle } from './faturaOnbellegi'
import { faturaSubeDegistir } from './faturaIslemApi'

/** Alıcı PK'sından hesaplanan şube turuncu, elle seçilen koyu mavi (muhasebe isteği 2026-12-09) */
const OTOMATIK_RENK = 'text-orange-600 dark:text-orange-400'
const ELLE_RENK = 'text-blue-900 dark:text-blue-300'

/**
 * Tüm Faturalar "Şube" hücresi: yetkili kullanıcı seçince hemen kaydedilir;
 * "Otomatik" elle seçimi kaldırır. Satır sunucunun döndürdüğü faturayla
 * yerinde güncellenir, listeler yeniden çekilir (şube süzgeci ve sıralaması
 * değişir; F7). Logo ve e-Arşiv faturasında şube yok.
 */
export function SubeSecimi({ fatura, izinli }: { fatura: EFatura; izinli: boolean }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  // Bekleme durumu bir sonraki çizimde gelir: art arda iki seçim tek istek (F5)
  const suruyor = useRef(false)

  const degistir = useMutation({
    mutationFn: (sube: Sube | null) => faturaSubeDegistir(fatura.id, sube),
    onSuccess: (guncel) => {
      void faturaSatiriniGuncelle(queryClient, guncel)
      toast.success(t('efatura.sube.kaydedildi', { no: guncel.belge_no }))
    },
    onError: (error) => toast.error(t(apiErrorKey(error))),
    onSettled: () => {
      suruyor.current = false
    },
  })

  const sube = fatura.sube
  if (sube === undefined || !sube.secilebilir) {
    return <span className="text-slate-400">—</span>
  }

  const aciklama = !izinli
    ? t('efatura.sube.izinYok')
    : sube.elle
      ? t('efatura.sube.elleAciklama', {
          kisi: sube.eden ?? '—',
          zaman: sube.zaman === null ? '—' : zamanGoster(sube.zaman),
        })
      : t('efatura.sube.otomatikAciklama')

  return (
    <select
      aria-label={t('efatura.sube.etiket', { no: fatura.belge_no })}
      title={aciklama}
      value={sube.elle ? (sube.deger ?? '') : ''}
      disabled={!izinli || degistir.isPending}
      onChange={(olay) => {
        if (suruyor.current) {
          return
        }
        suruyor.current = true
        degistir.mutate(olay.target.value === '' ? null : (olay.target.value as Sube))
      }}
      className={`rounded border border-slate-300 bg-white px-1.5 py-0.5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-70 dark:border-slate-600 dark:bg-slate-900 ${
        sube.deger === null ? 'text-slate-400' : sube.elle ? ELLE_RENK : OTOMATIK_RENK
      }`}
    >
      <option value="" className={OTOMATIK_RENK}>
        {sube.otomatik === null
          ? '—'
          : t('efatura.sube.otomatikSecenek', { sube: SUBE_ADLARI[sube.otomatik] })}
      </option>
      {SUBELER.map((secenek) => (
        <option key={secenek} value={secenek} className={ELLE_RENK}>
          {SUBE_ADLARI[secenek]}
        </option>
      ))}
    </select>
  )
}
