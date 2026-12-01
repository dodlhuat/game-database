// Ambient declarations for @dodlhuat/basix JS modules.
// basix ships real .d.ts files, but its package.json "exports" map
// ("./js/*": "./js/*") is extensionless, which TypeScript's own module
// resolution can't match (Vite's bundler resolver is more lenient and
// resolves it fine at runtime/build time). This shim exists solely to
// satisfy `nuxt typecheck` for the basix modules this project imports.

declare module '@dodlhuat/basix/js/virtual-dropdown' {
  export class VirtualDropdown {
    constructor(options: {
      container: HTMLElement
      options: { label: string; value: string | number }[]
      placeholder?: string
      searchable?: boolean
      multiSelect?: boolean
      onSelect?: (values: Array<string | number>) => void
    })
    setValue(values: Array<string | number>): void
    clearSelection(): void
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/push-menu' {
  export namespace PushMenu {
    function init(options?: { iconBasePath?: string }): void
    function destroy(): void
    function openPanel(el: HTMLElement): void
    function open(): void
    function close(): void
    function isOpen(): boolean
  }
}

declare module '@dodlhuat/basix/js/flyout-menu' {
  export interface FlyoutMenuOptions {
    triggerSelector?: string
    menuSelector?: string
    overlaySelector?: string
    closeSelector?: string
    submenuToggleSelector?: string
    linkSelector?: string
    direction?: 'right' | 'left'
    title?: string
    footerText?: string
    enableHeader?: boolean
    enableFooter?: boolean
  }
  export class FlyoutMenu {
    constructor(options?: FlyoutMenuOptions)
    open(): void
    close(): void
    setDirection(direction: 'left' | 'right'): void
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/group-picker' {
  export class GroupPicker {
    constructor(
      el: HTMLElement,
      data: Array<{
        id: string
        label: string
        subgroups?: Array<{ id: string; label: string }>
      }>,
      options?: {
        searchPlaceholder?: string
        selectAllLabel?: string
        deselectLabel?: string
        emptyLabel?: string
        onSelectionChange?: (selection: {
          parentGroups: string[]
          subgroups: Array<{ groupId: string; subgroupId: string }>
        }) => void
      }
    )
    setSelection(selection: {
      parentGroups: string[]
      subgroups: Array<{ groupId: string; subgroupId: string }>
    }): void
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/datepicker' {
  export interface DatePickerLocales {
    days: string[]
    months: string[]
    set?: string
    previous?: string
    next?: string
  }
  export interface DateRange {
    start: Date | null
    end: Date | null
  }
  export interface DatePickerOptions {
    mode?: 'single' | 'range'
    startDay?: number
    timePicker?: boolean
    min?: Date
    max?: Date
    locales?: DatePickerLocales
    format?: (date: Date) => string
    onSelect?: (date: Date | DateRange) => void
  }
  export class Datepicker {
    constructor(elementOrSelector: string | HTMLInputElement, options?: DatePickerOptions)
    destroy(): void
  }
  export { Datepicker as DatePicker }
}

declare module '@dodlhuat/basix/js/editor' {
  export class Editor {
    constructor(options: { root: HTMLElement; [key: string]: unknown })
    getHTML(): string
    setHTML(html: string): void
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/modal' {
  export class Modal {
    constructor(options: {
      content: string | HTMLElement
      header?: string
      footer?: string | HTMLElement
      closeable?: boolean
      [key: string]: unknown
    })
    show(): void
    hide(): void
    isVisible(): boolean
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/toast' {
  export type ToastType = 'success' | 'error' | 'warning' | 'info'
  export class Toast {
    constructor(options: {
      content: string
      header?: string
      type?: ToastType
      closeable?: boolean
      iconBasePath?: string
    })
    show(ms?: number): void
    hide(): void
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/utils' {
  export function escapeHtml(text: string): string
}

declare module '@dodlhuat/basix/js/lightbox' {
  export class Lightbox {
    constructor(options: {
      images: Array<{ src: string; alt?: string }>
      startIndex?: number
      [key: string]: unknown
    })
    show(): void
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/calendar' {
  export class Calendar {
    constructor(options: { container: HTMLElement; events?: unknown[]; [key: string]: unknown })
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/timepicker' {
  export interface TimeSpan {
    start: string
    end: string
  }
  export class TimeSpanPicker {
    constructor(
      elementOrSelector: string | HTMLElement,
      options?: {
        onChange?: (start: string, end: string) => void
        defaultStart?: string
        defaultEnd?: string
        fromString?: string
        toLabel?: string
      }
    )
    getValue(): TimeSpan
    setValue(start: string, end: string): void
    reset(): void
    isValid(): boolean
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/context-menu' {
  export interface ContextMenuItemDef {
    label: string
    icon?: string
    shortcut?: string
    disabled?: boolean
    destructive?: boolean
    action?: (target: HTMLElement) => void
    submenu?: ContextMenuInput[]
  }
  export type ContextMenuInput = ContextMenuItemDef | 'separator' | { group: string }
  export interface ContextMenuOptions {
    spritePath?: string
  }
  export class ContextMenu {
    constructor(
      selectorOrElement: string | HTMLElement | HTMLElement[],
      items: ContextMenuInput[],
      options?: ContextMenuOptions
    )
    destroy(): void
  }
}

declare module '@dodlhuat/basix/js/chart' {
  export type ChartType = 'line' | 'area' | 'column' | 'bar' | 'pie'
  export type ChartCurve = 'smooth' | 'linear' | 'step'
  export interface ChartDataPoint {
    label: string
    value: number
  }
  export interface ChartSeries {
    name: string
    data: ChartDataPoint[]
    color?: string
  }
  export interface ChartOptions {
    type: ChartType
    series: ChartSeries[]
    title?: string
    subtitle?: string
    height?: number
    showLegend?: boolean
    showGrid?: boolean
    showDataLabels?: boolean
    animate?: boolean
    curve?: ChartCurve
    stacked?: boolean
    innerRadius?: number
    yMin?: number
    yMax?: number
    iconBasePath?: string
    emptyMessage?: string
    onPointClick?: (series: ChartSeries, point: ChartDataPoint, index: number) => void
  }
  export class Chart {
    constructor(selector: string | HTMLElement, options: ChartOptions)
    update(series: ChartSeries[]): void
    setType(type: ChartType): void
    destroy(): void
  }
}
