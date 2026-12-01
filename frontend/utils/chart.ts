/**
 * Top of a value axis for counts. basix splits the axis into five equal
 * steps, so five times a "round" step (1, 2, 3, 4, 5, 6, 8, 10, 20, …)
 * keeps every tick a whole number with little headroom. Undefined leaves
 * the choice to basix.
 */
export function countAxisMax(max: number): number | undefined {
  if (max <= 0) return undefined
  const raw = max / 5
  const magnitude = 10 ** Math.floor(Math.log10(raw))
  const step = [1, 2, 3, 4, 5, 6, 8, 10].map((f) => f * magnitude).find((s) => s >= raw)!
  return Math.max(1, step) * 5
}

/**
 * Show every n-th axis label so that labels `spacing` apart and at most
 * `widest` wide never overlap.
 */
export function labelStep(spacing: number, widest: number, gap = 8): number {
  if (spacing <= 0 || widest <= 0) return 1
  return Math.max(1, Math.ceil((widest + gap) / spacing))
}
