# Paywarr Studio V3: interactive prototypes

Three ways to edit the same theme. Open an `index.html` in a browser; there is nothing to install and nothing to start.

| | Prototype | Start from | State |
|---|---|---|---|
| A | [Professional Canvas](a-canvas/index.html) | the structure and the settings | Done |
| B | [Guided Creator](b-guide/index.html) | what you want to achieve | Done |
| C | [Creative Studio: Storyline](c-storyline/index.html) | the customer you design for | Done, **approved 2026-12-26** |

If the browser refuses fonts from `file://`, run `python3 -m http.server 8080` in this folder and open `http://localhost:8080/a-canvas/`.

**Everything is simulated.** No customers, prices, servers or payments are real, and no page makes a request to the outside. Work is kept in the browser's `localStorage`; "Try situations" has "Start over", and `#fresh` after the address does the same.

Comparison and recommendation: [DESIGN.md](../DESIGN.md).

## Files

- `core/registry.js`: what a server would supply: themes, tokens, widgets, page contracts, variables, customers.
- `core/engine.js`: the document, reversible operations, placement rules, link, CSS and import checks, publishing and conflicts.
- `core/preview.js`: the customer's page in a shadow root. A simplified likeness of the six themes, not their real templates.
- `core/kit.js`: dragging, keys, fields and dialogs shared by all three.
- `a-canvas/`, `b-guide/`, `c-storyline/`: layout, way of working and look of each prototype.
- `check.cjs`: walks the four tasks in [the handover](../HANDOVER.md) through the real interface. `node check.cjs a-canvas`
- `shots.cjs`: takes the pictures in [`../screenshots`](../screenshots). `node shots.cjs a-canvas`

The code shows behaviour. It is not meant to be copied into production: production validates on the server, and renders the real theme packs.
