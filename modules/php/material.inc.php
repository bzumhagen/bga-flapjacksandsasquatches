<?php
/**
 *------
 * BGA framework: © Gregory Isabelli <gisabelli@boardgamearena.com> & Emmanuel Colin <ecolin@boardgamearena.com>
 * FlapjacksAndSasquatches implementation : © Benjamin Zumhagen bzumhagen@gmail.com
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * material.inc.php
 *
 * FlapjacksAndSasquatches game material description
 *
 * Here, you can describe the material of your game with PHP variables.
 *
 * This file is loaded in your game logic class constructor, ie these variables
 * are available everywhere in your game logic code.
 *
 * Card counts: 135 cards (100 red + 35 trees) in the base game, plus 25 red cards
 * (ids 29-40) with the Side of Bacon expansion.
 * Source: the printer's card files (one page per physical card).
 */

// Red cards (Jack Deck) - card definitions with quantities
$this->jack_cards = [
    1 => [
        "id" => 1,
        "type" => "equipment",
        "subtype" => "axe",
        "name" => clienttranslate("Chopping Axe"),
        "tooltip" => clienttranslate("Lets you make a chopping roll."),
        "qty" => 5,
        "sprite_position" => 0, // Row 0, Col 0
        "targeted" => "self",
    ],
    2 => [
        "id" => 2,
        "type" => "plus_minus",
        "name" => clienttranslate("Winded"),
        "tooltip" => clienttranslate(
            "Subtract two dice from your next chopping roll.",
        ),
        "modifier" => -2,
        "persistent" => false,
        "qty" => 3,
        "sprite_position" => 1, // Row 0, Col 1
        "targeted" => "others",
    ],
    3 => [
        "id" => 3,
        "type" => "help",
        "name" => clienttranslate("Apprentice"),
        "tooltip" => clienttranslate(
            "Roll one separate die in addition to your chopping roll each turn.",
        ),
        "helper_dice" => 1,
        "qty" => 4,
        "sprite_position" => 4, // Row 0, Col 4
        "targeted" => "self",
    ],
    4 => [
        "id" => 4,
        "type" => "plus_minus",
        "name" => clienttranslate("Footslip"),
        "tooltip" => clienttranslate(
            "Subtract two dice from your next chopping roll.",
        ),
        "modifier" => -2,
        "persistent" => false,
        "preventable_by" => 18,
        "qty" => 5,
        "sprite_position" => 5, // Row 0, Col 5
        "targeted" => "others",
    ],
    5 => [
        "id" => 5,
        "type" => "action",
        "name" => clienttranslate("Paul Bunyan"),
        "tooltip" => clienttranslate("All trees in play are chopped down."),
        "qty" => 1,
        "sprite_position" => 9, // Row 1, Col 0
        "targeted" => false,
    ],
    6 => [
        "id" => 6,
        "type" => "action",
        "name" => clienttranslate("Steal Equipment"),
        "tooltip" => clienttranslate(
            "Take one equipment card in play from any player.",
        ),
        "qty" => 3,
        "blockable_by" => [35],
        "sprite_position" => 10, // Row 1, Col 1
        "targeted" => "others",
    ],
    7 => [
        "id" => 7,
        "type" => "sasquatch",
        "name" => clienttranslate("That Darn Sasquatch"),
        "tooltip" => clienttranslate("All equipment in play is discarded."),
        "qty" => 2,
        "sprite_position" => 11, // Row 1, Col 2
        "blockable_by" => [22],
        "targeted" => false,
    ],
    8 => [
        "id" => 8,
        "type" => "action",
        "name" => clienttranslate("Axe Break"),
        "tooltip" => clienttranslate("Player's axe in play must be discarded."),
        "qty" => 4,
        "sprite_position" => 13, // Row 1, Col 4
        "targeted" => "others",
    ],
    9 => [
        "id" => 9,
        "type" => "equipment",
        "subtype" => "gloves",
        "name" => clienttranslate("Gloves"),
        "tooltip" => clienttranslate("Prevents Blisters and Axe Slip."),
        "qty" => 5,
        "sprite_position" => 14, // Row 1, Col 5
        "targeted" => "self",
    ],
    10 => [
        "id" => 10,
        "type" => "equipment",
        "subtype" => "axe",
        "name" => clienttranslate("Carpenter's Axe"),
        "tooltip" => clienttranslate("Lets you make a chopping roll."),
        "qty" => 5,
        "sprite_position" => 18, // Row 2, Col 0
        "targeted" => "self",
    ],
    11 => [
        "id" => 11,
        "type" => "equipment",
        "subtype" => "axe",
        "name" => clienttranslate("Dull Axe"),
        "tooltip" => clienttranslate(
            "Subtract one die from your chopping roll. Dull Axe can be given to any player.",
        ),
        "modifier" => -1,
        "qty" => 5,
        "sprite_position" => 19, // Row 2, Col 1
        "targeted" => "any",
    ],
    12 => [
        "id" => 12,
        "type" => "equipment",
        "subtype" => "axe",
        "name" => clienttranslate("Swedish Broad Axe"),
        "tooltip" => clienttranslate("Lets you make a chopping roll."),
        "qty" => 5,
        "sprite_position" => 20, // Row 2, Col 2
        "targeted" => "self",
    ],
    13 => [
        "id" => 13,
        "type" => "equipment",
        "subtype" => "axe",
        "name" => clienttranslate("Titanium Axe"),
        "tooltip" => clienttranslate(
            "Add one die to your chopping roll. Titanium Axe cannot be broken.",
        ),
        "modifier" => 1,
        "unbreakable" => true,
        "qty" => 3,
        "sprite_position" => 21, // Row 2, Col 3
        "targeted" => "self",
    ],
    14 => [
        "id" => 14,
        "type" => "plus_minus",
        "name" => clienttranslate("Blisters"),
        "tooltip" => clienttranslate(
            "Subtract one die from your chopping roll each turn.",
        ),
        "modifier" => -1,
        "persistent" => true,
        "preventable_by" => 9,
        "removable_by" => 9,
        "qty" => 4,
        "sprite_position" => 22, // Row 2, Col 4
        "targeted" => "others",
    ],
    15 => [
        "id" => 15,
        "type" => "action",
        "name" => clienttranslate("Lure Help"),
        "tooltip" => clienttranslate(
            "Steal Apprentice or Long Saw and Partner.",
        ),
        "qty" => 5,
        "sprite_position" => 23, // Row 2, Col 5
        "targeted" => "others",
    ],
    16 => [
        "id" => 16,
        "type" => "sasquatch",
        "name" => clienttranslate("Sasquatch Mating Season"),
        "tooltip" => clienttranslate(
            "Player loses a turn. You may take over this player's tree and discard your own.",
        ),
        "qty" => 2,
        "sprite_position" => 27, // Row 3, Col 0
        "blockable_by" => [22],
        "targeted" => "others",
    ],
    17 => [
        "id" => 17,
        "type" => "plus_minus",
        "name" => clienttranslate("Axe Slip"),
        "tooltip" => clienttranslate(
            "Subtract one die from your next chopping roll.",
        ),
        "modifier" => -1,
        "persistent" => false,
        "preventable_by" => 9,
        "qty" => 5,
        "sprite_position" => 28, // Row 3, Col 1
        "targeted" => "others",
    ],
    18 => [
        "id" => 18,
        "type" => "equipment",
        "subtype" => "boots",
        "name" => clienttranslate("Boots"),
        "tooltip" => clienttranslate("Prevents foot slip."),
        "qty" => 5,
        "sprite_position" => 29, // Row 3, Col 2
        "targeted" => "self",
    ],
    19 => [
        "id" => 19,
        "type" => "action",
        "name" => clienttranslate("Steal Axe"),
        "tooltip" => clienttranslate(
            "Take one axe card in play from any player.",
        ),
        "qty" => 3,
        "blockable_by" => [35],
        "sprite_position" => 30, // Row 3, Col 3
        "targeted" => "others",
    ],
    20 => [
        "id" => 20,
        "type" => "action",
        "name" => clienttranslate("Switch Tags"),
        "tooltip" => clienttranslate(
            "Exchange a chopped down tree with any player.",
        ),
        "qty" => 3,
        "sprite_position" => 31, // Row 3, Col 4
        "blockable_by" => [26],
        "targeted" => "others",
    ],
    21 => [
        "id" => 21,
        "type" => "action",
        "name" => clienttranslate("Tree Hugger"),
        "tooltip" => clienttranslate("Player loses a turn."),
        "qty" => 4,
        "sprite_position" => 32, // Row 3, Col 5
        "blockable_by" => [26],
        "targeted" => "others",
    ],
    22 => [
        "id" => 22,
        "type" => "reaction",
        "name" => clienttranslate("Debunk"),
        "tooltip" => clienttranslate("Stops any Sasquatch card immediately."),
        "blocks" => "sasquatch",
        "qty" => 3,
        "sprite_position" => 36, // Row 4, Col 0
        "targeted" => false,
    ],
    23 => [
        "id" => 23,
        "type" => "plus_minus",
        "name" => clienttranslate("Flapjacks"),
        "tooltip" => clienttranslate(
            "Add two dice to your chopping roll this turn.",
        ),
        "modifier" => 2,
        "persistent" => false,
        "qty" => 3,
        "sprite_position" => 37, // Row 4, Col 1
        "targeted" => "self",
    ],
    24 => [
        "id" => 24,
        "type" => "action",
        "name" => clienttranslate("Forest Fire"),
        "tooltip" => clienttranslate("All trees in play are destroyed."),
        "qty" => 1,
        "sprite_position" => 38, // Row 4, Col 2
        "targeted" => false,
    ],
    25 => [
        "id" => 25,
        "type" => "help",
        "name" => clienttranslate("Long Saw and Partner"),
        "tooltip" => clienttranslate(
            "Set your axe aside and roll 5 dice. If on any turn you roll 4 misses or breaks, move this card to the player on your right.",
        ),
        "qty" => 1,
        "sprite_position" => 39, // Row 4, Col 3
        "targeted" => "self",
    ],
    26 => [
        "id" => 26,
        "type" => "reaction",
        "name" => clienttranslate("Paperwork"),
        "tooltip" => clienttranslate(
            "Prevents Switch Tags and Tree Hugger immediately.",
        ),
        "blocks" => ["switch_tags", "tree_hugger"],
        "qty" => 5,
        "sprite_position" => 40, // Row 4, Col 4
        "targeted" => false,
    ],
    27 => [
        "id" => 27,
        "type" => "sasquatch",
        "name" => clienttranslate("Sasquatch Sighting"),
        "tooltip" => clienttranslate(
            "All opponents roll one die. Players that roll 1, 2, or 3 lose their next turn.",
        ),
        "qty" => 2,
        "sprite_position" => 41, // Row 4, Col 5
        "blockable_by" => [22],
        "targeted" => false,
    ],
    28 => [
        "id" => 28,
        "type" => "plus_minus",
        "name" => clienttranslate("Shortstack"),
        "tooltip" => clienttranslate(
            "Add one die to your chopping roll this turn.",
        ),
        "modifier" => 1,
        "persistent" => false,
        "qty" => 4,
        "sprite_position" => 42, // Row 4, Col 6
        "targeted" => "self",
    ],

    // Side of Bacon expansion (table option 100). Only dealt into the deck
    // when the option is on; see Game::isCardInGame().
    29 => [
        "id" => 29,
        "type" => "equipment",
        "subtype" => "axe",
        "name" => clienttranslate("Double Bladed Axe"),
        "tooltip" => clienttranslate("Add one die to your chopping roll."),
        "modifier" => 1,
        "qty" => 1,
        "sprite_position" => 6, // Row 0, Col 6
        "targeted" => "self",
        "expansion" => "bacon",
    ],
    30 => [
        "id" => 30,
        "type" => "plus_minus",
        "name" => clienttranslate("Side of Bacon"),
        "tooltip" => clienttranslate(
            "Add one die to your next chopping roll (can be played with Flapjacks or Shortstack).",
        ),
        "modifier" => 1,
        "persistent" => false,
        "qty" => 3,
        "sprite_position" => 7, // Row 0, Col 7
        "targeted" => "self",
        "expansion" => "bacon",
    ],
    31 => [
        "id" => 31,
        "type" => "help",
        "name" => clienttranslate("Babe"),
        "tooltip" => clienttranslate(
            "Roll two separate dice in addition to your chopping roll each turn.",
        ),
        "helper_dice" => 2,
        "qty" => 1,
        "sprite_position" => 16, // Row 1, Col 7
        "targeted" => "self",
        "expansion" => "bacon",
    ],
    32 => [
        "id" => 32,
        "type" => "action",
        "name" => clienttranslate("Beavers"),
        "tooltip" => clienttranslate(
            "Discard any one player's tree currently in play.",
        ),
        "qty" => 2,
        "sprite_position" => 2, // Row 0, Col 2
        "targeted" => "any",
        "expansion" => "bacon",
    ],
    33 => [
        "id" => 33,
        "type" => "action",
        "name" => clienttranslate("Babe Biscuit"),
        "tooltip" => clienttranslate(
            "Lure Babe from an opponent or the discard pile.",
        ),
        "qty" => 4,
        "sprite_position" => 15, // Row 1, Col 6
        "targeted" => false,
        "expansion" => "bacon",
    ],
    34 => [
        "id" => 34,
        "type" => "sasquatch",
        "name" => clienttranslate("Sasquatch Rampage"),
        "tooltip" => clienttranslate(
            "All players discard their hands and draw a new hand at the beginning of their next turn.",
        ),
        "qty" => 2,
        "sprite_position" => 3, // Row 0, Col 3
        "blockable_by" => [22],
        "targeted" => false,
        "expansion" => "bacon",
    ],
    35 => [
        "id" => 35,
        "type" => "reaction",
        "name" => clienttranslate("Northern Justice"),
        "tooltip" => clienttranslate(
            "Prevents Steal Axe and Steal Equipment immediately. The player caught stealing loses their chopping roll this turn.",
        ),
        "blocks" => ["steal_axe", "steal_equipment"],
        "qty" => 2,
        "sprite_position" => 43, // Row 4, Col 7
        "targeted" => false,
        "expansion" => "bacon",
    ],
    36 => [
        "id" => 36,
        "type" => "action",
        "name" => clienttranslate("Give Me a Hand"),
        "tooltip" => clienttranslate(
            "Choose an opponent: on that player's next chopping roll, one die must be used to chop your tree.",
        ),
        "qty" => 2,
        "sprite_position" => 24, // Row 2, Col 6
        "targeted" => "others",
        "expansion" => "bacon",
    ],
    37 => [
        "id" => 37,
        "type" => "contest",
        "name" => clienttranslate("Log Rolling"),
        "tooltip" => clienttranslate(
            "Choose an opponent: both players roll one die. The lower roller loses their next turn.",
        ),
        "qty" => 2,
        "sprite_position" => 12, // Row 1, Col 3
        "targeted" => "others",
        "expansion" => "bacon",
    ],
    38 => [
        "id" => 38,
        "type" => "contest",
        "name" => clienttranslate("Axe Throw"),
        "tooltip" => clienttranslate(
            "Choose an opponent: both players roll one die. The higher roll gets +2 dice on their next chopping roll.",
        ),
        "qty" => 2,
        "sprite_position" => 33, // Row 3, Col 6
        "targeted" => "others",
        // The winner keeps the card as a +2 plus/minus card until their next roll
        "modifier" => 2,
        "expansion" => "bacon",
    ],
    39 => [
        "id" => 39,
        "type" => "contest",
        "name" => clienttranslate("Speed Climb"),
        "tooltip" => clienttranslate(
            "Choose an opponent: both players roll one die. The higher roll wins 2 victory points.",
        ),
        "qty" => 2,
        "sprite_position" => 25, // Row 2, Col 7
        "targeted" => "others",
        // The winner keeps the card as bonus points (not a cut tree)
        "points" => 2,
        "expansion" => "bacon",
    ],
    40 => [
        "id" => 40,
        "type" => "contest",
        "name" => clienttranslate("Chainsaw Carving"),
        "tooltip" => clienttranslate(
            "Choose an opponent: both players roll one die. The higher roll wins this chainsaw, which becomes equipment.",
        ),
        "qty" => 2,
        "sprite_position" => 34, // Row 3, Col 7
        "targeted" => "others",
        // The winner keeps the card as equipment: 5 dice instead of an axe
        "subtype" => "chainsaw",
        "expansion" => "bacon",
    ],
];

// Tree cards (Tree Deck) - card definitions with quantities
$this->tree_cards = [
    1 => [
        "id" => 1,
        "type" => "tree",
        "name" => clienttranslate("Norway Pine"),
        "chops_required" => 4,
        "points" => 4,
        "qty" => 8,
        "sprite_position" => 0, // Row 0, Col 0
    ],
    2 => [
        "id" => 2,
        "type" => "tree",
        "name" => clienttranslate("American Elm"),
        "chops_required" => 8,
        "points" => 8,
        "qty" => 2,
        "sprite_position" => 1, // Row 0, Col 1
    ],
    3 => [
        "id" => 3,
        "type" => "tree",
        "name" => clienttranslate("Cottonwood"),
        "chops_required" => 5,
        "points" => 6,
        "qty" => 7,
        "sprite_position" => 2, // Row 0, Col 2
    ],
    4 => [
        "id" => 4,
        "type" => "tree",
        "name" => clienttranslate("Mighty Oak"),
        "chops_required" => 9,
        "points" => 12,
        "qty" => 1,
        "sprite_position" => 3, // Row 0, Col 3
    ],
    5 => [
        "id" => 5,
        "type" => "tree",
        "name" => clienttranslate("Red Oak"),
        "chops_required" => 6,
        "points" => 7,
        "qty" => 6,
        "sprite_position" => 4, // Row 1, Col 0
    ],
    6 => [
        "id" => 6,
        "type" => "tree",
        "name" => clienttranslate("River Birch"),
        "chops_required" => 4,
        "points" => 5,
        "qty" => 8,
        "sprite_position" => 5, // Row 1, Col 1
    ],
    7 => [
        "id" => 7,
        "type" => "tree",
        "name" => clienttranslate("Silver Maple"),
        "chops_required" => 7,
        "points" => 8,
        "qty" => 3,
        "sprite_position" => 6, // Row 1, Col 2
    ],
];

// Card backs (sprite positions)
// TODO: Fix sprite sheets to use evenly divisible card dimensions to avoid fractional pixel alignment issues
// Current: red cards 358.44px × 500px, tree cards 358.25px × 499px
// Recommended: Use dimensions that divide evenly (e.g., 360px × 500px) for pixel-perfect alignment
$this->card_backs = [
    "red_card_back" => [
        "sprite" => "red_cards.jpg",
        "sprite_position" => 8, // Row 0, Col 8
        "cards_per_row" => 9,
    ],
    "tree_card_back" => [
        "sprite" => "tree_cards.jpg",
        "sprite_position" => 7, // Row 1, Col 3
        "cards_per_row" => 4,
    ],
];

// Game constants
$this->game_constants = [
    "winning_score" => 21,
    "starting_hand_size" => 3,
    "dice_result_break_min" => 1,
    "dice_result_break_max" => 2,
    "dice_result_miss" => 3,
    "dice_result_chop_min" => 4,
    "dice_result_chop_max" => 6,
    "axe_break_threshold" => 3, // Number of breaks in one roll that breaks an axe
    "base_axe_dice" => 3, // Standard axe rolls 3 dice
    "long_saw_dice" => 5, // Long Saw & Partner rolls 5 dice
    "long_saw_break_threshold" => 4, // Long Saw breaks on 4+ misses/breaks combined
    "chainsaw_dice" => 5, // Chainsaw (Side of Bacon) rolls 5 dice, breaks like an axe
];

// Card deck locations
$this->card_locations = [
    "jack_deck" => "deck",
    "tree_deck" => "treedeck",
    "discard" => "discard",
    "hand" => "hand",
    "equipment" => "equipment",
    "help" => "help",
    "modifier" => "modifier",
    "tree_active" => "treeactive",
    "tree_cut" => "treecut",
];
