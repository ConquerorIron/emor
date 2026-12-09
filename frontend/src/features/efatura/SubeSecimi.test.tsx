import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import '@/i18n/i18n'

import type { EFatura, FaturaSubesi } from './efaturaApi'
import { SubeSecimi } from './SubeSecimi'

const api = vi.hoisted(() => ({ sube: vi.fn() }))

vi.mock('./faturaIslemApi', () => ({ faturaSubeDegistir: api.sube }))

const OTOMATIK: FaturaSubesi = {
  deger: 'Tersane',
  elle: false,
  otomatik: 'Tersane',
  eden: null,
  zaman: null,
  secilebilir: true,
}

function fatura(sube: FaturaSubesi | undefined): EFatura {
  return { id: 21, belge_no: 'ABC2026000000001', sube } as EFatura
}

function ciz(f: EFatura, izinli = true) {
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(
    <QueryClientProvider client={queryClient}>
      <SubeSecimi fatura={f} izinli={izinli} />
    </QueryClientProvider>,
  )

  return screen.queryByRole('combobox', { name: 'ABC2026000000001 numaralı faturanın şubesi' })
}

describe('SubeSecimi', () => {
  beforeEach(() => {
    api.sube.mockReset()
  })

  afterEach(cleanup)

  it('otomatik şube turuncu görünür; seçilen şube bir kez kaydedilir', async () => {
    let bitir: (f: EFatura) => void = () => {}
    api.sube.mockReturnValue(new Promise<EFatura>((coz) => (bitir = coz)))
    const kutu = ciz(fatura(OTOMATIK))

    expect(kutu).not.toBeNull()
    expect(kutu).toHaveValue('')
    expect(kutu).toHaveClass('text-orange-600')
    expect(screen.getByRole('option', { name: 'Tersane (otomatik)' })).toBeInTheDocument()

    // Yanıt gelmeden ikinci seçim: tek istek (F5)
    fireEvent.change(kutu!, { target: { value: 'Avenuee' } })
    fireEvent.change(kutu!, { target: { value: 'HQ' } })

    await waitFor(() => expect(api.sube).toHaveBeenCalledTimes(1))
    expect(api.sube).toHaveBeenCalledWith(21, 'Avenuee')
    await waitFor(() => expect(kutu).toBeDisabled())
    bitir(fatura({ ...OTOMATIK, deger: 'Avenuee', elle: true }))
    await waitFor(() => expect(kutu).toBeEnabled())
  })

  it('elle seçilen şube koyu mavi görünür; otomatik seçeneği elle seçimi kaldırır', async () => {
    api.sube.mockResolvedValue(fatura(OTOMATIK))
    const kutu = ciz(
      fatura({
        ...OTOMATIK,
        deger: 'HQ',
        elle: true,
        eden: 'Ayşe',
        zaman: '2026-12-09T08:00:00+00:00',
      }),
    )

    expect(kutu).toHaveValue('HQ')
    expect(kutu).toHaveClass('text-blue-900')
    // Kayıtlı değer ASCII, görünen ad Türkçe
    expect(within(kutu!).getByRole('option', { name: 'Şantiye' })).toHaveValue('Santiye')
    expect(kutu?.title).toContain('Ayşe')

    fireEvent.change(kutu!, { target: { value: '' } })

    await waitFor(() => expect(api.sube).toHaveBeenCalledWith(21, null))
  })

  it('izni olmayan kullanıcıda kutu kapalıdır ve nedenini söyler', () => {
    const kutu = ciz(fatura(OTOMATIK), false)

    expect(kutu).toBeDisabled()
    expect(kutu).toHaveAttribute('title', 'Şubeyi değiştirme izniniz yok')
  })

  it('Logo ve e-Arşiv faturasında şube seçimi yoktur', () => {
    expect(ciz(fatura({ ...OTOMATIK, deger: null, otomatik: null, secilebilir: false }))).toBeNull()
    expect(screen.getByText('—')).toBeInTheDocument()
  })
})
