# Ordexa design system: Playful Violet

The owner's visual identity, followed by every UI slice. The spec below is the source.

## Implementation

**Colours**

- Tokens are defined in [`resources/css/app.css`](../resources/css/app.css).
- The shadcn variables (`background`, `card`, `primary`, `muted`, `border`, `sidebar` and others) carry the light and dark palette values.
- The semantic pairs are Tailwind utilities, for example `bg-mint-container text-on-mint-container`, `bg-coral-container`, `text-on-sky-container` and `bg-primary-container`.
- The spec gives only light containers. Dark-theme containers are derived tints, and their text keeps AA contrast.
- Destructive buttons use a deeper coral (`#E11D48`), because white text on `#FB7185` fails AA.

**Status colours**

- To do uses the neutral surface, in progress uses sky, and done uses mint (`resources/js/lib/tasks.ts`).
- Bugs and blockers use coral. Deadlines and warnings use amber.
- Bug severity (`severityClasses` in `resources/js/lib/tasks.ts`): critical is coral, major is amber, minor is the neutral surface and trivial is muted. A coral bug icon (`BugMarker`) marks bugs wherever they are listed with tasks.

**Type**

- Inter is the body font (`font-sans`).
- Plus Jakarta Sans (`font-display`) is applied to headings, buttons, labels, badges and sidebar navigation in the base layer.
- JetBrains Mono (`font-mono`) is used for `kbd`, `code` and `samp`.
- The fonts plugin in `vite.config.ts` self-hosts all three at build time.
- The spec's type scale is a set of Tailwind font-size utilities, for example `text-display-lg`, `text-title-md`, `text-label-sm` and `text-mono-sm`. Each one sets the size, line height, letter spacing and weight. Use them for new UI.
- `cn()` registers these utilities with tailwind-merge. Without that, tailwind-merge treats `text-label-sm` as a colour and drops it when `text-primary` is also present.

**Shape**

- `--radius` is 10px, so `rounded-md` on buttons and inputs is 8px and `rounded-xl` on cards is 16px.

**Logo**

- `AppLogoIcon` inlines the layered mark from [`public/assets/g8.svg`](../public/assets/g8.svg) with fixed brand colours.
- The source logo files are in `public/assets/`.
- Favicons and web-app icons stay in `public/` root, because browsers request them there.

**Shell and dashboard**

The app shell and the workspace dashboard follow the owner's Stitch mock-ups: [desktop](design/stitch_design-desktop.html) and [mobile](design/stitch-design-mobile.html). They are kept verbatim and excluded from formatting. Their names and figures are placeholders, and they load Tailwind, fonts and images from CDNs, so open them only as references.

- **Sidebar:**
    - The header shows the workspace and has a collapse button.
    - Below it are Dashboard and Projects.
    - A project tree follows. The project being viewed expands to Overview, Tasks and Board.
    - The footer holds workspace settings and the user menu.
- **Top bar:**
    - Breadcrumbs on the left.
    - Density switch, light/dark toggle and "New project" on the right.
    - On small screens, the brand and a menu button replace the breadcrumbs.
- **Bottom navigation (below `md`):** Home, Projects, Settings and Menu.
- **Dashboard (`workspaces/show`):** welcome banner with doodle, active project cards, upcoming deadlines, open bugs and recent activity. It shows only real, workspace-scoped data (`WorkspaceDashboard`).
- **Server-side rendering:** the server can't know the viewer's timezone, so text that depends on it renders after hydration. Without this, SSR output and the browser's first render would not match.
    - Clock-dependent text (greeting, today's date, "5 minutes ago", Today or Overdue) uses `useNow()`.
    - Stored timestamps such as history, activity and "updated" dates use `<LocalTime>`.
    - The resolved light or dark theme uses `useHydrated()`.
    - Plain `YYYY-MM-DD` dates are safe to format directly.
- **Breakpoint:** the shell switches at `md` (768px), the shadcn sidebar's breakpoint. The spec says 1024px.

**Not adopted yet**

- Material Symbols icons: the app keeps Lucide's outline icons, already bundled. Switching would add an icon font.
- Mock-up widgets whose features don't exist yet. Each joins the dashboard with its own backlog item:
    - completion chart (M13)
    - time tracking and timer (M10)
    - mini calendar (M12)
    - recent documents (M07)
    - `⌘K` palette (M14)
    - notification inbox (M15)
    - "My tasks" (a cross-project task view)
- Each backlog item above adds its own bottom-navigation slot and top-bar control.
- The component sticker sheets (`components/*.html`) referenced below aren't in the repository.

---

## Spec

### Overview

Ordexa is a self-hosted open-source workspace for managing professional, freelance and personal projects. It brings together technical documentation, tasks, bugs, time tracking, developer journals and reports.

The **Playful Violet** identity balances four influences:

- the approachable warmth of Notion
- the colourful clarity of ClickUp
- the keyboard-first polish of Linear
- the speed of Raycast

**Audience:** software engineers, indie hackers, designers and small product teams who want a fast, joyful, self-hosted command centre.

**Design style:** crisp shadcn/ui-inspired cards and controls on clean neutral surfaces. Pastel semantic accents, colourful project icons and lightweight Notion-style doodle illustrations punctuate them.

**Do:**

- Use clean neutral surfaces (`light-surface`, `dark-surface`) with crisp 1px borders (`light-border`, `dark-border`) and generous whitespace.
- Pair pastel semantic tints with high-contrast `on-*-container` text for task statuses, priorities and project categories.
- Use Plus Jakarta Sans for UI and headings, Inter for documents and body text, and JetBrains Mono for issue keys, shortcuts and time or metric figures.

**Don't:**

- Use generic enterprise dashboard chrome, heavy drop shadows, excessive gradients, or glassmorphic `backdrop-blur` panels.
- Use `border-l-4` accent stripes on cards, or decorative `01 / 02 / 03` numbered badges.

### Colours

The palette anchors on **Primary Brand Violet** (`#7C3AED`) and **Lavender** (`#A78BFA`). Four pastel semantic accents support them: **Coral** (`#FB7185`), **Amber** (`#FBBF24`), **Mint** (`#34D399`) and **Sky** (`#60A5FA`). Light and dark themes are both first-class, and their tinted neutral surfaces avoid harsh pure white or pure black.

- **Primary brand and lavender:** primary actions, active navigation states, focus rings and chart highlights.
- **Coral:** bugs and urgent blockers.
- **Amber:** in-review items, warnings and deadlines.
- **Mint:** completed tasks, healthy builds and tracked time.
- **Sky:** documentation, info states and meetings.

| Token                                    | Value                 |
| ---------------------------------------- | --------------------- |
| primary-brand                            | `#7C3AED`             |
| lavender                                 | `#A78BFA`             |
| coral                                    | `#FB7185`             |
| amber                                    | `#FBBF24`             |
| mint                                     | `#34D399`             |
| sky                                      | `#60A5FA`             |
| primary-container / on-primary-container | `#EDE9FE` / `#3F008E` |
| coral-container / on-coral-container     | `#FFE4E8` / `#891933` |
| amber-container / on-amber-container     | `#FEF3C7` / `#5C4300` |
| mint-container / on-mint-container       | `#D1FAE5` / `#005137` |
| sky-container / on-sky-container         | `#DBEAFE` / `#004883` |

| Role              | Light     | Dark      |
| ----------------- | --------- | --------- |
| background        | `#F8F7FC` | `#14121B` |
| surface           | `#FFFFFF` | `#1D1A27` |
| sidebar           | `#F0EDF7` | `#191622` |
| border            | `#E5E1EF` | `#332E40` |
| on-surface        | `#211D2E` | `#F4F1FA` |
| on-surface-muted  | `#5D576B` | `#A9A2B6` |
| primary           | `#7C3AED` | `#A78BFA` |
| on-primary        | `#FFFFFF` | `#14121B` |
| surface-container | `#F3F0FA` | `#262233` |

### Typography

| Family            | Use                                                                   |
| ----------------- | --------------------------------------------------------------------- |
| Plus Jakarta Sans | headlines, labels, titles, navigation, buttons, KPIs                  |
| Inter             | body text, task descriptions, activity feeds, documentation           |
| JetBrains Mono    | issue keys (`ORD-142`), shortcuts (`⌘K`), timestamps, tabular figures |

| Style             | Family            | Size / line | Weight | Letter spacing |
| ----------------- | ----------------- | ----------- | ------ | -------------- |
| display-lg        | Plus Jakarta Sans | 36 / 44     | 700    | -0.75px        |
| display-lg-mobile | Plus Jakarta Sans | 28 / 36     | 700    | -0.5px         |
| headline-lg       | Plus Jakarta Sans | 24 / 32     | 700    | -0.4px         |
| headline-md       | Plus Jakarta Sans | 20 / 28     | 600    | -0.25px        |
| title-lg          | Plus Jakarta Sans | 16 / 24     | 600    | -0.1px         |
| title-md          | Plus Jakarta Sans | 14 / 20     | 600    | 0              |
| body-lg           | Inter             | 15 / 24     | 400    | 0              |
| body-md           | Inter             | 14 / 20     | 400    | 0              |
| body-sm           | Inter             | 12 / 16     | 400    | 0              |
| label-lg          | Plus Jakarta Sans | 14 / 20     | 600    | 0              |
| label-md          | Plus Jakarta Sans | 12 / 16     | 600    | 0.1px          |
| label-sm          | Plus Jakarta Sans | 11 / 14     | 600    | 0.2px          |
| mono-md           | JetBrains Mono    | 13 / 18     | 500    | 0              |
| mono-sm           | JetBrains Mono    | 11 / 16     | 500    | 0              |

Icons are outline icons with a 1.5–2px stroke, paired with custom inline SVG doodles.

### Layout and spacing

The app shell uses a 12-column fluid grid on a 4px/8px spacing scale.

- **Desktop (1024px and up):**
    - A collapsible 260px sidebar.
    - A 56px top bar with breadcrumbs, the `⌘K` command trigger, theme and density toggles, and the notification inbox.
    - 20–24px gutters.
- **Below 1024px:** the sidebar becomes a slide-over drawer, plus a bottom navigation bar with Dashboard, My Tasks, Command, Inbox and Projects.
- **Density:**
    - Comfortable: 20px card padding, 12px row padding.
    - Compact: 12px card padding, 8px row padding.

Spacing scale: xs 4, sm 8, md 12, lg 16, xl 20, 2xl 24, 3xl 32, section 40 (px).

### Elevation

Hierarchy comes from surface contrast and 1px borders, not heavy shadows.

- **Canvas:** the background colour.
- **Cards:** surface colour, a 1px border and `0 1px 2px rgba(33, 29, 46, 0.04)`.
- **Hover lift:** `translateY(-2px)` with `0 8px 20px -6px rgba(124, 58, 237, 0.12)`.
- **Overlays (command palette, modals, drawers):** a 1px border with a diffused shadow, never `backdrop-blur`.

### Shapes

| Element                 | Radius                                 |
| ----------------------- | -------------------------------------- |
| Buttons, inputs, badges | 8px (6px for compact tags and keycaps) |
| Cards and charts        | 16px, with inner tiles 12px or 8px     |
| Avatars, dots, pills    | full                                   |

### Motion

Motion is purposeful, spring-like, and respects `prefers-reduced-motion`. Only transform, opacity and colour animate.

| Motion        | Duration | Easing                           |
| ------------- | -------- | -------------------------------- |
| state-change  | 120ms    | ease-out                         |
| hover-lift    | 180ms    | `cubic-bezier(0.2, 0.8, 0.2, 1)` |
| surface-enter | 220ms    | `cubic-bezier(0.16, 1, 0.3, 1)`  |
| surface-exit  | 150ms    | `cubic-bezier(0.4, 0, 1, 1)`     |
| drawer-slide  | 260ms    | `cubic-bezier(0.16, 1, 0.3, 1)`  |

### Voice

- **Tone:** warm, direct, developer-literate and lightly playful.
- **Case:** sentence case everywhere.
- **Vocabulary:** Workspace, Project, Task, Bug, Doc, Journal, Sprint, Time log.
- **Actions:** verb-first labels, such as "New task", "Start timer" and "View all bugs".
- **Numbers:** `tabular-nums` for durations (`2h 45m`), counts, percentages and dates.
