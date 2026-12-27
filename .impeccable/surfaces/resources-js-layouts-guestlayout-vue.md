---
version: 1
slug: "resources-js-layouts-guestlayout-vue"
primary_target: "resources/js/Layouts/GuestLayout.vue"
related_targets: ["resources/js/Pages/Auth/Login.vue","resources/js/Pages/Auth/Register.vue","resources/js/Pages/Auth/ForgotPassword.vue","resources/js/Pages/Auth/ResetPassword.vue","resources/js/Pages/Auth/ConfirmPassword.vue","resources/js/Pages/Auth/VerifyEmail.vue"]
---

# Auth surface

- Mode: Operate
- Audience: KSI field officers in Pekanbaru who sign in, register, or recover access.
- Job: Complete the required authentication task without losing orientation in the internal system.
- Success: The active form is immediately clear, works with keyboard and mobile input, and preserves the existing Laravel/Inertia flows.
- Constraints: Preserve server-side auth behavior and the existing registration fields. Use the supplied split-screen identity, Pekanbaru boundary GeoJSON, and the approved coordinate grid. Keep Google sign-in absent.
- Design Read: Internal auth flow for KSI field officers, in an institutional cartographic language, dial ENERGY 2 / RHYTHM 1 / MOTION 1.

## Direction contract

### THESIS
Make the real Pekanbaru boundary the institutional identity of the auth entry point, instead of a generic centered sign-in card.

### OWN-WORLD
Use the pinned deep institutional green, Pekanbaru boundary linework and white form surface. The thin coordinate grid is a cartographic reference behind the real boundary, not a generic texture. Use workhorse typography for quick form reading, the existing horizontal BPJS logo and one green action color. Eye marks appear only on password visibility controls to identify their show/hide action.

### STORY
The left panel locates the system in Pekanbaru and identifies its KSI purpose. The right panel presents only the current auth task, its relevant feedback, and a clear next step.

### FIRST VIEWPORT
At desktop widths, a full-height split places the map context on the left and a left-aligned, bounded form column on white on the right. At mobile widths, hide the map, retain a compact logo header, and give the form the available width.

### FORM
seed: none (pinned). The guide pins the direction: "Arsitektur split-screen 2 kolom: Panel kiri hijau institusional pekat (`#0B3D26`) dengan wireframe SVG asli dari `/geojson/pekanbaru_kecamatan.geojson` dan grid koordinat tipis; panel kanan putih bersih (`#FFFFFF`) rata kiri."

### FINISH
"unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance"
