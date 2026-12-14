# Design System — Glassmorphism UI

Dark ambient canvas + frosted-glass panels. Inspired by Discord (density), Teleparty (simplicity), modern streaming apps (polish). Pure CSS layered over **Bootstrap 5** — no preprocessor, no build step.

> **Flutter note (Phase 1):** the shipping UI is the Flutter app in `frontend/`. This document remains the **visual spec** — its tokens (colors, blur, radii, spacing, motion) are ported into Flutter `ThemeData` / `BoxDecoration`. The CSS/Bootstrap sections below are kept as the original reference implementation for that port.

---

## 1. Concept

```
┌─────────────────────────────────────────────────────────┐
│  ambient background: deep navy base + 3 soft glow orbs  │
│   (indigo / violet / cyan — fixed, non-scrolling)       │
│                                                         │
│    ┌────────────── glass ──────────────┐                │
│    │  frosted panel · 1px light border │  ◄── content   │
│    │  inner top highlight · soft shadow│                │
│    └───────────────────────────────────┘                │
└─────────────────────────────────────────────────────────┘
```

## 2. Design Tokens — `static/css/tokens.css`

```css
:root {
  /* ambient background */
  --bg-base: #0b0e1a;
  --orb-1: rgba(99, 102, 241, .35);   /* indigo glow   */
  --orb-2: rgba(168, 85, 247, .28);   /* violet glow   */
  --orb-3: rgba(34, 211, 238, .18);   /* cyan glow     */

  /* glass surfaces — 3 tiers */
  --glass-subtle: rgba(255,255,255,.04);
  --glass:        rgba(255,255,255,.07);
  --glass-strong: rgba(255,255,255,.12);
  --glass-border: rgba(255,255,255,.12);
  --glass-highlight: rgba(255,255,255,.25);

  /* blur + radius */
  --blur-sm: 8px;  --blur-md: 16px;  --blur-lg: 24px;
  --radius-sm: 10px; --radius-md: 16px; --radius-lg: 24px;

  /* typography */
  --text-primary: #f1f5f9;
  --text-muted: rgba(226,232,240,.65);

  /* status */
  --accent: #818cf8;
  --success: #34d399;
  --warning: #fbbf24;
  --danger: #f87171;
}
```

## 3. Core Classes — `static/css/components.css`

```css
.glass {
  background: var(--glass);
  backdrop-filter: blur(var(--blur-md)) saturate(140%);
  -webkit-backdrop-filter: blur(var(--blur-md)) saturate(140%);
  border: 1px solid var(--glass-border);
  border-radius: var(--radius-md);
  box-shadow: 0 8px 32px rgba(0,0,0,.35), inset 0 1px 0 var(--glass-highlight);
}
.glass-strong { background: var(--glass-strong); backdrop-filter: blur(var(--blur-lg)); }
.glass-subtle { background: var(--glass-subtle); backdrop-filter: blur(var(--blur-sm)); border-radius: var(--radius-sm); }
.glass-pill   { border-radius: 999px; }        /* buttons, badges, inputs */
.glass-hover:hover {
  transform: translateY(-4px);
  border-color: rgba(255,255,255,.25);
  transition: .2s ease;
}
.glow-accent { box-shadow: 0 0 24px rgba(129,140,248,.35); }
```

## 4. Page Treatments

| Page | Glassmorphism treatment |
|---|---|
| Login | centered `glass-strong` card (blur-lg), glowing accent, glass inputs with focus glow |
| Dashboard | grid of `glass` cards with `glass-hover` lift |
| Friends / Notifications | `glass` sidebar, `glass-subtle` rows, glowing online dots |
| Create / Join Room | `glass` form card, glass toggles, glowing room-code display |
| **Watch Room** | player in rounded `glass` frame; **floating `glass` control bar over video** (auto-hide on idle); right-side `glass` chat panel with `glass-subtle` bubbles; member drawer; invite modal `glass-strong` |
| Library / Upload | `glass` cards, dashed-glass dropzone, glowing progress track |
| Profile / Settings | glass avatar ring, glass tab nav, glass form sections |
| Admin Dashboard | `glass` KPI tiles, translucent table rows with sticky glass header, `glass-strong` modals |
| WhatsApp send modal | `glass-strong` modal, one-time credential reveal with copy button |

## 5. CSS Layering

```
1. bootstrap.min.css      (dark base)
2. tokens.css             (design tokens)
3. components.css         (glass utilities, buttons, inputs, cards, modals)
4. pages.css              (page-specific layout: watch room grid, admin grid)
```
Loaded in this order in `base.html`. Bootstrap is customized only via CSS variables where possible — no Sass build.

## 6. Responsive Rules

| Breakpoint | Behavior |
|---|---|
| ≥1200px (desktop) | watch room = player + right chat column; admin sidebar visible |
| 768–1199px (tablet) | chat column narrower; admin sidebar collapses to icons |
| ≤576px (mobile) | chat becomes **bottom sheet** (toggle); member list = drawer; controls stack; cards single-column |

## 7. Accessibility

1. **WCAG AA contrast:** `--text-primary` on glass ≥ 4.5:1 over `--bg-base`; muted text only for secondary info.
2. **Focus rings:** `:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }` on all interactive elements.
3. **`prefers-reduced-motion`:** disables hover lifts, glow pulses, sheet animations.
4. Never rely on color alone for status (add icons/text).
5. Keyboard navigable chat, modals (Bootstrap handles focus trap).

## 8. Performance Rules

1. `backdrop-filter` **only on fixed-size panels** — never full-page or continuously animated regions.
2. Watch-room video container uses a **semi-transparent gradient scrim instead of blur** (blur over `<video>` is expensive on mobile).
3. Ambient orbs are `position: fixed` with `pointer-events: none` — single paint, no scroll reflow.
4. **Fallback:** `@supports not (backdrop-filter: blur(1px))` → solid `rgba(15,18,30,.85)` backgrounds so older browsers get clean flat-dark panels instead of broken transparency.
5. Limit simultaneous blurred surfaces per viewport (rule of thumb: ≤4 `glass` panels visible).

## 9. File Layout

```
static/
├── css/
│   ├── tokens.css         # §2 tokens
│   ├── components.css     # §3 glass utilities + shared components
│   └── pages.css          # page layouts (watch room, dashboard, admin)
├── js/
│   ├── base.js            # nav, toasts, theme helpers
│   ├── room.js            # WebSocket sync client (Phase 5)
│   ├── chat.js            # live chat (Phase 6)
│   └── upload.js          # presigned upload + progress (Phase 7)
└── img/
```
