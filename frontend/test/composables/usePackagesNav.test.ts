import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mockNuxtImport } from '@nuxt/test-utils/runtime'
import { usePackagesNav } from '~/composables/usePackagesNav'

const getMock = vi.hoisted(() => vi.fn())
mockNuxtImport('useApi', () => () => ({ get: getMock }))

beforeEach(() => {
  getMock.mockReset()
  useState<boolean | null>('has-packages').value = null
})

describe('usePackagesNav', () => {
  it('knows there are packages when the public list has any', async () => {
    getMock.mockResolvedValue({ data: [{ id: 1 }] })
    const { hasPackages, checkPackages } = usePackagesNav()

    await checkPackages()

    expect(getMock).toHaveBeenCalledWith('/packages')
    expect(hasPackages.value).toBe(true)
  })

  it('knows there are none for an empty list, and checks only once', async () => {
    getMock.mockResolvedValue({ data: [] })
    const { hasPackages, checkPackages } = usePackagesNav()

    await checkPackages()
    await checkPackages()

    expect(hasPackages.value).toBe(false)
    expect(getMock).toHaveBeenCalledTimes(1)
  })

  it('keeps the link hidden when the check fails', async () => {
    getMock.mockRejectedValue(new Error('offline'))
    const { hasPackages, checkPackages } = usePackagesNav()

    await checkPackages()

    expect(hasPackages.value).toBeNull()
  })
})
