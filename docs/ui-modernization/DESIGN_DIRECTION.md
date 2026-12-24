# Design Direction Brief: NAVER LINE HRMS

## Selected Direction: Refined Enterprise Operations

Three directions were evaluated against enterprise credibility, data scanning speed, daylight Dubai office legibility, brand fidelity, and implementation consistency:

| Direction | Decision | Rationale |
|---|---|---|
| **1. Refined Enterprise Operations** | **Selected** | Light cool-slate canvas (`#F4F6FA`), crisp bordered white surfaces, deep brand navy (`#0C1744`), accessible burnt orange (`#C2410C` / `#B94800`), tabular slashed-zero numerals, restrained `150-180ms` motion, and 7/10 operational density. |
| 2. Dark High-Density Operations Console | Rejected | Poor parity with printable PDF payslips, Excel exports, and daylight office monitors; breaks official light-background brand logo integration. |
| 3. Ultra-Minimal Airy Administrative Suite | Rejected | Excess whitespace lowers scanning efficiency across 24 multi-column payroll, attendance, and audit tables. |

## Brand Identity Decisions

- **Preserved:** `#0C1744` Navy, `#FF6800` decorative orange accents/borders/focus rings, `#FFBC0B` gold primitive, official `logo_new.jpg` and `ngl_logo.jpg` untouched.
- **Accessibility corrected:** White text on `#FF6800` (`2.90:1`) and orange text on white/active nav (`2.90:1` / `2.68:1`) replaced with `#C2410C` (`5.18:1` with white) for solid CTA buttons and `#B94800` (`5.20:1` on white) for text/links/tabs. `slate-400` (`2.56:1`) promoted to `slate-600` (`7.58:1`).
- **Typography:** Self-hosted `Inter Variable` (`@fontsource-variable/inter`) with exact 5-size scale (`12px`, `14px`, `16px`, `20px`, `24px`), `tabular-nums`, and `slashed-zero` on monospace identifiers.
