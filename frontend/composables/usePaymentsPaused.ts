/**
 * Zahlungen pausiert (NUXT_PUBLIC_PAYMENTS_DISABLED=true): Mitglied werden,
 * verlängern und Token kaufen sind gesperrt. Gilt für alle, auch Admins —
 * das Backend lehnt die Checkouts ohnehin ab.
 */
export function usePaymentsPaused() {
  const disabled = useRuntimeConfig().public.paymentsDisabled
  return computed(() => !!disabled)
}
