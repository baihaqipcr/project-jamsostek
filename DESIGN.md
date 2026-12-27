---
name: "BPJS Ketenagakerjaan — Potensi KSI"
description: "A field-oriented Pekanbaru workspace with a map-led, accessible authentication surface."
colors:
  auth-panel: "#0B3D26"
  auth-action: "#087A43"
  auth-action-hover: "#066235"
  auth-surface: "#FFFFFF"
  brand-blue: "#185fa5"
  brand-green: "#3b6d11"
  brand-teal: "#0e7c66"
  bpjs-green: "#3ab44a"
  bpjs-cyan: "#05addc"
  bpjs-lime: "#d6e65d"
  navy: "#12342a"
  navy-deep: "#08251b"
  text-primary: "#0f172a"
  text-label: "#1e293b"
  text-secondary: "#334155"
  text-muted: "#475569"
  input-border: "#cbd5e1"
  error: "#b91c1c"
  status-bg: "#ecfdf5"
  status-border: "#a7f3d0"
  status-text: "#065f46"
typography:
  headline:
    fontFamily: "Plus Jakarta Sans, Figtree, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.75rem"
    fontWeight: 600
    lineHeight: 1.25
    letterSpacing: "-0.025em"
  body:
    fontFamily: "Plus Jakarta Sans, Figtree, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: "1.5rem"
  label:
    fontFamily: "Plus Jakarta Sans, Figtree, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 500
    lineHeight: "1.25rem"
  control:
    fontFamily: "Plus Jakarta Sans, Figtree, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: "1.25rem"
rounded:
  md: "6px"
  lg: "8px"
  xl: "12px"
  2xl: "16px"
spacing:
  sm: "8px"
  md: "16px"
  lg: "24px"
components:
  auth-primary:
    backgroundColor: "{colors.auth-action}"
    textColor: "{colors.auth-surface}"
    rounded: "{rounded.lg}"
    height: "44px"
    padding: "0 16px"
  auth-primary-hover:
    backgroundColor: "{colors.auth-action-hover}"
  auth-input:
    typography: "{typography.control}"
    textColor: "{colors.text-primary}"
    rounded: "{rounded.lg}"
    height: "44px"
    padding: "0 14px"
---

# Design System: BPJS Ketenagakerjaan — Potensi KSI

## Overview
**Creative North Star: "The Pekanbaru Field Atlas"**

The authentication entry point treats Pekanbaru's real district boundaries as the system's institutional anchor. The split keeps that place-context beside a straightforward white form, so officers know which workspace they are entering without dashboard metrics or decorative claims.

The voice is grounded, precise, institutional, and locally rooted. On auth screens, surfaces stay flat and reading comes first: green belongs to the map field and primary action, while the approved coordinate grid remains a quiet cartographic reference behind the GeoJSON linework. This focused treatment sits alongside the existing green/cyan signed-in workspace; it does not replace that surface's current component styles.

Tailwind configures Plus Jakarta Sans and Figtree before the system sans fallbacks. No local or remote font loading was found in the app source, so the actual face depends on fonts available in the user's browser.

**Key Characteristics:**
- Real Pekanbaru GeoJSON boundary lines anchor the desktop sign-in surface.
- The approved thin coordinate grid supports the map context; it is not repeated behind the form.
- White form surfaces, restrained green actions, and readable Indonesian labels keep auth tasks clear.
- Mobile removes the map pane and retains a compact horizontal logo header.

## Colors
The product has an established BPJS green, cyan, and lime workspace palette; the auth surface adds a deeper institutional green and one focused action green. These roles are surface-specific, not a single gradient.

### Primary
- **Institutional Field Green** (#0B3D26): Desktop auth map panel and its coordinate context.
- **Action Green** (#087A43): Auth primary buttons, links, and keyboard-focus accents.
- **Action Hover Green** (#066235): Hover state for primary auth actions and links.
- **White Form Surface** (#FFFFFF): Auth form panel and mobile page background.

### Secondary
- **BPJS Green** (#3ab44a), **BPJS Cyan** (#05addc), and **BPJS Lime** (#d6e65d): Existing signed-in workspace identity colors; preserve their existing role in that surface.
- **Configured Brand Blue** (#185fa5), **Brand Green** (#3b6d11), and **Brand Teal** (#0e7c66): Values declared in the Tailwind theme; do not silently substitute them for the auth action colors.

### Neutral
- **Primary Text** (#0f172a): Auth headings and field values.
- **Label Text** (#1e293b) and **Secondary Text** (#334155): Field labels and supporting controls.
- **Muted Text** (#475569): Explanatory copy and secondary information.
- **Input Border** (#cbd5e1): Default auth field outline.
- **Error Red** (#b91c1c): Invalid field borders and validation feedback.
- **Status Green** (#065f46) on **Pale Green** (#ecfdf5) with **Mint Border** (#a7f3d0): Success and informational feedback.
- **Navy** (#12342a) and **Deep Navy** (#08251b): Existing signed-in shell surfaces.

### Named Rules
**The One Green Action Rule.** On auth screens, reserve #087A43 for the primary action and its related focus/link cues; hover darkens to #066235.

**The Pekanbaru Boundary Rule.** Keep the real GeoJSON as the map source. The fine coordinate grid belongs behind this linework, never as a substitute for it.

## Typography
**Body font:** The configured stack is Plus Jakarta Sans, Figtree, then the Tailwind system sans stack. No webfont is loaded by the application source, so do not assume either named face is present.

### Hierarchy
- **Headline** (600, 1.75rem / 28px, tight 1.25 line height, -0.025em tracking): Auth page title, aligned to the form.
- **Map-panel headline** (600, 30px, rising to 36px at `xl`, tight line height and tracking): Institutional context below the GeoJSON.
- **Body** (400, 0.875rem / 14px, 1.5rem / 24px line height): Supporting instructions and secondary copy.
- **Label** (500, 0.875rem / 14px, 1.25rem / 20px line height): Form labels; keep each label directly above its control.
- **Control text** (400, 0.875rem / 14px, 1.25rem / 20px line height): Input content.
- **Action text** (600, 0.875rem / 14px): Primary action labels.

## Layout
The desktop auth surface uses two equal columns at Tailwind's `lg` breakpoint (1024px): a full-height map panel and a white form panel. The form column centers a left-aligned content measure capped at 26rem (416px). At smaller widths, the map is hidden and the logo sits in a compact header above the form.

Use the observed responsive gutters: 24px on narrow screens, 40px from `sm` (640px), 48px from `lg`, and 64px from `xl` (1280px). The common form control and primary button height is 44px. Maintain the existing spacing rhythm rather than compressing labels and controls into one line.

## Elevation & Depth
The auth surface is flat: the map and form are separated by color and a clean vertical split, not card shadows. Inputs and buttons have no elevation shadow. The input's soft green box shadow is a keyboard-focus ring only, not a resting state.

The signed-in workspace still contains its existing translucent panels, blur, and layered shadows. Keep that treatment scoped to the current workspace components; do not carry it into this flat auth surface.

**Shadow Vocabulary**
- `none`: Resting auth inputs, primary button, and form surface.
- `0 0 0 3px rgba(8, 122, 67, 0.2)`: Focus ring around an auth input only.

**The Flat Entry Rule.** Keep the authentication form grounded on white; use border and tonal contrast for structure, with elevation reserved for a visible focus state.

## Shapes
Auth inputs, primary buttons, and status notices use an 8px radius (`rounded.lg` in Tailwind's radius scale). Use the established 6px, 8px, 12px, and 16px radius steps for smaller controls through larger workspace surfaces; do not make every control pill-shaped. Field outlines remain 1px and use the slate border token.

## Components
**Auth primary button.** A full-width, 44px-high green action with an 8px radius and centered white label. It darkens on hover, shows a distinct keyboard ring, and dims with a not-allowed cursor while disabled.

**Auth input.** A 44px-high white field with 14px/20px control text, a 1px slate border, 8px radius, and 14px horizontal padding. Focus uses the action-green ring; invalid fields switch to red and retain an invalid focus ring.

**Password visibility control.** The eye icon sits inside a 44px square button at the input's trailing edge. Its Indonesian `aria-label` changes with visibility, `aria-pressed` exposes the state, and the icon itself is hidden from assistive technology.

**Validation and status feedback.** Validation text is attached to its input with `aria-describedby` and announced with `role="alert"`. Success or informational status uses a bordered, pale-green message with `role="status"`.

**Pekanbaru map pane.** The desktop-only panel uses the deep green surface, a low-contrast 56px coordinate grid, and thin white paths projected from `/geojson/pekanbaru_kecamatan.geojson`. Loading and failure states are named in Indonesian; the actual boundary is never replaced with a decorative illustration.

**Brand header.** Keep the existing BPJS logo horizontal and legible in its white surround. On mobile it remains in a simple bordered header; do not add a second institution wordmark beside the logo.

## Do's and Don'ts
### Do:
- **Do** keep the real Pekanbaru district boundary and the approved coordinate grid together in the desktop auth panel.
- **Do** use #087A43 for auth actions and #066235 for their hover state.
- **Do** preserve the 44px auth control height, 8px radius, visible focus state, and Indonesian validation copy.
- **Do** keep the auth form flat and left-aligned on white, with the map hidden on mobile.

### Don't:
- **Don't** replace the map with generic imagery, invented geography, metrics, or unrelated decorative shapes.
- **Don't** add glass, glow, or decorative gradients to the auth surface.
- **Don't** spread the auth action green across every label, border, and background.
- **Don't** assume Plus Jakarta Sans or Figtree is loaded; retain the system fallback.
- **Don't** apply auth-specific flat-surface rules to the existing signed-in workspace without a separate redesign.
