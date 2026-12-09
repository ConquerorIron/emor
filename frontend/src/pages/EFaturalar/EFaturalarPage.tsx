import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'

import { apiErrorKey } from '@/api/errors'
import { queryKeys } from '@/api/queryKeys'
import { Button } from '@/components/Button'
import { DataTable, type DataTableKolonu } from '@/components/DataTable'
import { ErrorState } from '@/components/ErrorState'
import { Input } from '@/components/Input'
import { KolonSecici } from '@/components/KolonSecici'
import { Modal } from '@/components/Modal'
import { Pagination } from '@/components/Pagination'
import { SelectField, type SecenekOgesi } from '@/components/SelectField'
import { Switch } from '@/components/Switch'
import { TarihInput } from '@/components/TarihInput'
import {
  LISTE_AZAMI_GUN,
  listeAraligiHatasi,
  tutarGoster,
  varsayilanBaslangic,
} from '@/features/efatura/bicim'
import { durumIsaretSinifi, durumSatirSinifi } from '@/features/efatura/durumRenkleri'
import {
  type EFatura,
  type EFaturaFiltresi,
  type EmorFiltresi,
  type ErpOkunduFiltresi,
  type FaturaKapsami,
  type FaturaSinifi,
  type FaturaYonu,
  excelIndir,
  type ExcelKolonu,
  faturalariGetir,
  GELEN_SAGLAYICILARI,
  type GizlenenlerFiltresi,
  pdfGetir,
  type Saglayici,
  SUBE_ADLARI,
  SUBELER,
  senkronBaslat,
  senkronDurumuGetir,
  statikMi,
  xmlIndir,
} from '@/features/efatura/efaturaApi'
import { EmorRozeti } from '@/features/efatura/EmorRozeti'
import { EmorVknRozeti } from '@/features/efatura/EmorVknRozeti'
import { GecmisDugmesi } from '@/features/efatura/GecmisPenceresi'
import { HizliFiltre } from '@/features/efatura/HizliFiltre'
import { IslendiAnahtari } from '@/features/efatura/IslendiAnahtari'
import { SubeSecimi } from '@/features/efatura/SubeSecimi'
import {
  DetayDugmesi,
  EvetHayirRozeti,
  Metin,
  OzetKartlari,
  PdfDugmesi,
  SiraNo,
} from '@/features/efatura/ListeParcalari'
import { PdfGoruntuleyici } from '@/features/efatura/PdfGoruntuleyici'
import { RedDugmesi } from '@/features/efatura/RedIslemi'
import { SapDurumu } from '@/features/efatura/SapDurumu'
import { SenkronDurumuPaneli } from '@/features/efatura/SenkronDurumuPaneli'
import { useDurumlaTazele, useFaturaListesi } from '@/features/efatura/useFaturaListesi'
import { useDebounce } from '@/hooks/useDebounce'
import { useIzin } from '@/hooks/useIzin'
import { useKaliciSiralama } from '@/hooks/useKaliciSiralama'
import { useKolonGorunurlugu } from '@/hooks/useKolonGorunurlugu'
import { bugunIso, tarihGoster, zamanGoster } from '@/utils/tarih'

import { ErpSenkronDugmesi } from './ErpSenkronDugmesi'
import { FaturaDetayi } from './FaturaDetayi'
import { GizlemeDugmesi } from './GizlemeDugmesi'
import { istisnaKoduFarkli } from './istisna'

const BOS_FILTRE: Omit<EFaturaFiltresi, 'baslangic' | 'bitis'> = {
  ara: '',
  durum: '',
  erp_okundu: '',
  emor: '',
  sinif: '',
  entegrator: '',
  sube: '',
  para_birimi: '',
  tip: '',
  istisna_kodu: '',
  istisnali: '',
  gizlenenler: '',
  emor_vkn: '',
}

/** Gizlenen fatura "Gizlenenleri de göster" açıkken soluk görünür */
const GIZLI_SATIR = 'opacity-55'

const ERP_FILTRELERI: readonly ErpOkunduFiltresi[] = ['evet', 'hayir', 'bilinmiyor']

const EMOR_FILTRELERI: readonly EmorFiltresi[] = [
  'islendi',
  'elle_islendi',
  'havuzda',
  'yok',
  'bilinmiyor',
]

const SINIFLAR: readonly FaturaSinifi[] = ['islendi', 'islenecek', 'red', 'red_islenmis']

/** Birleşik listede "SAP (Manuel İşle)" anahtarının solunda kalan kolonlar */
const SOL_KOLONLAR: ReadonlySet<string> = new Set(['sube', 'entegrator'])

const TARIH_BICIMI = /^\d{4}-\d{2}-\d{2}$/

/** Adresteki değer izinli kümedeyse o, değilse boş (elle yazılan adres süzgeci bozmaz) */
function adrestekiDeger<T extends string>(
  parametreler: URLSearchParams,
  ad: string,
  izinli: readonly T[],
): T | '' {
  const deger = parametreler.get(ad) ?? ''

  return (izinli as readonly string[]).includes(deger) ? (deger as T) : ''
}

/**
 * Adresteki süzgeç: alarm mailindeki bağlantı (?erp_okundu=hayir) ve panodaki
 * sayılar (?baslangic, bitis, entegrator, sinif, sube, gizlenenler) listeyi o
 * süzgeçle açar; panodaki sayı ile listenin toplamı aynıdır.
 */
function adrestekiFiltre(varsayilan: EFaturaFiltresi): EFaturaFiltresi {
  const parametreler = new URLSearchParams(window.location.search)
  const baslangic = parametreler.get('baslangic') ?? ''
  const bitis = parametreler.get('bitis') ?? ''

  return {
    ...varsayilan,
    ...(TARIH_BICIMI.test(baslangic) && TARIH_BICIMI.test(bitis) ? { baslangic, bitis } : {}),
    erp_okundu: adrestekiDeger(parametreler, 'erp_okundu', ERP_FILTRELERI),
    entegrator: adrestekiDeger<Saglayici>(parametreler, 'entegrator', GELEN_SAGLAYICILARI),
    sinif: adrestekiDeger(parametreler, 'sinif', SINIFLAR),
    sube: adrestekiDeger<EFaturaFiltresi['sube']>(parametreler, 'sube', [...SUBELER, 'bos']),
    gizlenenler: adrestekiDeger<GizlenenlerFiltresi>(parametreler, 'gizlenenler', [
      'dahil',
      'yalniz',
    ]),
  }
}

/** İstisna kodu hücresi; iki kaynak farklıysa kırmızı ve açıklamalı. */
function IstisnaKodu({ deger, farkli }: { deger: string | null; farkli: boolean }) {
  const { t } = useTranslation()

  if (deger === null) {
    return <span className="text-slate-400">—</span>
  }

  return farkli ? (
    <span
      className="rounded bg-red-100 px-1.5 py-0.5 font-semibold whitespace-nowrap text-red-800 dark:bg-red-950 dark:text-red-300"
      title={t('efatura.istisnaFarkli')}
    >
      {deger}
    </span>
  ) : (
    <span className="whitespace-nowrap">{deger}</span>
  )
}

type AcikPencere = { tur: 'detay' | 'pdf'; fatura: EFatura } | null

/**
 * İzibiz gelen / giden faturalar; `kapsam="tum"` ise bütün gelen kaynakların
 * (İzibiz, Protel, Logo, e-Arşiv / e-SMM) birleşik listesi (Tüm Faturalar —
 * kullanıcı isteği 2026-11-20). Birleşik listede ekran aynıdır; farkları: kendi
 * izinleri ve ucu (RED, "SAP (Manuel İşle)", geçmiş `tum` ekranıyla), "ERP
 * Okudu" → "eMOR Okudu", Entegratör kolonu ve filtresi, senkron ve gizleme yok
 * (sağlayıcı ekranlarında); onun yerine güncel olmayan posta kutusu uyarısı.
 * "SAP (Manuel İşle)" anahtarı ve SAP kolonu iki kapsamda da vardır.
 */
export function EFaturalarPage({
  yon,
  kapsam = 'izibiz',
}: {
  yon: FaturaYonu
  kapsam?: FaturaKapsami
}) {
  const { t } = useTranslation()
  const tum = kapsam === 'tum'
  const izinOneki = tum ? 'tum_faturalar' : 'efatura'
  const pdfIzni = useIzin(`${izinOneki}.pdf`)
  const excelIzni = useIzin(`${izinOneki}.disari_aktar`)
  const gizlemeIzin = useIzin('efatura.gizle')
  const gizlemeIzni = !tum && gizlemeIzin
  const senkronIzni = useIzin('efatura.senkron')
  const redIzni = useIzin(`${izinOneki}.red`)
  const isleIzni = useIzin(`${izinOneki}.isle`)
  const subeIzni = useIzin('tum_faturalar.sube')
  // RED ve işlem geçmişi uçları ekranın kapsamıyla (Tüm Faturalar / İzibiz)
  const islemEkrani = tum ? 'tum' : 'efatura'
  // Kalıcı sıralama / kolon seçimi ekran başına
  const ekranAnahtari = tum ? 'tum-faturalar' : `efatura-${yon}`

  const [filtre, setFiltre] = useState<EFaturaFiltresi>(() =>
    adrestekiFiltre({
      ...BOS_FILTRE,
      baslangic: varsayilanBaslangic(bugunIso()),
      bitis: bugunIso(),
    }),
  )
  const [sayfa, setSayfa] = useState(1)
  const [pencere, setPencere] = useState<AcikPencere>(null)
  const [excelSuruyor, setExcelSuruyor] = useState(false)
  // Gelen faturalar açılışta en son alınan üstte (kullanıcı isteği 2026-09-24)
  const { siralama, siralamaDegistir } = useKaliciSiralama(
    ekranAnahtari,
    yon === 'gelen' ? { anahtar: 'olusturma_zamani', yon: 'desc' } : null,
  )
  const kolonGorunurlugu = useKolonGorunurlugu(ekranAnahtari)

  // Arama yazarken her tuşta istek atılmaz; diğer filtreler anında uygulanır
  const ara = useDebounce(filtre.ara)
  const sorguFiltresi: EFaturaFiltresi = { ...filtre, ara }
  const tarihHatasi = listeAraligiHatasi(filtre.baslangic, filtre.bitis)

  const filtreDegistir = <K extends keyof EFaturaFiltresi>(alan: K, deger: EFaturaFiltresi[K]) => {
    setFiltre((onceki) => ({ ...onceki, [alan]: deger }))
    setSayfa(1)
  }
  // Sınıf hızlı filtreleri aynı alanı paylaşır: biri basılıyken diğeri kalkar
  const sinifDegistir = (sinif: FaturaSinifi) =>
    filtreDegistir('sinif', filtre.sinif === sinif ? '' : sinif)

  // Senkron durumu sağlayıcı ekranlarında; birleşik listede istenmez
  const durum = useQuery({
    queryKey: queryKeys.efatura.durum,
    queryFn: senkronDurumuGetir,
    enabled: !tum,
    // Senkron sürerken ya da sıradayken sık, aksi hâlde dakikada bir tazelenir
    refetchInterval: (sorgu) => {
      const veri = sorgu.state.data
      const suruyor =
        veri?.manuel_istek != null ||
        Object.values(veri?.yonler ?? {}).some((yonDurumu) => yonDurumu.calisiyor)

      return suruyor ? 5_000 : 60_000
    },
  })

  const { liste, eskiVeri, yenileniyor } = useFaturaListesi({
    queryKey: tum
      ? queryKeys.tumFaturalar.liste({ ...sorguFiltresi, siralama, sayfa })
      : queryKeys.efatura.liste(yon, { ...sorguFiltresi, siralama, sayfa }),
    queryFn: () => faturalariGetir(yon, sorguFiltresi, siralama, sayfa, kapsam),
    enabled: tarihHatasi === null,
    sayfa,
    setSayfa,
  })
  useDurumlaTazele(durum.data, yon, queryKeys.efatura.yonListeleri(yon))
  const eskiVeriSinifi = `transition-opacity ${eskiVeri ? 'opacity-50' : ''}`
  // Tüm Faturalar'da senkron paneli yok: duran posta kutusu burada söylenir (PRT-F3)
  const eskiKalanlar = tum ? (liste.data?.tazelik ?? []).filter((d) => !d.guncel) : []

  const excelAl = async (gorunenKolonlar: ExcelKolonu[], ortam: string) => {
    setExcelSuruyor(true)
    try {
      await excelIndir(yon, sorguFiltresi, siralama, sayfa, gorunenKolonlar, ortam, kapsam)
    } catch (error) {
      toast.error(t(apiErrorKey(error)))
    } finally {
      setExcelSuruyor(false)
    }
  }

  // Karşı taraf: gelen faturada gönderici, giden faturada alıcı
  const gelen = yon === 'gelen'

  // Kullanıcı isteği (2026-09-24) sırasıyla; hepsi göster/gizle seçilebilir
  const secilebilirKolonlar: DataTableKolonu<EFatura>[] = [
    // Birleşik listede en solda şube (alıcı PK'sından ya da elle — 2026-12-09) ve
    // satırın posta kutusu (kullanıcı isteği 2026-11-20)
    ...(tum
      ? [
          {
            anahtar: 'sube',
            baslik: t('efatura.kolon.sube'),
            siralamaAnahtari: 'sube',
            render: (f: EFatura) => <SubeSecimi fatura={f} izinli={subeIzni} />,
          },
          {
            anahtar: 'entegrator',
            baslik: t('efatura.kolon.entegrator'),
            siralamaAnahtari: 'entegrator',
            render: (f: EFatura) =>
              f.saglayici ? (
                <span className="font-semibold whitespace-nowrap">
                  {t(`efatura.saglayici.${f.saglayici}`)}
                </span>
              ) : null,
          },
        ]
      : []),
    // SAP (yazı): "SAP (Manuel İşle)" anahtarının sonucu, eMOR gibi (2026-11-26)
    ...(gelen
      ? [
          {
            anahtar: 'sap',
            baslik: t('efatura.kolon.sap'),
            siralamaAnahtari: 'sap',
            hizala: 'orta' as const,
            render: (f: EFatura) => <SapDurumu fatura={f} />,
          },
        ]
      : []),
    // ERP'deki aşama (gelen: havuz TOHOM_E_FATURA → muhasebe TOHOM_FATURA; giden: gönderilen listesi)
    {
      anahtar: 'emor',
      baslik: t('efatura.kolon.emor'),
      siralamaAnahtari: 'emor',
      hizala: 'orta',
      render: (f) => <EmorRozeti deger={f.emor_durumu} />,
    },
    {
      anahtar: 'erp_okundu',
      // Birleşik listede "eMOR Okudu" (kullanıcı isteği 2026-11-20)
      baslik: t(tum ? 'efatura.alan.emorOkundu' : 'efatura.alan.erpOkundu'),
      siralamaAnahtari: 'erp_okundu',
      hizala: 'orta',
      render: (f) => <EvetHayirRozeti deger={f.erp_okundu} />,
    },
    ...(tum
      ? [
          // Göndericinin VKN'si eMOR'daki bir kurum kartında mı (kullanıcı isteği 2026-11-25)
          {
            anahtar: 'emor_vkn',
            baslik: t('efatura.kolon.emorVkn'),
            siralamaAnahtari: 'emor_vkn',
            hizala: 'orta' as const,
            render: (f: EFatura) => <EmorVknRozeti kurum={f.emor_kurum} />,
          },
        ]
      : []),
    {
      anahtar: 'belge_no',
      baslik: t('efatura.kolon.faturaNo'),
      siralamaAnahtari: 'belge_no',
      render: (f) => <span className="font-semibold whitespace-nowrap">{f.belge_no}</span>,
    },
    {
      anahtar: 'belge_tarihi',
      baslik: t('efatura.kolon.tarih'),
      siralamaAnahtari: 'belge_tarihi',
      render: (f) => <span className="whitespace-nowrap">{tarihGoster(f.belge_tarihi)}</span>,
    },
    {
      anahtar: 'karsi_vkn',
      baslik: t('efatura.kolon.vkn'),
      siralamaAnahtari: 'karsi_vkn',
      render: (f) => <Metin deger={gelen ? f.gonderici_vkn : f.alici_vkn} />,
    },
    {
      anahtar: 'karsi_unvan',
      baslik: t('efatura.kolon.unvan'),
      siralamaAnahtari: 'karsi_unvan',
      render: (f) => <Metin deger={gelen ? f.gonderici_unvan : f.alici_unvan} genis />,
    },
    {
      anahtar: 'karsi_ad_soyad',
      baslik: t('efatura.kolon.adSoyad'),
      siralamaAnahtari: 'karsi_ad_soyad',
      render: (f) => <Metin deger={gelen ? f.gonderici_ad_soyad : f.alici_ad_soyad} />,
    },
    {
      anahtar: 'fatura_tipi',
      baslik: t('efatura.kolon.tip'),
      siralamaAnahtari: 'fatura_tipi',
      render: (f) => <Metin deger={f.fatura_tipi} />,
    },
    // Vergi istisna kodu iki kaynaktan (yalnız gelen): entegratördeki UBL esas,
    // ERP'deki (TOHOM_E_FATURA) yanında; farklıysa ikisi de kırmızı
    ...(gelen
      ? [
          {
            anahtar: 'izibiz_istisna_kodu',
            baslik: t('efatura.kolon.istisnaKoduEntegrator'),
            render: (f: EFatura) => (
              <IstisnaKodu deger={f.izibiz_istisna_kodu} farkli={istisnaKoduFarkli(f)} />
            ),
          },
          {
            anahtar: 'vergi_istisna_kodu',
            baslik: t('efatura.kolon.istisnaKoduErp'),
            render: (f: EFatura) => (
              <IstisnaKodu deger={f.vergi_istisna_kodu} farkli={istisnaKoduFarkli(f)} />
            ),
          },
        ]
      : []),
    {
      anahtar: 'tutar',
      baslik: t('efatura.kolon.tutar'),
      siralamaAnahtari: 'tutar',
      hizala: 'sag',
      render: (f) => <span className="whitespace-nowrap tabular-nums">{tutarGoster(f.tutar)}</span>,
    },
    {
      anahtar: 'para_birimi',
      baslik: t('efatura.kolon.paraBirimi'),
      siralamaAnahtari: 'para_birimi',
      render: (f) => f.para_birimi,
    },
    {
      anahtar: 'olusturma_zamani',
      baslik: t('efatura.kolon.alinmaZamani'),
      siralamaAnahtari: 'olusturma_zamani',
      render: (f) => (
        <span className="whitespace-nowrap">
          {zamanGoster(f.olusturma_zamani, { saniye: true })}
        </span>
      ),
    },
    {
      anahtar: 'irsaliye_no',
      baslik: t('efatura.kolon.irsaliyeNo'),
      siralamaAnahtari: 'irsaliye_no',
      render: (f) => <Metin deger={f.irsaliye_no} />,
    },
    {
      anahtar: 'siparis_no',
      baslik: t('efatura.kolon.siparisNo'),
      siralamaAnahtari: 'siparis_no',
      render: (f) => <Metin deger={f.siparis_no} />,
    },
    {
      anahtar: 'durum',
      baslik: t('efatura.kolon.durum'),
      siralamaAnahtari: 'durum',
      render: (f) => <Metin deger={f.durum_aciklamasi ?? f.durum} />,
    },
    {
      anahtar: 'zarf_durumu',
      baslik: t('efatura.kolon.faturaZarfDurumu'),
      siralamaAnahtari: 'zarf_durumu',
      render: (f) => (
        <Metin
          deger={
            f.gib_durum_kodu === null
              ? f.gib_durum_aciklamasi
              : `${f.gib_durum_kodu} ${f.gib_durum_aciklamasi ?? ''}`.trim()
          }
          genis
        />
      ),
    },
    {
      anahtar: 'yanit_aciklamasi',
      baslik: t('efatura.kolon.yanitAciklamasi'),
      siralamaAnahtari: 'yanit_aciklamasi',
      render: (f) => <Metin deger={f.yanit_aciklamasi} genis />,
    },
    {
      anahtar: 'gtb_ref_no',
      baslik: t('efatura.kolon.gtbRefNo'),
      render: (f) => <Metin deger={f.gtb_ref_no} />,
    },
    {
      anahtar: 'gcb_tescil_no',
      baslik: t('efatura.kolon.gcbTescilNo'),
      render: (f) => <Metin deger={f.gcb_tescil_no} />,
    },
    {
      anahtar: 'gcb_tarihi',
      baslik: t('efatura.kolon.gcbTarihi'),
      render: (f) => (
        <span className="whitespace-nowrap">{f.gcb_tarihi ? tarihGoster(f.gcb_tarihi) : '—'}</span>
      ),
    },
    {
      anahtar: 'gonderici_etiketi',
      baslik: t('efatura.kolon.gondericiBilgisi'),
      render: (f) => <Metin deger={f.gonderici_etiketi} />,
    },
    {
      anahtar: 'alici_etiketi',
      baslik: t('efatura.kolon.aliciBilgisi'),
      render: (f) => <Metin deger={f.alici_etiketi} />,
    },
    {
      anahtar: 'portal_notu',
      baslik: t('efatura.kolon.portalNotu'),
      render: (f) => <Metin deger={f.portal_notu} genis />,
    },
    // Eski Excel'deki alanlar (kullanıcı isteği 2026-09-24): ekranda da seçilebilir,
    // Excel tablonun aynısı olduğu için oraya da buradan gider
    {
      anahtar: 'ettn',
      baslik: t('efatura.kolon.ettn'),
      render: (f) => <span className="font-mono text-xs whitespace-nowrap">{f.ettn}</span>,
    },
    {
      anahtar: 'senaryo',
      baslik: t('efatura.kolon.senaryo'),
      siralamaAnahtari: 'senaryo',
      render: (f) => <Metin deger={f.senaryo} />,
    },
    {
      anahtar: 'vergi_tutari',
      baslik: t('efatura.kolon.vergiTutari'),
      siralamaAnahtari: 'vergi_tutari',
      hizala: 'sag',
      render: (f) =>
        f.vergi_tutari === null ? (
          <span className="text-slate-400">—</span>
        ) : (
          <span className="whitespace-nowrap tabular-nums">{tutarGoster(f.vergi_tutari)}</span>
        ),
    },
  ]

  // Sıra No sayfalar boyunca kesintisiz: sunucunun sayfa başlangıcından
  const ilkSira = liste.data?.meta.from ?? 1
  const gorunenKolonlar = secilebilirKolonlar.filter((kolon) =>
    kolonGorunurlugu.gorunurMu(kolon.anahtar),
  )
  const kolonlar: DataTableKolonu<EFatura>[] = [
    {
      // Sıra No en solda, her zaman görünür (kullanıcı isteği 2026-11-20)
      anahtar: 'sira_no',
      baslik: t('efatura.kolon.siraNo'),
      hizala: 'orta',
      render: (_f, sira) => <SiraNo deger={ilkSira + sira} />,
    },
    {
      // İşlemler (ikon) her zaman görünür (seçicide yok) — kullanıcı isteği 2026-09-24
      anahtar: 'islemler',
      baslik: '',
      render: (f) => (
        <div className="flex items-center gap-1">
          <DetayDugmesi onClick={() => setPencere({ tur: 'detay', fatura: f })} />
          {/* Logo / e-Arşiv satırının belgesi elimizde yok: PDF düğmesi yok (2026-11-26) */}
          {pdfIzni && !statikMi(f.saglayici) ? (
            <PdfDugmesi onClick={() => setPencere({ tur: 'pdf', fatura: f })} />
          ) : null}
          {gelen ? <RedDugmesi fatura={f} ekran={islemEkrani} izinli={redIzni} /> : null}
          <GecmisDugmesi fatura={f} ekran={islemEkrani} />
          {f.gizli ? (
            <span
              className="self-center rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-700 dark:bg-slate-700 dark:text-slate-200"
              title={t('efatura.gizleme.rozetAciklama', { kisi: f.gizleyen ?? '—' })}
            >
              {t('efatura.gizleme.rozet')}
            </span>
          ) : null}
        </div>
      ),
    },
    // Birleşik listede Şube ve Entegratör en solda kalır (2026-11-20, 2026-12-09); ardından
    // "SAP (Manuel İşle)" anahtarı her zaman görünür, sonra SAP | eMOR | eMOR Okudu (2026-11-26)
    ...gorunenKolonlar.filter((kolon) => SOL_KOLONLAR.has(kolon.anahtar)),
    ...(gelen
      ? [
          {
            anahtar: 'sap_isle',
            baslik: t('efatura.kolon.sapManuel'),
            hizala: 'orta' as const,
            render: (f: EFatura) => (
              <IslendiAnahtari fatura={f} izinli={isleIzni} ekran={islemEkrani} />
            ),
          },
        ]
      : []),
    ...gorunenKolonlar.filter((kolon) => !SOL_KOLONLAR.has(kolon.anahtar)),
  ]

  // Excel tablonun aynısı: görünen kolonlar, ekrandaki başlık ve sırayla
  const excelKolonlari: ExcelKolonu[] = gorunenKolonlar.map((kolon) => ({
    anahtar: kolon.anahtar,
    baslik: kolon.baslik,
  }))

  const secenekler = liste.data?.secenekler
  // Türkçe açıklama, parantez içinde İzibiz kodu: "Kabul Edildi (ACCEPTED)"
  const durumSecenekleri: SecenekOgesi[] = (secenekler?.durumlar ?? []).map((d) => ({
    value: d.deger,
    label: d.aciklama ? `${d.aciklama} (${d.deger})` : d.deger,
  }))
  const paraSecenekleri: SecenekOgesi[] = (secenekler?.para_birimleri ?? []).map((p) => ({
    value: p,
    label: p,
  }))
  // Giden faturada havuz aşaması yok
  // Havuz ve elle eşleştirme yalnız gelen faturada olur
  const emorSecenekleri: SecenekOgesi[] = EMOR_FILTRELERI.filter(
    (d) => gelen || (d !== 'havuzda' && d !== 'elle_islendi'),
  ).map((d) => ({ value: d, label: t(`efatura.emor.filtre.${d}`) }))
  const tipSecenekleri: SecenekOgesi[] = (secenekler?.tipler ?? []).map((d) => ({
    value: d,
    label: d,
  }))
  const istisnaSecenekleri: SecenekOgesi[] = (secenekler?.istisna_kodlari ?? []).map((d) => ({
    value: d,
    label: d,
  }))
  const erpSecenekleri: SecenekOgesi[] = ERP_FILTRELERI.map((d) => ({
    value: d,
    label: t(`efatura.${d}`),
  }))
  const entegratorSecenekleri: SecenekOgesi[] = GELEN_SAGLAYICILARI.map((d) => ({
    value: d,
    label: t(`efatura.saglayici.${d}`),
  }))
  const subeSecenekleri: SecenekOgesi[] = [
    ...SUBELER.map((d) => ({ value: d, label: SUBE_ADLARI[d] })),
    { value: 'bos', label: t('efatura.sube.bos') },
  ]
  // Seçili değer yeni aralığın seçeneklerinde yoksa da görünür kalır
  // (aksi hâlde kutu "Hepsi" derken filtre isteğe gitmeye devam eder)
  const secili = (ogeler: SecenekOgesi[], deger: string) =>
    deger === ''
      ? null
      : (ogeler.find((oge) => oge.value === deger) ?? { value: deger, label: deger })

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-2xl font-bold">
            {t(tum ? 'efatura.baslik.tum' : `efatura.baslik.${yon}`)}
          </h2>
          {tum ? (
            <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
              {t('efatura.tumAciklama')}
            </p>
          ) : null}
        </div>
        {excelIzni ? (
          <Button
            variant="yesil"
            onClick={() => {
              if (liste.data) {
                void excelAl(excelKolonlari, liste.data.kapsam.ortam)
              }
            }}
            title={t('efatura.excelAciklama')}
            yukleniyor={excelSuruyor}
            disabled={
              tarihHatasi !== null ||
              yenileniyor ||
              (liste.data?.meta.total ?? 0) === 0 ||
              excelKolonlari.length === 0
            }
          >
            {t('efatura.excel')}
          </Button>
        ) : null}
      </div>

      {/* Hızlı filtreler (kullanıcı isteği 2026-09-24): tekrar basınca kapanır */}
      <div
        className="mt-3 flex flex-wrap items-center gap-2"
        role="group"
        aria-label={t('efatura.hizliFiltre.baslik')}
      >
        <span className="text-sm font-semibold text-slate-500 dark:text-slate-400">
          {t('efatura.hizliFiltre.baslik')}
        </span>
        {/* Faturanın sınıfı (EK-01): RED faturalar işlenen / işlenmeyen süzgecine gelmez
            (kullanıcı isteği 2026-11-25); üçü aynı alanı paylaşır */}
        <HizliFiltre
          aktif={filtre.sinif === 'islenecek'}
          onClick={() => sinifDegistir('islenecek')}
        >
          {t('efatura.hizliFiltre.erpIslenmeyenler')}
        </HizliFiltre>
        <HizliFiltre aktif={filtre.sinif === 'islendi'} onClick={() => sinifDegistir('islendi')}>
          {t('efatura.hizliFiltre.erpIslenenler')}
        </HizliFiltre>
        {gelen ? (
          <HizliFiltre aktif={filtre.sinif === 'red'} onClick={() => sinifDegistir('red')}>
            {t('efatura.hizliFiltre.red')}
          </HizliFiltre>
        ) : null}
        {/* Panonun uyarı sayısından gelinmişse görünür; basınca kalkar */}
        {filtre.sinif === 'red_islenmis' ? (
          <HizliFiltre aktif onClick={() => sinifDegistir('red_islenmis')}>
            {t('efatura.hizliFiltre.redIslenmis')}
          </HizliFiltre>
        ) : null}
        {filtre.gizlenenler === 'yalniz' ? (
          <HizliFiltre aktif onClick={() => filtreDegistir('gizlenenler', '')}>
            {t('efatura.hizliFiltre.yalnizGizlenenler')}
          </HizliFiltre>
        ) : null}
        {gelen ? (
          // Entegratörde olup ERP havuzunda (TOHOM_E_FATURA) olmayanlar = eMOR "ERP'de yok"
          <HizliFiltre
            aktif={filtre.emor === 'yok'}
            onClick={() => filtreDegistir('emor', filtre.emor === 'yok' ? '' : 'yok')}
          >
            {t('efatura.hizliFiltre.havuzdaOlmayanlar')}
          </HizliFiltre>
        ) : null}
        {gelen ? (
          <HizliFiltre
            aktif={filtre.istisnali === 'evet'}
            onClick={() => filtreDegistir('istisnali', filtre.istisnali === 'evet' ? '' : 'evet')}
          >
            {t('efatura.hizliFiltre.istisnalilar')}
          </HizliFiltre>
        ) : null}
        {tum ? (
          <HizliFiltre
            aktif={filtre.emor_vkn === 'evet'}
            onClick={() => filtreDegistir('emor_vkn', filtre.emor_vkn === 'evet' ? '' : 'evet')}
          >
            {t('efatura.hizliFiltre.emorVknVar')}
          </HizliFiltre>
        ) : null}
        {gelen ? (
          // Gizlenen (bize ait olmayan) faturalar açılışta listede yok (kullanıcı isteği 2026-09-24)
          <div className="ml-auto">
            <Switch
              id={`efatura-gizlenenler-${yon}`}
              label={t('efatura.gizleme.goster', { adet: secenekler?.gizlenen_adet ?? 0 })}
              checked={filtre.gizlenenler === 'dahil'}
              onChange={(acik) => filtreDegistir('gizlenenler', acik ? 'dahil' : '')}
            />
          </div>
        ) : null}
      </div>

      <div className="mt-4">
        {!tum && durum.data ? (
          <SenkronDurumuPaneli
            yon={yon}
            durum={durum.data}
            senkronIzni={senkronIzni}
            senkronBaslat={senkronBaslat}
            durumAnahtari={queryKeys.efatura.durum}
            kapaliMesaji={t('efatura.senkronKapali')}
          >
            <ErpSenkronDugmesi yon={yon} />
          </SenkronDurumuPaneli>
        ) : null}
        {durum.isError ? (
          // Güncellik bilinmiyorsa liste güncel sanılmasın
          <ErrorState mesaj={t('efatura.durumAlinamadi')} tekrarDene={() => void durum.refetch()} />
        ) : null}
        {eskiKalanlar.map((d) => (
          <p
            key={d.saglayici}
            role="alert"
            className="mt-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
          >
            {t('efatura.tumGuncelDegil', {
              saglayici: t(`efatura.saglayici.${d.saglayici}`),
              zaman: zamanGoster(d.veri_zamani),
            })}
          </p>
        ))}
      </div>

      {/* Kısa değerli alanlar dar (tarih, ERP okudu, para birimi); sığmayan alta geçer */}
      <div className="mt-4 flex flex-wrap items-start gap-3">
        <div className="w-full sm:w-36">
          <TarihInput
            id="efatura-baslangic"
            label={t('efatura.baslangic')}
            value={filtre.baslangic}
            onChange={(deger) => filtreDegistir('baslangic', deger)}
            hata={tarihHatasi !== null ? t(tarihHatasi, { gun: LISTE_AZAMI_GUN }) : undefined}
          />
        </div>
        <div className="w-full sm:w-36">
          <TarihInput
            id="efatura-bitis"
            label={t('efatura.bitis')}
            value={filtre.bitis}
            onChange={(deger) => filtreDegistir('bitis', deger)}
            hata={tarihHatasi !== null ? t(tarihHatasi, { gun: LISTE_AZAMI_GUN }) : undefined}
          />
        </div>
        <div className="w-full sm:min-w-64 sm:flex-1">
          <Input
            id="efatura-ara"
            type="search"
            label={t('efatura.ara')}
            maxLength={100}
            value={filtre.ara}
            onChange={(olay) => filtreDegistir('ara', olay.target.value)}
          />
        </div>
        {tum ? (
          <div className="w-full sm:w-44">
            <SelectField
              id="efatura-sube"
              label={t('efatura.kolon.sube')}
              options={subeSecenekleri}
              value={secili(subeSecenekleri, filtre.sube)}
              onChange={(secim) =>
                filtreDegistir('sube', (secim?.value ?? '') as EFaturaFiltresi['sube'])
              }
              placeholder={t('efatura.hepsi')}
              isClearable
              isSearchable={false}
            />
          </div>
        ) : null}
        {tum ? (
          <div className="w-full sm:w-36">
            <SelectField
              id="efatura-entegrator"
              label={t('efatura.kolon.entegrator')}
              options={entegratorSecenekleri}
              value={secili(entegratorSecenekleri, filtre.entegrator)}
              onChange={(secim) =>
                filtreDegistir('entegrator', (secim?.value ?? '') as EFaturaFiltresi['entegrator'])
              }
              placeholder={t('efatura.hepsi')}
              isClearable
              isSearchable={false}
            />
          </div>
        ) : null}
        <div className="w-full sm:w-60">
          <SelectField
            id="efatura-durum"
            label={t('efatura.alan.durum')}
            options={durumSecenekleri}
            secenekBicimi={(secenek) => (
              <span className="inline-flex items-center gap-2">
                <span
                  aria-hidden="true"
                  className={`size-3 shrink-0 rounded-full border ${durumIsaretSinifi(secenek.value)}`}
                />
                {secenek.label}
              </span>
            )}
            value={secili(durumSecenekleri, filtre.durum)}
            onChange={(secim) => filtreDegistir('durum', secim?.value ?? '')}
            placeholder={t('efatura.hepsi')}
            isClearable
          />
        </div>
        <div className="w-full sm:w-36">
          <SelectField
            id="efatura-tip"
            label={t('efatura.kolon.tip')}
            options={tipSecenekleri}
            value={secili(tipSecenekleri, filtre.tip)}
            onChange={(secim) => filtreDegistir('tip', secim?.value ?? '')}
            placeholder={t('efatura.hepsi')}
            isClearable
          />
        </div>
        {gelen ? (
          <div className="w-full sm:w-40">
            <SelectField
              id="efatura-istisna"
              label={t('efatura.kolon.vergiIstisnaKodu')}
              options={istisnaSecenekleri}
              value={secili(istisnaSecenekleri, filtre.istisna_kodu)}
              onChange={(secim) => filtreDegistir('istisna_kodu', secim?.value ?? '')}
              placeholder={t('efatura.hepsi')}
              isClearable
            />
          </div>
        ) : null}
        <div className="w-full sm:w-36">
          <SelectField
            id="efatura-erp"
            label={t(tum ? 'efatura.alan.emorOkundu' : 'efatura.alan.erpOkundu')}
            options={erpSecenekleri}
            value={secili(erpSecenekleri, filtre.erp_okundu)}
            onChange={(secim) =>
              filtreDegistir('erp_okundu', (secim?.value ?? '') as ErpOkunduFiltresi)
            }
            placeholder={t('efatura.hepsi')}
            isClearable
            isSearchable={false}
          />
        </div>
        <div className="w-full sm:w-52">
          <SelectField
            id="efatura-emor"
            label={t('efatura.kolon.emor')}
            options={emorSecenekleri}
            value={secili(emorSecenekleri, filtre.emor)}
            onChange={(secim) => filtreDegistir('emor', (secim?.value ?? '') as EmorFiltresi)}
            placeholder={t('efatura.hepsi')}
            isClearable
            isSearchable={false}
          />
        </div>
        <div className="w-full sm:w-28">
          <SelectField
            id="efatura-para"
            label={t('efatura.alan.paraBirimi')}
            options={paraSecenekleri}
            value={secili(paraSecenekleri, filtre.para_birimi)}
            onChange={(secim) => filtreDegistir('para_birimi', secim?.value ?? '')}
            placeholder={t('efatura.hepsi')}
            isClearable
          />
        </div>
      </div>

      {tarihHatasi !== null ? (
        // Önceki aralığın listesi yeni filtreninmiş gibi gösterilmez
        <p
          role="alert"
          className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-300"
        >
          {t(tarihHatasi, { gun: LISTE_AZAMI_GUN })}
        </p>
      ) : liste.isError ? (
        <div className="mt-4">
          <ErrorState mesaj={t(apiErrorKey(liste.error))} tekrarDene={() => void liste.refetch()} />
        </div>
      ) : (
        <>
          {liste.data ? (
            <div className={`mt-4 ${eskiVeriSinifi}`}>
              <OzetKartlari ozet={liste.data.ozet} toplam={liste.data.meta.total} />
            </div>
          ) : null}
          {eskiVeri ? (
            <p role="status" className="mt-2 text-xs text-slate-500 dark:text-slate-400">
              {t('efatura.guncelleniyor')}
            </p>
          ) : null}
          {liste.data ? (
            // Uzun listede alta inmeden sayfa değiştirilebilsin (altta da aynısı var)
            <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
              <KolonSecici
                kolonlar={secilebilirKolonlar.map(({ anahtar, baslik }) => ({ anahtar, baslik }))}
                gorunurMu={kolonGorunurlugu.gorunurMu}
                degistir={kolonGorunurlugu.degistir}
                hepsiniGoster={kolonGorunurlugu.hepsiniGoster}
              />
              <Pagination
                sayfa={liste.data.meta.current_page}
                toplamSayfa={liste.data.meta.last_page}
                sayfaDegistir={setSayfa}
                disabled={liste.isFetching}
                boyutSeciciId="sayfa-boyutu-ust"
              />
            </div>
          ) : null}
          <div className={`mt-4 ${eskiVeriSinifi}`} aria-busy={liste.isFetching}>
            <DataTable
              kolonlar={kolonlar}
              satirlar={liste.data?.data ?? []}
              satirAnahtari={(f) => f.id}
              yukleniyor={liste.isPending}
              ustKaydirma
              // Bir boy küçük yazı: çok kolonlu liste (kullanıcı isteği 2026-11-20)
              yaziBoyutu="kucuk"
              satirSinifi={(f) => (f.gizli ? GIZLI_SATIR : durumSatirSinifi(f.durum))}
              siralama={siralama}
              siralamaDegistir={(anahtar) => {
                siralamaDegistir(anahtar)
                setSayfa(1)
              }}
            />
          </div>
          {liste.data ? (
            <div className="mt-4">
              <Pagination
                sayfa={liste.data.meta.current_page}
                toplamSayfa={liste.data.meta.last_page}
                sayfaDegistir={setSayfa}
                disabled={liste.isFetching}
                boyutSeciciId="sayfa-boyutu-alt"
              />
            </div>
          ) : null}
        </>
      )}

      <Modal
        acik={pencere !== null}
        kapat={() => setPencere(null)}
        baslik={
          pencere === null
            ? ''
            : t(pencere.tur === 'pdf' ? 'efatura.pdfBaslik' : 'efatura.detayBaslik', {
                no: pencere.fatura.belge_no,
              })
        }
        boyut={pencere?.tur === 'pdf' ? 'devasa' : 'genis'}
      >
        {pencere?.tur === 'detay' ? <FaturaDetayi fatura={pencere.fatura} /> : null}
        {pencere?.tur === 'detay' && gelen && gizlemeIzni ? (
          <GizlemeDugmesi
            fatura={pencere.fatura}
            degisti={(fatura) =>
              setPencere((onceki) =>
                onceki?.tur === 'detay' && onceki.fatura.id === fatura.id
                  ? { tur: 'detay', fatura }
                  : onceki,
              )
            }
          />
        ) : null}
        {pencere?.tur === 'pdf' ? (
          <PdfGoruntuleyici
            fatura={pencere.fatura}
            pdfGetir={(faturaId) => pdfGetir(faturaId, kapsam)}
            // XML yalnız İzibiz faturasında (Protel ve statik kaynaklarda yalnız PDF)
            xmlIndir={
              pencere.fatura.saglayici === undefined || pencere.fatura.saglayici === 'izibiz'
                ? (fatura) => xmlIndir(fatura, kapsam)
                : undefined
            }
          />
        ) : null}
      </Modal>
    </>
  )
}

export function GelenFaturalarPage() {
  return <EFaturalarPage yon="gelen" />
}

export function GidenFaturalarPage() {
  return <EFaturalarPage yon="giden" />
}

export function TumFaturalarPage() {
  return <EFaturalarPage yon="gelen" kapsam="tum" />
}
