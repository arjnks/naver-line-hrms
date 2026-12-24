# Design System Specification (`hrms-web/src/index.css`)

## Three-Layer Token Architecture

### Layer 1: Primitives (`@theme`)
- **Navy:** `--color-navy-900: #0C1744`, `--color-navy-800: #1E2547`, `--color-navy-700: #2A3566`
- **Orange:** `--color-orange-500: #FF6800` (decorative only), `--color-orange-600: #E55D00`, `--color-orange-700: #C2410C`, `--color-orange-800: #9A3412`, `--color-orange-text: #B94800`, `--color-orange-50: #FFF4EC`, `--color-orange-100: #FFD8BF`
- **Gold:** `--color-gold-400: #FFBC0B`
- **Canvas:** `--color-canvas-cool: #F4F6FA`

### Layer 2: Semantics
- `--color-background: #F4F6FA`
- `--color-surface: #FFFFFF`, `--color-surface-subtle: #F1F5F9`
- `--color-text-strong: #0F172A`, `--color-text-primary: #0C1744`, `--color-text-secondary: #475569`
- `--color-border-default: #E2E8F0`, `--color-border-strong: #CBD5E1`
- `--color-action-primary: #0C1744`, `--color-action-brand: #C2410C`
- `--color-status-success: #0F6B5B` / `#ECFDF8` / `#B2E4D9`
- `--color-status-warning: #92400E` / `#FFFBEB` / `#FDE68A`
- `--color-status-danger: #B42318` / `#FEF3F2` / `#FECDCA`
- `--color-status-info: #1E3A8A` / `#EFF6FF` / `#BFDBFE`

### Layer 3: Geometry, Elevation & Motion
- **Radii:** `--radius-control: 0.5rem` (`8px`), `--radius-card: 0.75rem` (`12px`), `rounded-full` for pills.
- **Shadows:** `--shadow-navy`, `--shadow-orange`, `--shadow-modal` (all navy/orange tinted, zero muddy neutral smudges).
- **Motion:** `modalEnter` (`160ms`), `toastEnter` (`180ms`), `cubic-bezier(0.2, 0, 0, 1)`, global `prefers-reduced-motion: reduce`.
- **Typography:** `'Inter Variable', Inter, 'Segoe UI', Roboto, system-ui, sans-serif`; strict 5-size scale (`text-xs`, `text-sm`, `text-base`, `text-xl`, `text-2xl`).
