export interface AdminStats {
  users: { total: number; pending: number; active: number }
  loans: { active: number; overdue: number; returned_today: number }
  copies: {
    to_review: number
    to_review_by_location?: { location: string; count: number }[]
  }
}

export type StatisticsRange = '30d' | '90d' | '365d' | 'all'
export type StatisticsBucket = 'day' | 'week' | 'month'
export type TokenSpending = 'BORROW' | 'EXTENSION' | 'RESERVATION' | 'LATE_FEE' | 'DEPOSIT_FORFEIT'
export type CopyCondition = 'NEW' | 'VERY_GOOD' | 'GOOD' | 'REVIEW' | 'DAMAGED' | 'LOCKED'

/** One bucket of a time series; `start` is the bucket's first day (YYYY-MM-DD). */
export interface StatisticsPoint {
  start: string
  value: number
}

/** A count compared with the previous period; null where there is none. */
export interface StatisticsKpi {
  value: number | null
  previous: number | null
}

export interface StatisticsGame {
  game_id: number
  title: string
  slug: string
}

/** GET /admin/statistics — aggregated, anonymous figures (StatisticsService). */
export interface AdminStatistics {
  range: StatisticsRange
  from: string
  to: string
  previous_from: string | null
  previous_to: string | null
  bucket: StatisticsBucket
  generated_at: string
  kpis: {
    registrations: StatisticsKpi
    loans: StatisticsKpi
    active_members: StatisticsKpi
    utilization: StatisticsKpi
  }
  members: {
    registrations_series: StatisticsPoint[]
    by_role: Record<'USER' | 'SUPPORTER' | 'MEMBER', number>
    status: Record<'PENDING' | 'ACTIVE' | 'SUSPENDED' | 'REJECTED', number>
    activity: { last_30d: number; last_90d: number; inactive: number }
    newsletter: { opted_in: number; opt_in_rate: number | null; sent: number; recipients: number }
  }
  loans: {
    series: { single: StatisticsPoint[]; package: StatisticsPoint[] }
    avg_duration_days: number | null
    extension_rate: number | null
    overdue_rate: number | null
    top_games: (StatisticsGame & { count: number })[]
    shelf_warmers: (StatisticsGame & { last_loan_at: string | null; added_at: string | null })[]
    most_reserved: (StatisticsGame & { waiting: number })[]
    by_location: { location_id: number | null; location: string | null; count: number }[]
  }
  inventory: {
    games: { value: number; added: number; added_previous: number | null }
    copies: { value: number; added: number; added_previous: number | null }
    by_condition: Record<CopyCondition, number>
    unavailable_games: {
      total: number
      games: (StatisticsGame & { reason: 'REVIEW' | 'DAMAGED' | 'LOCKED' | 'NO_COPY' })[]
    }
    damage_reports: StatisticsKpi
    return_conditions: Record<'GOOD' | 'WORN' | 'DAMAGED' | 'UNKNOWN', number>
    most_damaged: (StatisticsGame & { count: number })[]
  }
  /** Amounts in cents, gross, EUR — see StatisticsService for what counts. */
  finance: {
    currency: 'EUR'
    net_cents: number
    previous_net_cents: number | null
    memberships: {
      by_type: Record<'MEMBER' | 'SUPPORTER' | 'RENEWAL', { count: number; cents: number }>
      gross_cents: number
      refunded_cents: number
    }
    tokens: { count: number; tokens: number; gross_cents: number; refunded_cents: number }
    cancellation_payouts_cents: number
    series: { memberships: StatisticsPoint[]; tokens: StatisticsPoint[] }
    open: {
      duplicates: { count: number; cents: number }
      cancellations: { count: number; cents: number }
    }
  }
  token_flow: {
    purchased: number
    bonus_granted: number
    spent: number
    spent_by_type: Record<TokenSpending, number>
    expired: number
    returned: number
    /** legacy: carried-over tokens without a money value, included in normal */
    circulating: { normal: number; legacy: number; bonus: number; normal_value_cents: number }
  }
}

/** Laravel paginator meta, as the admin list endpoints return it. */
export interface PageMeta {
  current_page: number
  last_page: number
  total: number
}

export interface AdminCopy {
  id: number
  game_id: number
  game?: { id: number; title: string }
  condition: string
  borrow_count: number
  qr_code: string | null
  owner?: string | null
  notes: string | null
  is_available?: boolean
  last_return?: {
    return_condition: string
    returned_at: string
    user_name: string | null
    pickup_location: { id: number; name: string } | null
  } | null
}

export function useAdmin() {
  const api = useApi()

  // Dashboard
  const fetchStats = () => api.get<AdminStats>('/admin/dashboard')

  const fetchStatistics = (range: StatisticsRange) =>
    api.get<AdminStatistics>('/admin/statistics', { params: { range } })

  // Games
  const fetchAdminGames = (params?: Record<string, string | number | boolean>) =>
    api.get<{ data: unknown[]; meta: PageMeta }>('/admin/games', { params })

  const importGames = (file: File) => {
    const fd = new FormData()
    fd.append('file', file)
    return api.post<{ new: number; updated: number; total: number }>('/admin/games/import', fd)
  }

  const exportGames = () =>
    api.download(
      '/admin/games/export',
      'spiele.xlsx',
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    )

  const createGame = (formData: FormData) => api.post('/admin/games', formData)

  const updateGame = (id: number, formData: FormData) =>
    api.post(`/admin/games/${id}?_method=PUT`, formData)

  const deleteGame = (id: number) => api.delete(`/admin/games/${id}`)

  const uploadGameImages = (gameId: number, files: File[]) => {
    const fd = new FormData()
    files.forEach((f) => fd.append('images[]', f))
    return api.post<{ images: { id: number; url: string }[] }>(`/admin/games/${gameId}/images`, fd)
  }

  const deleteGameImage = (gameId: number, imageId: number) =>
    api.delete(`/admin/games/${gameId}/images/${imageId}`)

  // Tags
  const fetchAdminTags = () =>
    api.get<{ data: { id: number; name: string; slug: string }[] }>('/admin/tags')

  const createTag = (name: string) =>
    api.post<{ data: { id: number; name: string; slug: string } }>('/admin/tags', { name })

  const updateTag = (id: number, name: string) => api.put(`/admin/tags/${id}`, { name })

  const deleteTag = (id: number) => api.delete(`/admin/tags/${id}`)

  // Mechanics
  const fetchAdminMechanics = () =>
    api.get<{ data: { id: number; name: string; slug: string }[] }>('/admin/mechanics')

  const createMechanic = (name: string) =>
    api.post<{ data: { id: number; name: string; slug: string } }>('/admin/mechanics', { name })

  const updateMechanic = (id: number, name: string) => api.put(`/admin/mechanics/${id}`, { name })

  const deleteMechanic = (id: number) => api.delete(`/admin/mechanics/${id}`)

  // Copies
  const fetchCopies = (params?: Record<string, string | number>) =>
    api.get<{ data: unknown[]; meta: PageMeta }>('/admin/copies', { params })

  const createCopy = (data: unknown) => api.post('/admin/copies', data)

  const updateCopy = (id: number, data: unknown) => api.put(`/admin/copies/${id}`, data)

  const deleteCopy = (id: number) => api.delete(`/admin/copies/${id}`)

  const lookupCopy = (qrCode: string) =>
    api.get<{ data: AdminCopy }>('/admin/copies/lookup', { params: { qr_code: qrCode } })

  const approveCopy = (id: number, condition?: string) =>
    api.post<{ message: string; copy: AdminCopy }>(`/admin/copies/${id}/approve`, { condition })

  const markCopyDamaged = (id: number, notes?: string) =>
    api.post<{ message: string; copy: AdminCopy }>(`/admin/copies/${id}/mark-damaged`, { notes })

  // Loans
  const fetchAdminLoans = (params?: Record<string, string | number>) =>
    api.get<{ data: unknown[]; meta: PageMeta }>('/admin/loans', { params })

  const markOverdue = (id: number) => api.patch(`/admin/loans/${id}/overdue`)

  const sendOverdueReminder = (id: number) => api.post(`/admin/loans/${id}/remind`)

  // Newsletters
  const fetchNewsletters = () => api.get<{ data: unknown[] }>('/admin/newsletters')

  const sendNewsletter = (subject: string, body: string) =>
    api.post('/admin/newsletters', { subject, body })

  // Damage Reports
  const fetchDamageReports = (params?: Record<string, string | number>) =>
    api.get<{ data: unknown[]; meta: PageMeta }>('/admin/damage-reports', { params })

  // Email Templates
  const fetchEmailTemplates = () => api.get<{ data: unknown[] }>('/admin/email-templates')

  const updateEmailTemplate = (key: string, data: unknown) =>
    api.put(`/admin/email-templates/${key}`, data)

  const resetEmailTemplate = (key: string) => api.post(`/admin/email-templates/${key}/reset`, {})

  // Packages
  const fetchAdminPackages = () => api.get<{ data: unknown[] }>('/admin/packages')

  const createPackage = (data: unknown) => api.post('/admin/packages', data)

  const updatePackage = (id: number, data: unknown) => api.put(`/admin/packages/${id}`, data)

  const deletePackage = (id: number) => api.delete(`/admin/packages/${id}`)

  return {
    fetchStats,
    fetchStatistics,
    fetchAdminGames,
    createGame,
    updateGame,
    deleteGame,
    importGames,
    exportGames,
    uploadGameImages,
    deleteGameImage,
    fetchAdminTags,
    createTag,
    updateTag,
    deleteTag,
    fetchAdminMechanics,
    createMechanic,
    updateMechanic,
    deleteMechanic,
    fetchCopies,
    createCopy,
    updateCopy,
    deleteCopy,
    lookupCopy,
    approveCopy,
    markCopyDamaged,
    fetchAdminLoans,
    markOverdue,
    sendOverdueReminder,
    fetchNewsletters,
    sendNewsletter,
    fetchDamageReports,
    fetchAdminPackages,
    createPackage,
    updatePackage,
    deletePackage,
    fetchEmailTemplates,
    updateEmailTemplate,
    resetEmailTemplate,
  }
}
