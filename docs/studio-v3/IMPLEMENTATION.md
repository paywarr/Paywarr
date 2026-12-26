# Studio V3: implementation handover

**Approved direction (owner, 2026-12-26):** C, Storyline, as the primary design, with the resizable panels and advanced editing tools of A and the guided setup and ready-made ideas of B. All functional requirements of the owner's brief stay in force; [section 7](#7-every-requirement-and-where-it-lands) traces them. Codex owns production; Claude does not start it. No merge, Docker build or release without a new approval.

For Codex. Builds on [the S0 proposal](../paywarr-studio-v3.md#proposed-architecture-and-contracts), which still holds except where section 1 says otherwise. Nothing here is built yet; no production file was touched in S1–S2. Prototype code shows behaviour and is not to be copied: it draws a likeness, trusts the browser and stores in `localStorage`.

## 1. Changes to the S0 proposal

| Change | Why |
|---|---|
| **Operations run in the browser; the server judges the whole result** on save, import and publish, instead of one server action per operation | Dragging and typing must answer at once, and a rule checked only per operation can be passed by a hand-made save. The browser gets the same placement rules as data and uses them to explain; the server decides |
| **One extra predicate, `when.stages`**, derived on the server | The design rests on it. See section 3 |
| **Document gains** `variant`, `style`, `when`, `hidden`, `name`, `shared`, `templates`, `css`, `season` | Needed by the required features; the S0 example had none of them. See section 2 |
| **`motion` stays one value and `season` points to Paywarr Seasons** | One owner for each effect, no copied settings |
| **Conflicts are combined by unit** (each theme value, each page, the menu), not by whole draft | Two people on two pages should not have to choose. Two on the same page do: finer merging risks a page nobody designed |
| **The wall draws light outlines; a real preview is loaded for one page at a time** | Owner's decision. Eight live pages at once would be the slowest screen in the admin |

Unchanged: closed page contracts, protected slots outside the document, one shared read-only renderer, native view when no overlay fits, the existing `Designs` transaction, CSS off at first, synthetic preview data.

## 2. The document

```json
{
  "schema": 1, "contract": 1, "parent": "meridian", "name": "Harbor winter",
  "tokens": {"radius": 14}, "at": {"mobile": {"tokens": {"space": 16}}},
  "dark": "theme", "motion": "calm", "season": "none",
  "pages": {"dashboard": {"tokens": {}, "regions": {"main": [
    {"id": "n13", "type": "core.columns", "version": 1, "variant": "equal",
     "props": {"columns": 2}, "at": {"mobile": {"columns": 1}},
     "style": {"space": 16}, "when": {"stages": ["new", "expired"], "devices": ["mobile"]},
     "hidden": false, "children": []}
  ]}}},
  "navigation": {"preset": {"desktop": "sidebar", "tablet": "collapsible", "mobile": "bottom"},
    "items": [{"id": "m5", "label": "Help", "icon": "faq", "children": [{"id": "m6", "route": "support"}]}]},
  "css": {"global": "", "page": {}, "node": {}},
  "shared": {"r1": {"name": "Winter offer", "node": {}}},
  "templates": {}
}
```

- Save only what differs. A missing key means "as below". Unknown keys, types, versions and variants are refused on import and kept but not drawn when an extension is off.
- `core.shared` nodes hold `ref`. A shared part may not contain another shared part.
- Text with details: `{{service.renews|14/01|no date yet}}` = field, format, fallback. Resolved on the server after policy checks, then escaped.
- Limits: 4 levels, 12 children, 60 nodes a page, 400 kB a document. The prototype checks levels, children and size; the node limit is new and to be confirmed by measuring.

### Contracts sent to the editor
One JSON answer, built from registries, authorised and cached by design + extension fingerprint: `designs`, `tokens`, `pages` (ordered `slot`s and `region`s with `only` and `limit`), `widgets`, `variables`, `navs`, `routes`, `effects`, `seasons`, `capabilities` (with what is missing and which admin page fixes it). `prototypes/core/registry.js` has the shape of each. The editor must work with a widget it has never heard of, from its schema alone; add one test extension that proves it.

Setting types: `text` (`long`, `vars`), `choice`, `range` (`min,max,step,unit`), `link`, `image`, each with `id, name, help, default, device`.

### Page areas
First Home and Dashboard, then the rest in S9.

| Page | Order; fixed in brackets |
|---|---|
| Home | [access] hero, main, end |
| Shop | top, [products], end |
| Checkout | top, [cart] [totals] [payment], help (text and questions only) |
| Dashboard | [membership] main, [extensions] end |
| Watch | main |
| Subscriptions | top, [services], end |
| Billing | top, [invoices], end |
| Login | brand (text, image, banner), [form] |

## 3. Customer stages

A stage is **presentation, never permission**. Policies, prices and grants do not read it, and data a customer may not have is not sent, whatever `when` says.

One customer has one stage, first match wins:

| Order | Stage | Rule on the signed-in customer's own records |
|---:|---|---|
| 1 | `guest` | not signed in |
| 2 | `unpaid` | an invoice is pending and due, or a service is suspended for non-payment |
| 3 | `many` | two or more active services |
| 4 | `active` | one active service |
| 5 | `expired` | had a service, none active now |
| 6 | `new` | everything else |

Unpaid comes before active because that customer has something to do. To settle with failing tests in S6: a pending first order (proposed: `new`), an invoice that is pending but not yet due (proposed: does not count), several ways a service can be suspended, and a family member who uses someone else's service (proposed: judged by their own access). Compute once per request, from queries the page already makes where possible. Do not store it and do not cache it across customers.

## 4. Where it goes

| Part | Place |
|---|---|
| Reader: resolve, compile, draw regions, stage, variables | below the editor, in the shared customer runtime, so pages survive if Studio is turned off |
| Rules: schema, placement, links, CSS, contrast | one PHP validator used by save, import, publish, templates and rollback |
| Regions | `@region('dashboard.main')`-style markers added to the shared views and the packs that replace them; an empty region prints nothing |
| Storage and transaction | `Designs` (`draft`, `saveDraft`, `publish`, `versions`, `import`, `export`). First fix the known hole: two first saves with revision `null` can overwrite each other |
| Preview | `Preview::show` / `values` and its middleware |
| Fields | `Designs::fields` / `parts`, unchanged source of what a design offers |
| Shell | the existing Theme Studio page, behind an opt-in switch, listed in the console's `Map.php`; the current editor stays until S10 |

Front end: plain ES modules and CSS, as in the prototype; no new framework. Livewire carries `load`, `save`, `publish`, `restore`, `import`, `preview`, not individual edits. Order of files to write: rules → document and undo → preview bridge → canvas selection → panel fields → view switch → strip → wall → guided setup.

### Preview
- One iframe on the canvas with the real page and synthetic customers. After an edit, send the changed region only; reload when the structure outside regions changes. Messages carry origin, session mark and schema.
- Selection outlines are drawn by the editor over the frame; the frame reports rectangles of `data-node`. No editor markup in published pages.
- **Wall:** outlines are drawn in the browser from the draft and the contracts, with no request. A real preview is requested only for the tile someone rests on or focuses, **never more than one at a time**; leaving cancels the request (`AbortController`). A finished one may be kept for the session by (draft revision, page, stage, device), at most eight. Never load all pages, not even one after another.
- **View switch:** one state object (`page, stage, device, selected, mode, view`) over one document. Changing view must not reload the document, save, or touch undo.
- Proposed budgets, to be confirmed by measuring in S3: an edit visible within 100 ms, the wall drawn within 200 ms with no request, one real tile within 1.5 s, saving within 500 ms, no request to a connected service from any preview.

### CSS
As S0: off until reviewed. The prototype's targets are the proposal: `:part, .card, .heading, .text, .button, .picture`, each with `:hover`, and spacing, colour, border, corner, shadow and type properties. Parse, check, write again from the parsed form. Refuse at-rules, `url()`, `var()`, `!important`, position, display and visibility. Scope is added by the server. Broken CSS may be saved in a draft, is left out of the preview and stops publishing.

### Rights
`edit`, `preview`, `publish`, `import`, `restore`. Import needs edit too, restore publishing needs publish. The server refuses; the editor explains.

### Recovery
A published page that cannot be drawn falls back to the last good version, then to the design's own view, and tells staff. A draft that cannot be read opens as "This draft cannot be opened" with download and start from live. Studio itself never needs the customer pages to work.

## 5. Phases with acceptance

Gates and rollback stay as in [S0](../paywarr-studio-v3.md#prioritized-gates). Added acceptance:

| Phase | Done when |
|---|---|
| S1 contracts | Six designs draw Home and Dashboard byte-for-byte as before with an empty document. A changed document appears in the right region in all six. Two simultaneous first saves: one wins, the other is told. SQLite and MariaDB |
| S2 choice | **Chosen 2026-12-26.** Still recommended before S3 is finished: two or three shop owners try the four tasks, findings in DECISIONS |
| S3 editing | The steps of `check.cjs` named 1 pass against the real editor. A part moved by mouse and by keys gives the same document. A refused place gives the same reason in browser and server. Budgets above measured. The view switch keeps customer, page, part, device, draft and undo in every direction. The wall sends no request by itself and never has more than one preview. Panels resize by mouse and keys and remember their size |
| S4 menu | Every preset on every screen keeps every item. Required links cannot be removed by a hand-made save. Bad-address list from the prototype refused on the server |
| S5 design, CSS, movement | Every value shows its source and resets. "All screens / Only phone" tested. A page with reduced movement has no running animation |
| S6 details and stages | One test per row of the stage table, plus two customers on one shop never seeing each other's text. Missing, old and refused data show words, never zero |
| S7 safety and reuse | Colliding publishes keep both people's work. Restore goes to the draft. Import of a damaged, foreign or too large file changes nothing. "Something for them" offers templates for the stage in view, each one undo step. Guided setup can be left at any question and continued in Edit with the same draft |
| S8 extensions | A test extension adds a widget, a variant, a detail, a menu page and an effect without a change in Studio; turning it off keeps its settings and hides it |
| S9 more pages | Remaining page areas. Pages without a contract yet show an outline marked "Not editable yet" |
| S10 finish | Keyboard-only run of all tasks, screen reader by ear, Safari and Chrome on real phones, both databases, Studio off and on, old editor removed after owner approval |

Keep `check.cjs` as the list of behaviours: port each step, do not reuse its selectors.

## 6. Traps found while prototyping

- Editing in phone view silently made phone-only changes. Hence "Changes are for".
- An event handler passed the clicked element into an action; scripted tests missed it, real clicks found it. Test with a real mouse.
- A tile that lifts under the pointer flickers at its edge. Move the picture, not the button.
- A drop line can land outside the visible canvas. Clip it.
- Replacing the DOM while someone types loses focus and caret. Patch, never replace.
- An imported number field accepted text, which was then drawn unescaped. Check the type of every value, not only its limits, and escape where it is drawn as well.
- A stroke across squares must be one undo step.

## 7. Every requirement and where it lands

The owner's brief for Studio V3, unchanged. "Shown" is where the prototypes demonstrate it; production coverage is tracked inline and in PROGRESS.md.

| Requirement | Specified | Shown | Phase |
|---|---|---|---|
| Choose page and theme, page hierarchy, choose sections | SPEC 1, 2 | A, B, C | S3 eight outlines, two editable, S9 remaining |
| Free change between customer, all pages, focused editing | SPEC 2, Three views | C | S3 shared state, visible counts and preview cancellation tested, parity partial |
| Sections, containers, columns, grids, widgets; duplicate and remove | SPEC 2, 4 | A, B, C | S1 regions tested with active Seasons card, ten content and layout widgets, S3 operations tested |
| Drag and drop with drop targets, outlines, handles, lines, empty places, refusals; keyboard and list instead | SPEC 2, Placing | A, B, C | S3 placement feedback, automated mouse, emulated touch and key ordering |
| Fixed and locked parts | section 2, Page areas | A, B, C (system locks). An owner's own lock on a part is not shown | S3 protected explanations and server refusals tested, S9 editable regions pending |
| Reusable sections, global components | SPEC 2, Widgets | A, B, C | S7 |
| Who sees a part: customer states, screens, capabilities; also product and category | section 3 | A, B, C, without product and category | Stage subset in S3, S6 pending |
| Widget library: search, categories, pictures, variants, unavailable, extensions | SPEC 2, 4 | A, B, C | S3 grouped search, miniatures, typed fields, variant fallback, availability partial, S8 pending |
| Navigation Builder: sidebar, top, bottom, dock, folding, hybrid; groups, labels, icons, links, order, per screen, who sees it; protected items | SPEC 2, Menu | A, B, C, visibility per screen only | S4 |
| Simple and Advanced over one configuration | SPEC 2 | A, B, C | S3 partial |
| Design for theme, page, part; inheritance shown; reset | SPEC 3 | A, B, C | S5 |
| Custom CSS: colours, scopes, live, checked, reset, draft and publish, recovery; no JS or PHP | section 4, CSS | A, B, C | S5 |
| Details with search, categories, availability, fallback, format | section 2 | A, B, C | S6 |
| Motion Studio with Seasons, Full/Calm/Off, effects, reduced motion | SPEC 7 | A, B, C | S5 |
| Six themes; duplicate, name, manage, inherit improvements, reset; templates; import and export | section 2, S0 | A, B, C. Adopting a changed parent is not shown | S3 named copy, switch and undo tested, radius and heading weight tested, remainder S5 and S7 |
| Ordinary shops and media hosting | SPEC 2 | A, B, C | S3 plans, paid totals, account and six lazy dashboard media widgets partial, S6 pending |
| Autosave, drafts, preview, publish, undo, history, summaries, bringing back, conflicts, recovery | SPEC 2, section 4 | A, B, C | S1 local DB tests passed (snapshot guard, document persistence and history), S3 selectable incremental synthetic regions, full canvas partial, S7 pending |
| Desktop, tablet, phone and 320 px previews; full screen | SPEC 5 | A, B, C | S3 partial, editor widths tested |
| Editor in light and dark, on small screens, WCAG 2.2 AA | SPEC 3, 5, 6 | A, B, C | S3 reduced motion and compact drawers tested in Chromium and WebKit, S10 pending |
| Resizable panels, layer tree, CSS drawer | SPEC 2, Panels | A | S3 panel controls tested in Chromium and WebKit, layer tree partial, CSS S5 |
| Guided setup and ready-made ideas | SPEC 2, Guided setup | B | S7 |

Dropping or postponing a row needs the owner's decision, recorded in [DECISIONS](DECISIONS.md).
