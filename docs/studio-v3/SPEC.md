# Studio V3 specification: Storyline

**Approved by the owner on 2026-12-26**: prototype C, with loans from A and B. Behaviour marked **shared** is the same in all three prototypes. Reference for look and feel: C for everything, except the panel handles, layer tree and CSS drawer (A) and the guided setup and ready-made ideas (B), which take C's colours and type; this page wins where they differ, and [IMPLEMENTATION.md](IMPLEMENTATION.md) wins on security.

## 1. Information architecture

```
Studio
├─ Guided setup                 first visit, and any time from Story
├─ All pages (the wall)         every page as one customer meets it, as outlines
│  ├─ Before they buy           front page, shop, sign in, checkout
│  └─ As a customer             home, watch, subscriptions, billing
└─ One page (the canvas)
   ├─ Spine, left               parts in order; icons, or names when opened
   ├─ Canvas, middle            the page, live; toolbar on the chosen part
   ├─ Tools, right
   │  ├─ nothing chosen         Story · Design · Menu · Movement · CSS (Advanced)
   │  └─ a part chosen          Content · Look · Style · Who · Movement, CSS (Advanced)
   └─ Strip, bottom             Storyline (who sees what) or Widgets
Always there: Customer | Pages | Edit, page, find (Ctrl K), device, Simple/Advanced, undo, redo, Publish
Dialogs: Publish, History, Conflict, Theme, Import, Move to, Details, Reusable parts, Templates, Situations, Keys
```

One place per job. Seasons and effects live in Movement only and write the settings Paywarr Seasons already owns. The theme is chosen from Design. Pages come from the page contracts, never from a list in the editor.

## 2. Interaction

### Three views of one draft
A switch at the top, always visible and always free to use:

| View | Shows | Use it to |
|---|---|---|
| **Customer** | One page as one customer, the storyline strip open, Story or "Who" on the right | Follow a customer, decide who sees what |
| **Pages** | The wall: every page as an outline, for the customer in view | Get the whole shop in view, go somewhere |
| **Edit** | One page, the strip closed, the largest canvas, Design or the part's settings on the right | Work undisturbed on one page |

- Any view leads to any other in one press, also with unsaved changes. There is no "leave without saving?".
- Customer, page, device, chosen part, Simple/Advanced, draft and undo are the same in all three. After a visit to Pages the part is chosen again if you return to the same page.
- A tile opens Edit. A square in the strip opens Customer as that customer. Opening the strip by hand in Edit is the same as pressing Customer; opening Widgets stays in Edit.
- The view is kept in the address, so Back and a reload return to it (production; the prototype does not).

### The wall
- Tiles are **outlines drawn from the draft in the browser**: menu, fixed areas, parts with icon and name, in the shop's colours, without what this customer does not see. No request to the server.
- Resting on a tile for 0.26 s, or reaching it with the keyboard, loads the real preview **of that one page**. Moving on puts the outline back. On touch a press opens the page.
- Loading keeps the outline until the preview is ready; if it fails the outline stays and says "Preview not available".

### Guided setup (from B)
- Offered on the first visit and always from the Story panel. Five goals: look, menu, pages, movement and seasons, publish. Each asks a few questions with the current answer filled in, and shows the result in the same preview.
- It writes ordinary changes to the ordinary draft. You can leave at any question and carry on in any view; nothing is a separate mode or a separate configuration.
- **Ready-made ideas** ("Something for them") are suggested for the customer in view. Each is one undo step, shows its result at once, and says what it needs when it cannot be used. An idea is a template with a stage; extensions may add them.

### Panels and advanced tools (from A)
- Spine, tools and strip have handles: drag, or arrow keys on the handle; double-click restores. Limits: spine 48–360, tools 280–520, strip 120–420 px; the canvas never gets below 480 px. Sizes are kept per person. No handles below 900 px.
- Spine and tools can be hidden for the canvas alone.
- Advanced opens CSS as a drawer under the canvas, so page and code are seen together, and the full layer tree with drag, hide and move.

### The customer
- Six customers: Guest, New, Active, Several, Unpaid, Expired. Exactly one is in view. Choosing one changes the preview, the accent and the Story panel together. It never changes the document.
- **On the wall** the strip shows how many parts each customer sees on each page. A square opens that page as that customer. Pages they never reach are dimmed and say so.
- **On a page** the strip has a row for the chosen part and every part that is not for everyone; Advanced shows all top-level parts. A square is a toggle. Press and draw across squares to paint; one stroke is one undo step.
- Hatched squares cannot be chosen (a guest has no invoices) and say why.
- All squares on means "everyone" and stores nothing.
- When the window is lower than 820 px or narrower than 900, Pages starts with the strip closed; pressing Customer opens it.

### Choosing and changing (shared)
- One click chooses the innermost part; the name above the panel's heading chooses its container. Links and buttons in the preview do nothing.
- Changes show at once. Typing in one field within 0.9 s is one undo step. 60 steps are kept.
- On tablet or phone a change is for **all screens** until "Only phone" is chosen; a value that already differs on that screen stays its own. The choice is always visible above the fields.
- Every value says where it comes from ("From Meridian", "Your theme", "Only this part") and an own value can be reset to it.

### Placing (shared)
- Drag from Widgets or by the handle on the part. A line shows where it lands, a filled frame that it goes inside. A refused place turns red and says why in words.
- The same rule answers for mouse, keyboard, "Move to…", templates and imports. Limits: four levels, twelve parts in a container, a section only directly on the page, page areas may accept certain kinds only.
- No free pixel placement.
- **Without dragging:** press a widget to place it after the chosen part; Alt + arrows move, in and out of containers; "Move to…" lists every place, with reasons for the ones that are closed.
- Removing gives a message with Undo, not a question.
- Fixed parts (membership, cart, totals, payment, invoices, sign-in) are listed with a lock, cannot be chosen for editing, and explain themselves.

### Widgets (shared)
- Searchable, by category, each drawn in the current theme. What is unavailable stays visible, greyed, and says what it needs and where to fix it. "Yours" holds reusable parts and how often they are used.
- A reusable part is edited in one place; its panel names the pages it changes. "Make independent" cuts the tie.

### Menu (shared)
- A preset for each kind of screen: sidebar, folding sidebar, top bar, floating dock, bottom bar, top and bottom. Changing preset never drops an item; what does not fit goes under More.
- Items: page or address, own label and icon, order, one level of groups, who sees it (screens and customers; the prototype shows screens only).
- Home, Billing and Account cannot be removed. A refused address says what is wrong and stays in the field.

### Simple and Advanced (shared)
Simple shows six design values, the main fields of a part and "Who". Advanced adds every value, page-level values, screens, movement per part and CSS. Switching keeps the part, the values and undo. A value set in Advanced stays visible in Simple.

### Saving and publishing (shared)
| State | Words |
|---|---|
| Unsaved | "Not saved yet" |
| Saving, saved | "Saving", "Draft saved 14:02" |
| Failed | "Could not save. Try again", the work stays in the browser |
| Live | "Version 3 is live. 2 changes wait here" |

- A draft saves itself 1.1 s after the last change, also with mistakes in it.
- **Publish** lists what customers will notice, in words, then what must be put right (each with a button that goes there), then a note. Problems that stop: refused CSS, a part that cannot be read, a picture without a description, colours that cannot be read on each other. A part whose service is missing is only mentioned. Links that are not allowed and required menu items are refused earlier, when they are changed; the server checks them again.
- Someone else published meanwhile: three columns (what, yours, theirs). Changes that do not collide are combined; for the rest you choose. Your draft is never thrown away.
- History shows versions with the differences; bringing one back puts it in the draft, never straight live.
- An editor without the right to publish sees the same list and "Your role can edit and save. Ask an owner to publish".

### Keys (shared)
Ctrl K find · ↑ ↓ next part · Alt ↑ ↓ move · Alt → ← in and out · M move to · Ctrl D duplicate · H hide · Del remove · Ctrl Z / Ctrl Shift Z · Ctrl S save · F full screen · Esc let go, close, then back to the wall. Single letters work only while the canvas has focus, so they never collide with typing.

## 3. Design tokens

### The editor (its own, never the shop's)
| Token | Dark | Light | Use |
|---|---|---|---|
| `bench` | `#10131f` | `#dfe2ee` | behind everything |
| `panel` | `#1b2033` | `#ffffff` | surfaces |
| `field` | `#141828` | `#f4f5fa` | inputs |
| `over` | `#272e46` | `#eceef6` | hover, quiet buttons, empty squares |
| `rule` | `#323951` | `#ced3e2` | lines |
| `ink` / `quiet` | `#eef0f7` / `#a7aec4` | `#1a1f33` / `#555d76` | text |
| `onst` | `#10131f` | `#ffffff` | text on the customer's colour |
| `bad` / `good` / `warnbg` | `#ff9d97` / `#8fe0ae` / `#45391d` | `#ad2f36` / `#1b6b3d` / `#fbedcb` | messages |
| guest | `#a5baff` | `#3450c4` | |
| new | `#6fd6e0` | `#0a6875` | |
| active | `#7fdca0` | `#1b6b3d` | |
| several | `#c0e07c` | `#53690f` | |
| unpaid | `#ffc766` | `#875100` | |
| expired | `#ff9f99` | `#ad363c` | |

The customer in view sets `--st`; main button, selection, focus and chosen states use only that. Colour is never the only sign: the name stands beside it.

Type: Schibsted Grotesk, already shipped with Jade. 14/20 text, 12.5 small, 19 headings at 600. Space in steps of 4. Corners: 14 panels, 11 cards, 8 controls, 7 squares. One shadow, for things that float. Dark by default; light by choice, kept per person.

### The shop's (what an owner changes)
`accent, onAccent, background, surface, ink, muted, line` (colour), `scale` 85–130%, `weight` 300–800, `space` 8–56 px, `radius` 0–28 px, `border` 0–3 px, `shadow` none/soft/deep. Names, not a new store: each maps to the design's existing look fields in `theme.php` / `look-fields.php`; a design without a counterpart does not offer the value. Order of inheritance: design → your theme → page → part, each with its own tablet and phone values.

Presets (as the theme, calm, compact, bold) set shape and room, never colours.

## 4. Components of the editor

| Component | Must have |
|---|---|
| View switch | Customer, Pages, Edit as three toggle buttons with icon and name; only icons on small screens |
| Wall tile | outline, or one live preview at a time (both inert), name, number of parts, "They do not come here"; the whole tile is one button; hover moves the picture, not the button |
| Storyline strip | six customers as toggle buttons, rows of toggles named "Banner for Unpaid", hatched when impossible |
| Part toolbar | handle, one button per group, More; sits above the part, inside it when there is no room; labels fold to icons but the open one keeps its name |
| Tools panel | heading, where it lies, "Changes are for", fields; own scroll |
| Field | label, control, where the value comes from, reset, error beneath |
| Spine | icons with names for assistive technology; opened it is a tree |
| Widget card | picture, name, what it does or what it needs |
| Code editor | line numbers, colours, refused lines marked with why and what to do, scope, reset, list of what may be styled |
| Dialog | title, body that scrolls, actions; focus goes in and returns |
| Message | bottom centre, at most one, with Undo where that makes sense; stays while pointed at |

States for each control: rest, hover, focus, pressed, chosen, unavailable with reason, error. Unavailable things stay focusable (`aria-disabled`), so the reason can be read.

### Widgets
Each has ID, variants, settings and needs; the full list with values is `prototypes/core/registry.js`. First set: section, columns, grid, divider, hero, text, image, banner, button, questions, plans, subscriptions, invoices, credit, renewal, continue watching, new titles, requests, server status, time watched, spending. A widget must draw **ready, loading, empty, old, no answer and no access**, and never a zero for "unknown". A variant only some designs have (Meridian's rings, Ember's metal) is shown as unavailable in the others and falls back to the first variant when the design changes.

## 5. Small screens
| Width | Editor |
|---|---|
| over 1300 | everything as pictured |
| 901–1300 | find becomes an icon, toolbar shows icons, wall has two columns, tools 316 px |
| 320–900 | two rows on top; one column; tools and widgets come up from below, at most 72% high, with Done; the spine opens over the page; strip closed at first; preview starts as phone |

Nothing scrolls sideways at 320 px. Touch targets are at least 40 px on small screens. Dragging starts only from the handle, so the page can still be scrolled. The customer preview is offered at 1280, 768, 390 and 320 px.

## 6. Accessibility
- WCAG 2.2 AA in both appearances. Text 4.5:1, controls and focus 3:1, checked for each of the six customer colours.
- Everything dragging does, keys and lists do as well (2.5.7).
- The canvas is one stop in the tab order; arrows move inside it. Its role and keys are named on it.
- Changes are announced politely in words: "Text is now number 2 of 4 in Main".
- Errors are tied to their field with `aria-describedby`.
- Dialogs hold the focus and return it. Esc always goes one step back.
- Order on screen is order in the document. Zoom to 200% works like a narrower window.
- The view switch is a named group; the change is announced ("Pages").
- Icons alone carry a name. Miniatures are `inert` and hidden from assistive technology.
- Unreadable colour choices for the shop are caught before publishing.

## 7. Movement
**Studio:** the page grows out of its tile and back (420 ms, `cubic-bezier(.3,.7,.1,1)`, view transition; without support it simply changes). Colour follows the customer (450 ms). Panel content fades up 6 px (220 ms). Everything else is instant. Nothing moves by itself.

**The shop:** one level, Full, Calm or Off. Effects per part: still, rise into view, count up (figures only), light follows the pointer. A season is chosen from what Paywarr Seasons offers. The strictest wins, in this order: the visitor's device asks for less movement → shop level → season → part. Off also stops transitions. Calm keeps short fades and drops loops and particles. Figures stand at their final value when movement is reduced. The Movement panel shows what a visitor with reduced movement sees.

Animation never decides an outcome: calendar rewards stay on the server.

## 8. Words
Short, plain, about the shop. "Who sees it", not "visibility conditions"; "Look", not "variant"; "Details", not "variables". Buttons say what happens. A refusal says why and what to do instead. All strings are translatable; English only for now, as elsewhere.
