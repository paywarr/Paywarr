# Studio V3: three designs and a recommendation

Three working prototypes of the same editor job, with the same shop, tasks and rules. [How to open them](prototypes/README.md). **The owner chose C, Storyline, on 2026-12-26**, with the resizable panels and advanced tools from A and the guided setup and ready-made ideas from B. The comparison below is kept as the reason. The [specification](SPEC.md) describes the approved design; [the implementation handover](IMPLEMENTATION.md) covers what is the same whichever is chosen.

## The three

| | A: Professional Canvas | B: Guided Creator | C: Storyline |
|---|---|---|---|
| Starts from | The page's structure | What you want to achieve | The customer you design for |
| Way of working | Tree, canvas and settings side by side; everything visible | Answer questions, use ready-made ideas; the page is a stack you rearrange | Pick a customer, see the whole shop as they meet it, zoom into a page, paint who sees each part |
| Looks like | Dense, square, neutral greys, one blue | Warm and roomy, spruce green, butter yellow | Ink blue; the only colour is the customer's, and it follows you everywhere |
| Best for | Someone who edits weekly and thinks in structure | The first hour, and owners who only change a little | Shops whose customers need different things: before buying, while paying, when it ends |
| Weak at | First visit: many panels at once | Fine control takes more steps | One new idea to learn |

![A](screenshots/a-canvas/a01-canvas-advanced-inspector.png)
![B](screenshots/b-guide/b01-overview-and-ideas.png)
![C: a part in hand](screenshots/c-storyline/c04-page-part-in-hand.png)
![C: the wall](screenshots/c-storyline/c01-wall-active-customer.png)

## Measured on the same tasks

Clicks from the first screen, counted by a script with a real mouse, not a study with people. Choosing in a list counts as two.

| Task | A | B | C |
|---|---:|---:|---:|
| Change the heading of a part | 2 | 2 | 3 |
| Change the theme's corners | 2 | 2 | 2 |
| Add an offer only expired customers see | 7 | 1 (ready-made) | 2 |
| Give phones a floating dock | 3 | 3 | 3 |
| See the page as an unpaid customer | 2 | 2 | 1 |
| Size of the shop on a 1600 × 1000 screen | 67% | 81% | 87% |
| Size of the shop on a 1366 × 768 screen | 49% | 68% | 69% |

B's single click only exists for offers someone prepared. For the third task A was built from scratch, by switching off five customers.

## Recommendation: C, with two loans

Choose **C**. Reasons, in order of weight:

1. **It solves the problem only Paywarr has.** Colours and columns are the same job in every editor. A Paywarr shop also has to greet a guest, calm someone with an unpaid invoice and win back someone whose service ended. In A and B that is one setting among many; in C it is the frame around everything, and mistakes show: an empty square is a customer who sees nothing.
2. **The shop is largest on the screen**, because the tools gather around the chosen part and there is no permanent tree.
3. **It is unmistakably its own product**, without decoration: its one colour carries information.

Borrow:

- **From B, the ready-made ideas**, as "Something for them" in the Story panel, chosen for the customer in view. This is what makes C easy the first day. It needs page templates, so it arrives with S7.
- **From A, resizable panels**, for people who edit CSS or long trees. Same exception to the open-sections rule as already asked for in [DECISIONS](DECISIONS.md).

Do not build two editors. Simple and Advanced are the same screen with more or fewer fields.

**What speaks against C, and what to do about it.** Drawing eight whole pages at once would be slow. **Settled by the owner:** the wall shows light outlines, and a real preview is loaded for one page at a time ([rules](IMPLEMENTATION.md#preview)). Prototype C now works this way. If you would rather have the most familiar tool, choose A: it is the least risky to learn for anyone who knows Webflow or Shopify. Contracts, engine and tests are the same for all three, so choosing late costs only the shell.

## What the prototypes do not prove

- Real people have not tried them. Before S3, let two or three shop owners do the four tasks in [the handover](HANDOVER.md).
- The shop in the preview is a simplified likeness of the six designs, not their templates.
- Checked in Chromium only, at 1600, 1280, 1024, 768, 390 and 320 px. Not on a real phone, in Safari or Firefox, or with a screen reader.
- Nothing about server speed, permissions or storage is shown by a prototype.
