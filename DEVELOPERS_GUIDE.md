# Flapjacks and Sasquatches - Developer's Guide

A Board Game Arena implementation of the card game "Flapjacks and Sasquatches" (2-8 players, base game plus the Side of Bacon expansion as a table option). This guide maps out the architecture so you know where to look when contributing or debugging.

## Tech Stack

- **Server:** PHP 8.4 on the current BGA framework: `Bga\GameFramework\Table`, with one class per state in `modules/php/States/`.
- **Client:** one ES module, `modules/js/Game.js`, using the BGA libraries `bga-cards`, `bga-dice` and `bga-animations`. There is no Dojo template, view file or `ebg/stock`.
- **Database:** MySQL (schema in `dbmodel.sql`). Cards live in the BGA Deck library's `card` table; the rest is raw SQL.
- **Assets:** CSS sprite sheets in `img/` (see "Images" below).

## File Map

| File | Purpose |
|------|---------|
| `modules/php/Game.php` | **All game rules.** Setup, `getAllDatas()`, card resolution, reactions, rolls, scoring, notifications. State classes call into it. |
| `modules/php/States/*.php` | **State machine.** One class per state: id, type, description, `getArgs()`, `onEnteringState()`, `#[PossibleAction]` actions and a `zombie()` per state. |
| `modules/php/material.inc.php` | **Card definitions.** `$this->jack_cards` (red deck), `$this->tree_cards`, sprite positions, game constants. |
| `modules/js/Game.js` | **Client UI.** Layout, card stocks, state handlers, action buttons, notification handlers, log formatting. |
| `flapjacksandsasquatches.css` | All styling. Every game class and id is prefixed `fj_` or `fj-`. |
| `dbmodel.sql` | Custom tables and `player` columns. |
| `stats.json` | Table and player statistics. |
| `gameinfos.inc.php` | Player counts, colours, metadata. |
| `gameoptions.json`, `gamepreferences.json` | Option 100 "Expansion": Base game / Side of Bacon (`Game::isExpansionOn()`). No preferences. |
| `rules.md` | Rules reference. |
| `REVIEW_PLAN.md` | The review findings and the batches of fixes, with playtest notes. |
| `BGA_PLATFORM_GUIDE.md`, `IMPLEMENTATION_PLAN.md` | Background notes from the first implementation (they predate the module layout). |

## Architecture Overview

```
CLIENT  modules/js/Game.js
  setup(gamedatas)            builds the layout and stocks from getAllDatas()
  onEnteringState / onLeavingState / onUpdateActionButtons
  bgaPerformAction("actX")    ─────────────┐
  notif_*(args)               ◄──────┐     │
                                     │     ▼
SERVER  modules/php/States/X.php     │   #[PossibleAction] actX()  → calls Game.php,
                                     │                               returns the next state class
        modules/php/Game.php ────────┘   $this->bga->notify->all / ->player
          │
          ▼
        MySQL: card, active_tree, cut_tree, player_equipment, player_help, player_modifiers
```

A state's `onEnteringState()` (for GAME states) or action method returns the next state's class name (`return ResolveCard::class;`), or a state id such as 99 for the end of the game.

## State Machine (Turn Flow)

```
10 StartTurn (game)            draw a tree if needed, draw a card, skip check
 └─ 30 PlayerTurn (active)     play or discard a card
     ├─ discard ───────────────────────────────────────────────┐
     └─ play ─ 31 SelectTarget (active)  pick a target / Cancel │
               └─ 32 CheckReaction (game)                       │
                   ├─ 33 ReactionWindow (multi-active)          │
                   │   └─ 34 ResolveReaction (game) ─ blocked ──┤
                   └─ 40 ResolveCard (game)                     │
                       ├─ 36 SelectTreesToSwitch (Switch Tags)  │
                       ├─ 41 SasquatchSighting (game, saves)    │
                       ├─ 43 ChooseTakeTree (Mating Season)     │
                       ├─ 44 ChooseCardToTake (Steal / Lure)    │
                       └────────────────────────────────────────┤
                                                                ▼
50 PreChoppingRoll (game)  ─ no axe or help ─────────────┐
 └─ 51 ChoppingRoll (active)                             │
     └─ 60 CheckTreeComplete (game) ◄────────────────────┘
         ├─ someone reached the winning score → 99 gameEnd
         └─ 70 NextPlayer (game) → 10
```

Reaction window rules: on real-time tables every opponent is prompted, and players with no matching reaction card get a Pass button that clicks itself. On turn-based tables only players holding a matching card are prompted.

## Key Patterns

### Player actions

1. The client calls `this.bga.actions.performAction("actPlayCard", { card_id })` (or `bgaPerformAction`).
2. The current state's `#[PossibleAction] public function actPlayCard(int $card_id, int $activePlayerId)` runs. Parameters are typed, so BGA validates them.
3. It calls a `Game.php` method, which checks the rules and throws `UserException(clienttranslate(...))` when the move is not allowed.
4. It sends notifications and returns the next state class.

### Notifications

- Use `$this->bga->notify->all("name", clienttranslate('${player_name} ...'), [...])` or `->player($player_id, ...)`.
- Pass `player_id`; the framework fills `player_name` from it. Other player names (target, owner) are passed as their own args.
- Translatable values go in `i18n`. Nested pieces use `['log' => clienttranslate('...'), 'args' => [...]]`.
- On the client, each `notif_name(args)` handler is found by name.
- `bgaFormatText(log, args)` in Game.js colours player-name args and turns `dice_faces` / `die_result` into dice icons. The reloaded log keeps only the args the message uses, so build anything shown in the log from those args.

### Card lookup

Cards are identified by `card_type` (`'jack'` or `'tree'`) and `card_type_arg` (the key into the material arrays):

```php
$card = $this->cards->getCard($card_id);            // BGA Deck row
$def  = $this->getCardDefinitionForCardId($card_id); // material.inc.php entry
```

The pending card (the one being played) sits in the `limbo` location until it resolves. The client shows it in the "Being played" slot.

### Globals

Stored with `$this->bga->globals`. The constants are at the top of `Game.php`:

| Constant | Purpose |
|----------|---------|
| `G_PENDING_CARD`, `G_PENDING_TARGET` | The card being played and its target |
| `G_REACTION_PLAYED` | A reaction blocked the pending card |
| `G_SWITCH_MY_TREE`, `G_SWITCH_TARGET_TREE` | Switch Tags choices |
| `G_CHOSEN_CARD` | The card picked in ChooseCardToTake |
| `G_FIRST_PLAYER` | The first player, used to count rounds |

## Database Schema

| Table / column | Purpose |
|----------------|---------|
| `card` | BGA Deck storage. Locations: `deck`, `hand`, `limbo` (being played), `discard`, `equipment` / `help` / `modifier` (in play), `bonus` (Speed Climb cards won, counted in the score by `recomputeScore()`), `treedeck`, `treeactive`, `treecut`, `treediscard`. |
| `player.player_skip_next_turn` | The player loses their next turn |
| `player.player_current_tree_id` | The player's active tree |
| `active_tree` | The tree each player is chopping (chop count, chops required, points) |
| `cut_tree` | Completed trees (the score pile) |
| `player_equipment` | Axes, gloves, boots in play |
| `player_help` | Help cards in play (Apprentice, Long Saw and Partner) |
| `player_modifiers` | Plus/minus cards in play (Flapjacks, Blisters, ...); `source_player_id` marks a Give Me a Hand (who gets the chop) |

A change to `dbmodel.sql` only applies to tables started after the upload.

## Statistics

Declared in `stats.json`, initialised in `setupNewGame()`:

| Stat | Where it is counted |
|------|---------------------|
| `rounds_played` (table) | Starts at 1; +1 each time play returns to the first player (`activateNextPlayer`) |
| `total_trees_chopped` (table), `trees_chopped` | When a tree is completed (also Paul Bunyan) |
| `chops_rolled` | Chopping roll chops plus Apprentice chops |
| `axes_broken` | An axe breaks on a roll, or Axe Break is played on it |
| `sasquatch_cards_played` | When a Sasquatch card is played (undone on Cancel) |
| `reaction_cards_played` | When a reaction card is played |

## Common Tasks

### Add or change a card effect

1. Define the card in `material.inc.php` (name, type, text, sprite position, quantity, `targeted`, `blockable_by`, and so on).
2. Add the effect in `Game.php` → `resolvePendingCard()` and its `resolve*()` helpers. A helper that needs player input returns a state class; otherwise it returns `null`.
3. Notify the clients, and add the `notif_*` handler in `Game.js`.

### Add a state

1. Create `modules/php/States/NewState.php` extending `GameState`, with a unique id, a type, a description, `getArgs()`, actions and `zombie()`.
2. Return `NewState::class` from wherever play should enter it.
3. Handle it in `Game.js`: `onEnteringState`, `onUpdateActionButtons` and `onLeavingState`.

### Images

- `img/red_cards.jpg`: red deck sprite, 9 columns × 5 rows, 240 px per card.
- `img/tree_cards.jpg`: tree sprite, 4 columns × 2 rows, 240 px per card.
- `img/dice_faces.png`: chopping and Apprentice die faces.

Sprite positions and sizes are in percentages, so the sheets can be resized without touching the code. Cards are shown at 120 × 167 px, and 220 px wide in tooltips.

## Development Workflow

- **Edit locally** and upload to BGA Studio by SFTP. There is no build step; BGA minifies in production.
- **Test** on a Studio table. The Studio debug toolbar can save/load positions and play moves with the zombie code. Its bug icon runs `debug_giveCard(cardType)`, which puts any Jack card (by its `material.inc.php` id) into your hand.
- **Deleted files** (for example `img/cards.jpg`) must also be deleted on the server.
- Check PHP syntax with `php -l` (PHP 8.4) before uploading.
