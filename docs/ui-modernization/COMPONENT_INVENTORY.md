# Shared Component Inventory (`hrms-web/src/components/ui/`)

| Component | Purpose & Variants | Key Accessibility Features |
|---|---|---|
| `Button` / `IconButton` | `primary`, `brand` (`#C2410C`), `secondary`, `outline`, `ghost`, `danger`; sizes `sm`/`md`/`lg`; `loading` spinner | `whitespace-nowrap`, `active:scale-[0.99]`, `aria-label` enforced on `IconButton` |
| `Badge` | `success`, `warning`, `danger`, `info`, `brand`, `neutral`; optional status `dot` | Consumes semantic `@theme` tokens with WCAG AA contrast |
| `Card` / `CardHeader` | Clean bordered surface with optional header/description/actions | Avoids heavy drop shadows and nested clutter |
| `Field` / `Input` / `Select` / `Textarea` | Standardized `h-9` form controls with hint and error slots | Auto `useId()` binding `htmlFor`, `id`, `aria-invalid`, `aria-describedby` |
| `Modal` | Native HTML `<dialog>` (`showModal()`) sizes `sm`/`md`/`lg`/`xl` | Built-in top-layer, `aria-modal`, Escape dismiss, focus trap, focus return, scroll lock |
| `ConfirmDialog` | Replaces native `window.confirm()` | Explicit destructive title, consequence copy, safe Cancel default |
| `Tabs` | Underline section navigation with optional count badge | `role="tablist"`, `role="tab"`, `aria-selected`, Left/Right/Home/End keys |
| `TableContainer` / `TableSkeleton` | Responsive horizontal table wrapper + pulse skeleton | `role="region"`, `aria-label`, `overflow-x-auto`, `aria-busy` |
| `ToastProvider` / `useToast` | Global fixed bottom-right toast queue | `aria-live="polite"`, `role="alert"` on errors, auto-dismiss + manual close |
| `Breadcrumbs` | Structured detail-page wayfinding | `aria-label="Breadcrumb"`, `aria-current="page"` |
| `PageHeader` | Unified title, description, breadcrumbs, action slot | Consistent vertical rhythm across modules |
| `EmptyState` | Centered placeholder with optional icon/action | Clear empty-list guidance |
| `Pagination` | Previous/Next pager with record total | Tabular numerals, disabled boundary states |
