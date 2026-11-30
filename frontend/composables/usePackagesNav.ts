/**
 * Whether there are active packages to show in the menu. Shared between the
 * flyout menu and the header nav, and checked once per visit; the admin
 * packages page updates it after changes.
 */
export function usePackagesNav() {
  const api = useApi()
  // null = not checked yet; the link stays hidden until we know
  const hasPackages = useState<boolean | null>('has-packages', () => null)

  async function checkPackages(): Promise<void> {
    if (hasPackages.value !== null) return
    try {
      const res = await api.get<{ data: unknown[] }>('/packages')
      hasPackages.value = res.data.length > 0
    } catch {
      // Leave it unknown (hidden) and try again on the next visit
    }
  }

  return { hasPackages, checkPackages }
}
