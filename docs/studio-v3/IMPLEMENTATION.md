# Studio V3: implementation handover

For Codex. Builds on [the S0 proposal](../paywarr-studio-v3.md#proposed-architecture-and-contracts), which still holds except where section 1 says otherwise. Nothing here is built yet; no production file was touched in S1–S2. Prototype code shows behaviour and is not to be copied: it draws a likeness, trusts the browser and stores in `localStorage`.

## 1. Changes to the S0 proposal

| Change | Why |
|---|---|
| **Operations run in the browser; the server judges the whole result** on save, import and publish, instead of one server action per operation | Dragging and typing must answer at once, and a rule checked only per operation can be passed by a hand-made save. The browser gets the same placement rules as data and uses them to explain; the server decides |
| **One extra predicate, `when.stages`**, derived on the server | The design rests on it. See section 3 |
| **Document gains** `variant`, `style`, `when`, `hidden`, `name`, `shared`, `templates`, `css`, `season` | Needed by the required features; the S0 example had none of them. See section 2 |
| **`motion` stays one value and `season` points to Paywarr Seasons** | One owner for each effect, no copied settings |
| **Conflicts are combined by unit** (each theme value, each page, the menu), not by whole draft | Two people on two pages should not have to choose. Two on the same page do: finer merging risks a page nobody designed |
| **Wall previews are fetched lazily and cached by draft revision** | Eight live pages at once would be the slowest screen in the admin |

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

Front end: plain ES modules and CSS, as in the prototype; no new framework. Livewire carries `load`, `save`, `publish`, `restore`, `import`, `preview`, not individual edits. Order of files to write: rules → document and undo → preview bridge → canvas selection → panel fields → strip → wall.

### Preview
- One iframe on the canvas with the real page and synthetic customers. After an edit, send the changed region only; reload when the structure outside regions changes. Messages carry origin, session mark and schema.
- Selection outlines are drawn by the editor over the frame; the frame reports rectangles of `data-node`. No editor markup in published pages.
- **Wall:** the tile's document is drawn once per (draft revision, page, stage, device), at most two at a time, only when in view, and kept for the session. Show the outline of the page's areas until it arrives.
- Proposed budgets, to be confirmed by measuring in S3: an edit visible within 100 ms, a tile within 1.5 s, the wall complete within 5 s, saving within 500 ms, no request to a connected service from any preview.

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
| S2 choice | The owner has chosen; two or three people have tried the four tasks; findings are in DECISIONS |
| S3 editing | The steps of `check.cjs` named 1 pass against the real editor. A part moved by mouse and by keys gives the same document. A refused place gives the same reason in browser and server. Budgets above measured |
| S4 menu | Every preset on every screen keeps every item. Required links cannot be removed by a hand-made save. Bad-address list from the prototype refused on the server |
| S5 design, CSS, movement | Every value shows its source and resets. "All screens / Only phone" tested. A page with reduced movement has no running animation |
| S6 details and stages | One test per row of the stage table, plus two customers on one shop never seeing each other's text. Missing, old and refused data show words, never zero |
| S7 safety and reuse | Colliding publishes keep both people's work. Restore goes to the draft. Import of a damaged, foreign or too large file changes nothing. "Something for them" offers templates for the stage in view |
| S8 extensions | A test extension adds a widget, a variant, a detail, a menu page and an effect without a change in Studio; turning it off keeps its settings and hides it |
| S9 more pages | Remaining page areas, wall complete |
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
