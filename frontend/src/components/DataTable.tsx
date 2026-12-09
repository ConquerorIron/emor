import { useEffect, useRef, useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'

export interface TabloSiralamasi {
  anahtar: string
  yon: 'asc' | 'desc'
}

export interface DataTableKolonu<T> {
  anahtar: string
  baslik: string
  hizala?: 'sol' | 'orta' | 'sag'
  /** Doluysa başlık tıklanabilir olur ve sunucu tarafında bu anahtara göre sıralanır. */
  siralamaAnahtari?: string
  /** sira: satırın tablodaki sırası (0'dan; ör. "Sıra No" kolonu) */
  render: (satir: T, sira: number) => ReactNode
  /**
   * Ortak üst başlık: ardışık aynı gruplu kolonlar tek başlığın altında
   * toplanır ve grup kalın bir kenarlıkla ayrılır (ör. panodaki şubeler).
   */
  grup?: string
}

/** Ardışık kolonları gruplarına göre parçalar (grupsuz kolonlar tek başına) */
function kolonGruplari<T>(
  kolonlar: DataTableKolonu<T>[],
): { grup: string | undefined; kolonlar: DataTableKolonu<T>[] }[] {
  const parcalar: { grup: string | undefined; kolonlar: DataTableKolonu<T>[] }[] = []
  for (const kolon of kolonlar) {
    const son = parcalar.at(-1)
    if (son !== undefined && kolon.grup !== undefined && son.grup === kolon.grup) {
      son.kolonlar.push(kolon)
    } else {
      parcalar.push({ grup: kolon.grup, kolonlar: [kolon] })
    }
  }

  return parcalar
}

const GRUP_KENARI = 'border-l-2 border-l-slate-300 dark:border-l-slate-600'

interface DataTableProps<T> {
  kolonlar: DataTableKolonu<T>[]
  satirlar: T[]
  satirAnahtari: (satir: T) => string | number
  yukleniyor?: boolean
  siralama?: TabloSiralamasi | null
  siralamaDegistir?: (anahtar: string) => void
  /** Doluysa satır seçim kolonu açılır (toplu işlemler). Checkbox kullanılmaz (rules.md §2). */
  seciliAnahtarlar?: Set<string | number>
  secimDegistir?: (anahtar: string | number) => void
  tumunuSec?: (seciliMi: boolean) => void
  /** Satır seçilebilir mi (ör. kullanıcı kendi hesabını toplu silemez). */
  secilebilir?: (satir: T) => boolean
  /** Geniş tabloda yatay kaydırma çubuğu tablonun üstünde de gösterilir (ikisi eş kayar). */
  ustKaydirma?: boolean
  /** Satıra özel arka plan (hover dahil); undefined dönerse varsayılan görünüm */
  satirSinifi?: (satir: T) => string | undefined
  /**
   * Başlığın hemen altında ve tablonun en altında tekrarlanan toplam satırları
   * (ör. para birimine göre). Hücreler kolon anahtarıyla verilir; değeri
   * olmayan kolon boş kalır, etiket ilk kolona yazılır.
   */
  toplamSatirlari?: ToplamSatiri[]
  /** 'alt': toplamlar yalnız tablonun sonunda (başlığın altında tekrarlanmaz) */
  toplamKonumu?: ToplamKonumu
  /** Yazı boyutu: 'kucuk' bir boy küçük (çok kolonlu tanım listeleri) */
  yaziBoyutu?: 'normal' | 'kucuk'
}

export type ToplamKonumu = 'ust-alt' | 'alt'

export interface ToplamSatiri {
  anahtar: string
  etiket: ReactNode
  hucreler: Record<string, ReactNode>
}

const hizaSiniflari: Record<NonNullable<DataTableKolonu<unknown>['hizala']>, string> = {
  sol: 'text-left',
  orta: 'text-center',
  sag: 'text-right',
}

/**
 * Yuvarlak seçim düğmesi — native checkbox bilinçli kullanılmıyor (rules.md §2).
 * Export düğmesi liste ekranlarında ortak kullanılır.
 */
export function SecimDugmesi({
  secili,
  etiket,
  onClick,
}: {
  secili: boolean
  etiket: string
  onClick: () => void
}) {
  return (
    <button
      type="button"
      aria-pressed={secili}
      aria-label={etiket}
      title={etiket}
      onClick={onClick}
      className={`inline-flex size-5 cursor-pointer items-center justify-center rounded-full border-2 transition-colors ${
        secili
          ? 'border-violet-600 bg-violet-600 text-white'
          : 'border-slate-300 bg-white hover:border-violet-400 dark:border-slate-600 dark:bg-slate-900'
      }`}
    >
      {secili ? (
        <svg viewBox="0 0 12 12" className="size-3" fill="none" aria-hidden="true">
          <path
            d="M2.5 6.5 5 9l4.5-6"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
          />
        </svg>
      ) : null}
    </button>
  )
}

/** ornek/dashboard datatable tasarımı: rounded-xl çerçeve, gridli başlıklar, hover satır. */
export function DataTable<T>({
  kolonlar,
  satirlar,
  satirAnahtari,
  yukleniyor = false,
  siralama = null,
  siralamaDegistir,
  seciliAnahtarlar,
  secimDegistir,
  tumunuSec,
  secilebilir,
  ustKaydirma = false,
  satirSinifi,
  toplamSatirlari = [],
  toplamKonumu = 'ust-alt',
  yaziBoyutu = 'normal',
}: DataTableProps<T>) {
  const { t } = useTranslation()
  const kapRef = useRef<HTMLDivElement>(null)
  const ustRef = useRef<HTMLDivElement>(null)
  // Tablonun kaydırılabilir genişliği; taşma yoksa üst çubuk çizilmez
  const [tasanGenislik, setTasanGenislik] = useState<number | null>(null)

  useEffect(() => {
    const kap = kapRef.current
    if (!ustKaydirma || !kap || typeof ResizeObserver === 'undefined') {
      return
    }

    const olc = () => setTasanGenislik(kap.scrollWidth > kap.clientWidth ? kap.scrollWidth : null)
    olc()

    // Kolon göster/gizle ve pencere boyutu değişince yeniden ölçülür
    const gozlemci = new ResizeObserver(olc)
    gozlemci.observe(kap)
    if (kap.firstElementChild) {
      gozlemci.observe(kap.firstElementChild)
    }

    return () => gozlemci.disconnect()
  }, [ustKaydirma])

  // Programla verilen konumun scroll olayı bir kare sonra gelir (yankı)
  const yankiRef = useRef(new WeakMap<HTMLDivElement, number>())

  /**
   * Yankı geri yansıtılmaz: yumuşak kaydırmada kaynak o arada ilerlemiş olur;
   * eski konumu ona geri yazmak kaydırmayı geri çekip titretir. Beklenen
   * değer atamadan SONRA okunur: tarayıcının kırptığı/yuvarladığı konumdur.
   */
  const esle = (kaynak: HTMLDivElement | null, hedef: HTMLDivElement | null) => {
    if (!kaynak || !hedef) {
      return
    }
    const yanki = yankiRef.current
    const beklenen = yanki.get(kaynak)
    if (beklenen !== undefined) {
      yanki.delete(kaynak)
      if (Math.abs(kaynak.scrollLeft - beklenen) < 1) {
        return
      }
    }
    const onceki = hedef.scrollLeft
    if (onceki !== kaynak.scrollLeft) {
      hedef.scrollLeft = kaynak.scrollLeft
      // Konum değişmediyse tarayıcı olay üretmez; beklenen değer bırakılmaz
      if (hedef.scrollLeft !== onceki) {
        yanki.set(hedef, hedef.scrollLeft)
      }
    }
  }

  // Üst çubuk sonradan belirdiğinde tablonun o anki konumundan başlar
  useEffect(() => {
    esle(kapRef.current, ustRef.current)
  }, [tasanGenislik])

  const secimAcik = seciliAnahtarlar !== undefined && secimDegistir !== undefined
  const secilebilenler = secimAcik
    ? satirlar.filter((satir) => (secilebilir ? secilebilir(satir) : true))
    : []
  const hepsiSecili =
    secilebilenler.length > 0 &&
    secilebilenler.every((satir) => seciliAnahtarlar?.has(satirAnahtari(satir)))
  const kolonSayisi = kolonlar.length + (secimAcik ? 1 : 0)
  const gruplar = kolonGruplari(kolonlar)
  const grupluMu = gruplar.some((parca) => parca.grup !== undefined)
  // Grubun ilk kolonu ve gruptan hemen sonraki kolon kalın kenarlıkla ayrılır
  const kenarliKolonlar = new Set(
    gruplar.flatMap((parca, i) => [
      ...(parca.grup !== undefined ? [parca.kolonlar[0].anahtar] : []),
      ...(parca.grup !== undefined && gruplar[i + 1] !== undefined
        ? [gruplar[i + 1].kolonlar[0].anahtar]
        : []),
    ]),
  )
  const grupKenari = (kolon: DataTableKolonu<T>) =>
    kenarliKolonlar.has(kolon.anahtar) ? GRUP_KENARI : ''

  // Toplamlar veri gelmeden ya da boş tabloda çizilmez
  const toplamlariCiz = (konum: 'ust' | 'alt') =>
    !yukleniyor && satirlar.length > 0
      ? toplamSatirlari.map((toplam) => (
          <tr
            key={`${konum}-${toplam.anahtar}`}
            className="bg-slate-100 font-semibold text-slate-800 dark:bg-slate-800 dark:text-slate-100"
          >
            {secimAcik ? (
              <td className="border-r border-b border-slate-200 dark:border-slate-700" />
            ) : null}
            {kolonlar.map((kolon, sira) => (
              <td
                key={kolon.anahtar}
                className={`border-r border-b border-slate-200 px-3 py-2 whitespace-nowrap last:border-r-0 dark:border-slate-700 ${hizaSiniflari[kolon.hizala ?? 'sol']} ${grupKenari(kolon)}`}
              >
                {toplam.hucreler[kolon.anahtar] ?? (sira === 0 ? toplam.etiket : null)}
              </td>
            ))}
          </tr>
        ))
      : null

  return (
    <>
      {/* Saydam yan kenarlık tablonun 1px çerçevesini karşılar: iki çubuğun kayma aralığı eşit */}
      {tasanGenislik !== null ? (
        <div
          ref={ustRef}
          data-testid="ust-kaydirma"
          aria-hidden="true"
          onScroll={() => esle(ustRef.current, kapRef.current)}
          className="mb-1 overflow-x-auto border-x border-transparent"
        >
          <div style={{ width: tasanGenislik, height: 1 }} />
        </div>
      ) : null}
      <div
        ref={kapRef}
        onScroll={() => esle(kapRef.current, ustRef.current)}
        className="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700"
      >
        <table
          className={`w-full border-collapse ${yaziBoyutu === 'kucuk' ? 'text-xs' : 'text-sm'}`}
        >
          <thead className="bg-slate-50 dark:bg-slate-800/60">
            {grupluMu ? (
              <tr>
                {secimAcik ? (
                  <th className="border-r border-slate-200 dark:border-slate-700" />
                ) : null}
                {gruplar.map((parca) =>
                  parca.grup === undefined ? (
                    parca.kolonlar.map((kolon) => (
                      <th
                        key={kolon.anahtar}
                        className={`border-r border-slate-200 last:border-r-0 dark:border-slate-700 ${grupKenari(kolon)}`}
                      />
                    ))
                  ) : (
                    <th
                      key={`grup-${parca.kolonlar[0].anahtar}`}
                      colSpan={parca.kolonlar.length}
                      scope="colgroup"
                      className={`border-r border-b border-slate-200 bg-slate-100 px-3 py-1.5 text-center text-xs font-semibold tracking-wide text-slate-600 uppercase last:border-r-0 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 ${GRUP_KENARI}`}
                    >
                      {parca.grup}
                    </th>
                  ),
                )}
              </tr>
            ) : null}
            <tr>
              {secimAcik ? (
                <th className="w-10 border-r border-b border-slate-200 px-3 py-2 text-center dark:border-slate-700">
                  {tumunuSec ? (
                    <SecimDugmesi
                      secili={hepsiSecili}
                      etiket={t('ortak.tumunuSec')}
                      onClick={() => tumunuSec(!hepsiSecili)}
                    />
                  ) : null}
                </th>
              ) : null}
              {kolonlar.map((kolon) => {
                const siralanabilir = kolon.siralamaAnahtari !== undefined && siralamaDegistir
                const aktif = siralama?.anahtar === kolon.siralamaAnahtari

                return (
                  <th
                    key={kolon.anahtar}
                    aria-sort={
                      aktif ? (siralama?.yon === 'asc' ? 'ascending' : 'descending') : undefined
                    }
                    className={`border-r border-b border-slate-200 px-3 py-2 font-semibold whitespace-nowrap text-slate-700 last:border-r-0 dark:border-slate-700 dark:text-slate-200 ${hizaSiniflari[kolon.hizala ?? 'sol']} ${grupKenari(kolon)}`}
                  >
                    {siralanabilir ? (
                      <button
                        type="button"
                        onClick={() => siralamaDegistir(kolon.siralamaAnahtari ?? '')}
                        className="inline-flex cursor-pointer items-center gap-1 hover:text-blue-600 dark:hover:text-blue-400"
                      >
                        {kolon.baslik}
                        <span aria-hidden="true" className={aktif ? '' : 'opacity-30'}>
                          {aktif ? (siralama?.yon === 'asc' ? '▲' : '▼') : '↕'}
                        </span>
                      </button>
                    ) : (
                      kolon.baslik
                    )}
                  </th>
                )
              })}
            </tr>
            {toplamKonumu === 'ust-alt' ? toplamlariCiz('ust') : null}
          </thead>
          <tbody className="bg-white dark:bg-slate-900">
            {yukleniyor ? (
              <tr>
                <td
                  colSpan={kolonSayisi}
                  className="px-4 py-10 text-center text-slate-500 dark:text-slate-400"
                >
                  {t('ortak.yukleniyor')}
                </td>
              </tr>
            ) : null}
            {!yukleniyor && satirlar.length === 0 ? (
              <tr>
                <td
                  colSpan={kolonSayisi}
                  className="px-4 py-10 text-center text-slate-500 dark:text-slate-400"
                >
                  {t('ortak.kayitBulunamadi')}
                </td>
              </tr>
            ) : null}
            {!yukleniyor &&
              satirlar.map((satir, sira) => {
                const anahtar = satirAnahtari(satir)
                const satirSecilebilir = secilebilir ? secilebilir(satir) : true
                // Seçim vurgusu satıra özel renkten önce gelir
                const zemin = seciliAnahtarlar?.has(anahtar)
                  ? 'hover:bg-slate-50 dark:hover:bg-slate-800/50 bg-violet-50 dark:bg-violet-950/30'
                  : (satirSinifi?.(satir) ?? 'hover:bg-slate-50 dark:hover:bg-slate-800/50')

                return (
                  <tr key={anahtar} className={`transition-colors ${zemin}`}>
                    {secimAcik ? (
                      <td className="w-10 border-r border-b border-slate-100 px-3 py-2 text-center dark:border-slate-800">
                        {satirSecilebilir ? (
                          <SecimDugmesi
                            secili={seciliAnahtarlar.has(anahtar)}
                            etiket={t('ortak.satirSec')}
                            onClick={() => secimDegistir(anahtar)}
                          />
                        ) : null}
                      </td>
                    ) : null}
                    {kolonlar.map((kolon) => (
                      <td
                        key={kolon.anahtar}
                        className={`border-r border-b border-slate-100 px-3 py-2 last:border-r-0 dark:border-slate-800 ${hizaSiniflari[kolon.hizala ?? 'sol']} ${grupKenari(kolon)}`}
                      >
                        {kolon.render(satir, sira)}
                      </td>
                    ))}
                  </tr>
                )
              })}
          </tbody>
          {toplamSatirlari.length > 0 ? <tfoot>{toplamlariCiz('alt')}</tfoot> : null}
        </table>
      </div>
    </>
  )
}
