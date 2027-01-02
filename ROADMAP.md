# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, `Fields\Store`, `Fields\Definition`, `Fields\Protected`, and the screen's "Added fields" tab (F1, F11); §15 item 1 is settled first. Milestone 2: `Classic\Filter`, `Classic\Save`, `Admin\Sorter` and the "Core fields" tab (F2, F4, F5). Milestone 3: `Blocks\Register` (F3, F6) and `Express\Guard` (F7). Milestone 4: `Orders\Values`, `Orders\Display`, `Privacy` (F8, F9). Milestone 5: `Health`, Copy diagnostics, the multisite and uninstall suites (F10, §14).

**Then: v0.2** (the **v0.2** rows of SPEC §4 and §7: conditions F12, cart rules F13, textarea and radio F14). v0.2 issues do not wait for a v0.1 release (Mike, 2026-12-25).

**v0.2 build order:** Milestone 6: `Fields\Definition` (the `condition` and `cart` keys, the two types) and `Fields\Rules`, with unit tests first (F12, F13, F14 rules). Milestone 7: the types on both checkouts: `Classic\AddedFields`, `Classic\Save`, `Blocks\Register` mapping, `Orders\Display`, `Privacy` (F14). Milestone 8: rules at the order: `Classic\Save` and `Classic\Filter` apply `Fields\Rules`; the block checkout shows such fields optional (F12, F13; SPEC §15 items 7, 8, 10 settled first). Milestone 9: `Classic\Conditions` (the script and data attributes), the form section in `Admin\Screen`, and the §10 budget tests.

**Then: v0.3** (banked, `priority:3`, after v0.2): conditions and cart rules on the block checkout (SPEC F15, §15 item 8), in two steps: step 1 the contract test that pins which keys WooCommerce's checkout document exposes, step 2 `Blocks\Register` maps only those keys to `hidden` and `required` rules. The planner files the two issues after the SPEC change merges.

**Next:** feedback from the first users, then the Pro candidates (in the Pro repo, once v0.1 ships). Decided by Mike, 2027-01-02 (#152): file upload is not doing; price-changing fields are a Pro candidate (Pro repo, not built here); multi-select waits until a user asks (SPEC §7, §15 item 9).
