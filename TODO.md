# Flapjacks and Sasquatches - TODO Items

## Critical Items

### Card Count Verification
**Status:** DONE (best available source)  
**Priority:** Medium  
**Current State:**
- Red Cards (Jack Deck): 101 cards
- Tree Cards (Tree Deck): 35 cards
- **Total: 136 cards**, matching the rulebook's "136 playing cards" (base game, without the Side of Bacon expansion)

**Source:** BoardGameGeek wiki component list (https://boardgamegeek.com/wiki/page/thing:39862:moreinfo).
- Changed: Flapjacks 3 -> 4, Cottonwood 6 -> 7, Red Oak 5 -> 6. Every other card already matched.
- The wiki lists 5x Flapjacks, but its own Plus/Minus total (28) and the 136 base count only fit 4 Flapjacks with 3 Side of Bacon.
- To confirm from a physical copy: 3 Side of Bacon cards (bacon logo, bottom right) means Flapjacks is 4; 5 Flapjacks means the wiki was right.

**Impact:** Low - game logic works with any quantities defined in material.inc.php

---

## Implementation Status

The game is fully playable on BGA Studio: full games run to the end under real and zombie play. The review findings and the fix batches are tracked in `REVIEW_PLAN.md`.

- [x] Core rules, all base-game cards, reactions, dice, scoring and the tiebreaker
- [x] Migrated to the module layout (`modules/php/Game.php`, `modules/php/States/`, `modules/js/Game.js`)
- [x] Zombie play in every state
- [x] UX pass: tooltips, target buttons with Cancel, "Being played" slot, player panels, dice in the log
- [x] Statistics wired up
- [x] Cleanup: no `console.log`, prefixed CSS, smaller images
- [ ] Pre-alpha checks (minified JS/CSS, spectator, replay, mobile width, turn-based), Game Metadata Manager
- [ ] Optional: undo before the roll
- [ ] Card count verification (above)

---

## Known Issues

*None currently*

---

## Notes

- Base game only (no expansions)
- No game variants
- No player count scaling
- Contest cards (Log Rolling, Speed Climb, Axe Throw, Chainsaw Carving) not in base game
- Expansion cards not in base game: Beavers, Sasquatch Rampage, Double Bladed Axe, Side of Bacon, Babe, Babe Biscuit, Give Me a Hand, Northern Justice

---

**Last Updated:** 2026-12-22
